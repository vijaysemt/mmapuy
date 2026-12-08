<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Queries shared by several user types (super admin, SLBC, branch, district, ADC, department ...).
 * One section per shared module. Add the next shared module as a new section below.
 *
 * ---------------------------------------------------------------------------------------------
 * MODULE: family search
 * ---------------------------------------------------------------------------------------------
 * Replaces Slvc_model::Search_Family_Status() and Branch_model::Search_Family_Status().
 * The only difference between those two was the scope (branch / district) and the "forwarded to bank"
 * condition, so both are now parameters.
 *
 * Changes compared with the old queries:
 *  - values are bound (the family id was put straight into the SQL),
 *  - no GROUP BY member_id: that kept one arbitrary application per member and hid the others,
 *    now every active application of the family is listed,
 *  - the ADC "disapproved reason" is read with an indexed sub-select instead of a join on a correlated MAX(),
 *  - the always-true "(forwarded_to_bank IS NOT NULL OR forwarded_to_bank IS NULL)" is gone,
 *  - the status texts are built here once, not repeated in every view.
 * Recommended index:  ALTER TABLE member_schemes ADD INDEX idx_ms_family_active (family_id, member_scheme_active);
 *                     ALTER TABLE reject_requests ADD INDEX idx_rr_ms_status (ms_id, status, id);
 */
class SharedModel extends Model
{
    /** scope filter => column. Only these can ever reach the SQL. */
    private const SCOPE_COLUMNS = [
        'district_id'   => 'ms.district_id',
        'department_id' => 'ms.newdepart_id',
        'branch_id'     => 'ms.forwarded_to_branch',
        'bank_id'       => 'ms.forwarded_to_bank',
    ];

    /** radiobuttonStatus => text of the "Current Status" column */
    private const CURRENT_STATUS = [
        '12' => '1st Purchasing Done',
        '13' => 'Subsidy Released',
        '14' => '2nd Purchasing Done',
        '15' => 'Loan Disbursed (2nd Installment)',
        '16' => 'Subsidy Released (2nd Installment)',
        '1'  => 'Loan Disbursed',
    ];

    public function __construct()
    {
        parent::__construct();
        helper('version');
    }

    /**
     * @param array<string,string> $scope          filter => value, e.g. ['branch_id' => '12']
     * @param bool                 $forwardedOnly  only applications forwarded to a bank
     * @return list<array<string,mixed>>
     */
    public function searchFamily(string $familyId, array $scope, bool $forwardedOnly, string $version = '1'): array
    {
        $cond = get_ms_conditions($version);

        $where = [
            'ms.family_id = ?',
            "ms.member_scheme_active = '1'",
            "ms.noscheme = '0'",
        ];
        $binds = [$familyId];

        if ($forwardedOnly) {
            $where[] = 'ms.forwarded_to_bank IS NOT NULL';
        }

        foreach ($scope as $filter => $value) {
            if (! isset(self::SCOPE_COLUMNS[$filter])) {
                throw new \InvalidArgumentException("Unknown search scope: {$filter}");
            }

            $where[] = self::SCOPE_COLUMNS[$filter] . ' = ?';
            $binds[] = $value;
        }

        $sql = "SELECT ms.id, ms.family_id, ms.member_id, ms.newdepart_id, ms.newschm_id,
                       ms.radiobuttonStatus AS radiobuttonstatus, ms.reject_status, ms.is_reject_requesting,
                       ms.mela_phase, ms.scheme_alooted_date, ms.pending_disburse_reason, ms.pending_docs_remark,
                       ms.saral_approved_doc, ms.physical_docs, ms.health_insurance_doc, ms.bank_branch_doc_req,

                       fdn.name AS name, fdn.mobileno, fdn.wvName, fdn.castecategory,
                       fdn.districtName, fdn.btName,

                       sm.scheme_name,
                       dl.name AS department_name,
                       b.Name  AS bank_name,
                       bd.Name AS branch_name,
                       bd.IFSC_Code AS ifsc_code,

                       CASE WHEN ms.sention_status = 0 THEN 'No' ELSE 'Yes' END AS sention_status,
                       CASE WHEN ms.forwarded_to_bank IS NOT NULL THEN 'Yes' ELSE 'No' END AS fwd_to_bank,
                       CASE WHEN ms.sention_status = 1 AND ms.radiobuttonStatus {$cond['loan_sanction_in']}
                            THEN 'Yes' ELSE 'No' END AS loan_sanctioned,
                       CASE WHEN ms.sention_status = 1 AND ms.radiobuttonStatus {$cond['loan_disbursed_in']}
                            THEN 'Yes' ELSE 'No' END AS loan_disbursed,
                       CASE WHEN ms.reject_status IN ('1','2') AND ms.radiobuttonStatus = '5'
                            THEN 'Yes' ELSE 'No' END AS rejectedby_bank,

                       (SELECT rr.disapproved_reason_byADC
                        FROM reject_requests rr
                        WHERE rr.ms_id = ms.id AND rr.status = '3'
                        ORDER BY rr.id DESC
                        LIMIT 1) AS disapproved_reason_byADC

                FROM member_schemes ms
                INNER JOIN family_details_new fdn ON fdn.memberID = ms.member_id
                INNER JOIN departments_list dl ON dl.id = ms.newdepart_id
                INNER JOIN schemes_master sm ON sm.new_schemeid = ms.newschm_id
                LEFT JOIN m_bank b ON b.id = ms.forwarded_to_bank
                LEFT JOIN branch_details_new bd ON bd.id = ms.forwarded_to_branch
                WHERE " . implode(' AND ', $where) . '
                ORDER BY ms.member_id, ms.id';

        $rows = $this->db->query($sql, $binds)->getResultArray();

        foreach ($rows as &$row) {
            $row['current_status'] = $this->currentStatus((string) $row['radiobuttonstatus'], (string) $row['newdepart_id']);
            $row['status_notes']   = $this->statusNotes($row);
        }
        unset($row);

        return $rows;
    }

    // ---- family search helpers ---------------------------------------------

    private function currentStatus(string $status, string $departmentId): string
    {
        $label = self::CURRENT_STATUS[$status] ?? '';

        // department 4 pays in two installments
        if ($label !== '' && $departmentId === '4' && in_array($status, ['1', '13'], true)) {
            $label .= ' (1st Installment)';
        }

        return $label;
    }

    /**
     * Lines of the "Status" column (same rules as the old view).
     *
     * @param array<string,mixed> $row
     * @return list<string>
     */
    private function statusNotes(array $row): array
    {
        $notes      = [];
        $paidStatus = in_array((string) $row['radiobuttonstatus'], ['1', '13', '14', '15', '16'], true);
        $requesting = (int) $row['is_reject_requesting'] === 1;

        if (! $paidStatus && $row['rejectedby_bank'] === 'No') {
            if ($requesting) {
                $notes[] = 'Reject request has been sent to ADC, please wait for approval';
            }
        } else {
            $notes[] = $row['rejectedby_bank'] === 'Yes' ? 'Rejected' : $row['current_status'];
        }

        // 1 physical/saral docs by branch, 2 health insurance by branch, 3 both, 4 uploaded by department
        if (! $requesting && in_array((string) $row['bank_branch_doc_req'], ['1', '2', '3'], true)) {
            $notes[] = 'Docs request has been sent to department district user.';
        }

        return array_values(array_filter($notes, static fn(string $n): bool => $n !== ''));
    }

    // ======================================================================
    // MODULE: docs requests count
    // ======================================================================
    //
    // Replaces Mission_model / Slvc_model / Bank_model / Ldm_model::getDocsRequestsCount() and the
    // super admin branchDocsRequestsCount drill down. One query, the user type only changes the scope.
    //
    // bank_branch_doc_req: 1 physical/saral docs, 2 health insurance docs, 3 both (requested by the branch),
    //                      4 uploaded by the department. So "pending" = requested but not 4, "uploaded" = 4.
    // Recommended index:  ALTER TABLE member_schemes ADD INDEX idx_ms_docreq (bank_branch_doc_req, forwarded_to_bank, district_id);

    /** report => how to group (join, id, name) and which column a drill down id filters */
    private const DOCS_DIMENSIONS = [
        'district'   => ['join' => 'INNER JOIN district d ON d.id = ms.district_id',                 'id' => 'd.id',  'name' => 'd.dist_name', 'filter' => 'ms.district_id'],
        'department' => ['join' => 'INNER JOIN departments_list dl ON dl.id = ms.newdepart_id',      'id' => 'dl.id', 'name' => 'dl.name',     'filter' => 'ms.newdepart_id'],
        'bank'       => ['join' => 'INNER JOIN m_bank mb ON mb.id = ms.forwarded_to_bank',           'id' => 'mb.id', 'name' => 'mb.Name',     'filter' => 'ms.forwarded_to_bank'],
    ];

    /** scope filter => column (only these can reach the SQL) */
    private const DOCS_SCOPE_COLUMNS = [
        'district_id' => 'ms.district_id',
        'bank_id'     => 'ms.forwarded_to_bank',
    ];

    /**
     * Docs request counts.
     *
     * @param string               $by    district | department | bank
     * @param array<string,string> $scope filter => value from the session, e.g. ['bank_id' => '3']
     * @param string               $id    '' = one row per district / department / bank,
     *                                    otherwise the branches of that one district / department / bank
     * @return list<array<string,mixed>> rows + one Total row (name / bank = "Total")
     */
    public function getDocsRequestsCount(string $by, array $scope, string $version, string $id = ''): array
    {
        if (! isset(self::DOCS_DIMENSIONS[$by])) {
            throw new \InvalidArgumentException("Unknown docs report: {$by}");
        }

        $dim   = self::DOCS_DIMENSIONS[$by];
        $where = ['ms.bank_branch_doc_req IS NOT NULL'];
        $binds = [];

        foreach ($scope as $filter => $value) {
            if (! isset(self::DOCS_SCOPE_COLUMNS[$filter])) {
                throw new \InvalidArgumentException("Unknown docs scope: {$filter}");
            }

            $where[] = self::DOCS_SCOPE_COLUMNS[$filter] . ' = ?';
            $binds[] = $value;
        }

        if ($id !== '') {
            $where[] = $dim['filter'] . ' = ?';
            $binds[] = $id;
        }

        $versionCondition = build_version_condition($version, 'ms.app_version');   // intval()'d values

        if ($id === '') {
            $select = "{$dim['id']} AS id, {$dim['name']} AS name";
            $joins  = $dim['join'];
            $group  = "{$dim['id']}, {$dim['name']}";
            $order  = 'name';
        } else {
            // drill down: the branches
            $select = 'd.dist_name AS district, mb.Name AS bank, bdn.Name AS branch';
            $joins  = 'INNER JOIN district d ON d.id = ms.district_id
                       INNER JOIN m_bank mb ON mb.id = ms.forwarded_to_bank
                       INNER JOIN branch_details_new bdn ON bdn.id = ms.forwarded_to_branch';
            $group  = 'd.id, d.dist_name, mb.id, mb.Name, bdn.id, bdn.Name';
            $order  = 'bank, branch, district';
        }

        $sql = "SELECT {$select},
                       SUM(CASE WHEN ms.bank_branch_doc_req != '4' THEN 1 ELSE 0 END) AS pending_docs,
                       SUM(CASE WHEN ms.bank_branch_doc_req = '4'  THEN 1 ELSE 0 END) AS uploaded_docs
                FROM member_schemes ms
                {$joins}
                WHERE " . implode(' AND ', $where) . " {$versionCondition}
                GROUP BY {$group}
                ORDER BY {$order}";

        $rows = $this->db->query($sql, $binds)->getResultArray();

        $total = $id === ''
            ? ['id' => '', 'name' => 'Total']
            : ['district' => '', 'bank' => 'Total', 'branch' => ''];

        $total['pending_docs']  = 0;
        $total['uploaded_docs'] = 0;

        foreach ($rows as &$row) {
            $row['pending_docs']  = (int) $row['pending_docs'];
            $row['uploaded_docs'] = (int) $row['uploaded_docs'];
            $row['total']         = $row['pending_docs'] + $row['uploaded_docs'];

            $total['pending_docs']  += $row['pending_docs'];
            $total['uploaded_docs'] += $row['uploaded_docs'];
        }
        unset($row);

        $total['total'] = $total['pending_docs'] + $total['uploaded_docs'];
        $rows[]         = $total;

        return $rows;
    }

    /** Name of the district / department / bank of a drill down, or null when it does not exist. */
    public function getDocsRequestLabel(string $by, string $id): ?string
    {
        if (! isset(self::DOCS_DIMENSIONS[$by])) {
            return null;
        }

        $dim = self::DOCS_DIMENSIONS[$by];
        $table = ['district' => 'district d', 'department' => 'departments_list dl', 'bank' => 'm_bank mb'][$by];

        $row = $this->db->query("SELECT {$dim['name']} AS name FROM {$table} WHERE {$dim['id']} = ?", [$id])->getRowArray();

        return $row['name'] ?? null;
    }
}