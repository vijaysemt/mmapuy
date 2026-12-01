<?php

namespace App\Models;

use CodeIgniter\Model;

class SuperAdminModel extends Model
{
    protected $db;


    private const MS_FROM = 'member_schemes ms INNER JOIN district d ON ms.district_id = d.id';

    private const ACTIVE = "ms.member_scheme_active = '1'";

    /** Columns of the family-wise report (order = order of the generated UNION). */
    private const FAMILY_COLUMNS = [
        'DistrictCount',
        'EligibleFamilycount',
        'FamilySurveyed',
        'ApplicationsReceived',
        'Applicationsunattended',
        'ApplicationsInprogress',
        'ApplicationsRejected',
        'ApplicationsSanction',
        'noscheme',
        'LoanApplication',
        'LoanDisbursed',
        'forwardtobank',
        'wage_emp',
        'training',
        'honorarium',
        'apporved_no_action',
        'forwarded_to_bank_no_action',
    ];

    private const MEMBER_COLUMNS = [
        'DistrictCount',
        'FamilyCount',
        'FamilySurveyed',
        'MembersSurveyed',
        'Applicationsunattended',
        'ApplicationsReceived',
        'ApplicationsInprogress',
        'ApplicationsSanction',
        'ZoneName',
        'noscheme',
        'LoanApplication',
        'LoanDisbursed',
        'LoanApplicationByDept',
        'LoanDisbursedByDept',
        'Rejected_by_dept',
        'not_interested_by_dept',
        'apporved_no_action',
        'wage_emp',
        'training_given',
        'honorarium_given',
        'forwarded_to_bank',
        'forwarded_to_bank_no_action',
        'pending_disbursal',
        'recjeted_by_bank',
    ];

    public function __construct()
    {
        parent::__construct();
        helper('version');
        $this->db = \Config\Database::connect();
    }

    /**
     * Main dashboard statistics.
     */
    public function getDashboardStats(string $version): array
    {
        if (!in_array($version, ['1', '2'], true)) {
            throw new \InvalidArgumentException('Invalid dashboard version.');
        }

        $administration = $this->getAdministrationStats($version);

        // These reported-family counts are shown in both versions.
        $reported = $this->getReportedStats($version);

        if ($version === '2') {
            return [
                'version'         => $version,
                'administration'  => $administration,
                'reported'        => $reported,
            ];
        }

        return [
            'version'         => $version,
            'administration'  => $administration,
            'families'        => $this->getFamilyStats($version),
            'members'         => $this->getMemberStats($version),
            'applications'    => $this->getApplicationStats($version),
            'reported'        => $reported,
        ];
    }

    /**
     * Execute a count query and return an integer.
     */
    private function countQuery(string $sql, array $binds = []): int
    {
        $query = $this->db->query($sql, $binds);

        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Validate version values and return an array.
     *
     * Supports "1", "2", or "1,2".
     */
    private function getVersions(string $version): array
    {
        $versions = array_map('trim', explode(',', $version));

        $versions = array_filter(
            $versions,
            static fn($value) => in_array($value, ['1', '2'], true)
        );

        $versions = array_values(array_unique($versions));

        if (empty($versions)) {
            throw new \InvalidArgumentException('Invalid app version.');
        }

        return $versions;
    }

    /**
     * Administration statistics.
     */
    private function getAdministrationStats($version): array
    {
        $departmentCount = $this->countQuery(
            "SELECT COUNT(*) AS total
             FROM departments_list
             WHERE `status` = ?",
            ['1']
        );

        $schemeCount = $this->countQuery(
            "SELECT COUNT(*) AS total
             FROM scheme_list
             WHERE `status` = ?",
            ['1']
        );

        $formedZones = $this->countQuery(
            "SELECT COUNT(*) AS total
             FROM alloted_zones
             WHERE district_id != ?",
            ['25']
        );

        $totalZones = $this->countQuery(
            "SELECT COUNT(DISTINCT Zonecode) AS total
             FROM new_masters
             WHERE DistrictSeccode != ?",
            ['25']
        );

        return [
            'districts'         => 22,
            'departments'       => $departmentCount,
            'schemes'           => $schemeCount,
            'formed_zones'      => $formedZones,
            'total_zones'       => $totalZones,
            'rejection_pending'          => $this->getRejectionRequestCount($version, 1),
            'rejection_approved'         => $this->getRejectionRequestCount($version, 2),
            'rejection_disapproved'      => $this->getRejectionRequestCount($version, 3),

            'not_interested_pending'     => $this->getRejectionRequestCount($version, 1, 5),
            'not_interested_approved'    => $this->getRejectionRequestCount($version, 2, 5),
            'not_interested_disapproved' => $this->getRejectionRequestCount($version, 3, 5),

            'joined_hkrn_applications'   => $this->getJoinedHkrnApplications(),
            'approved_harhit_applications' => $this->getApprovedHarhitApplications(),
            'npa_marked'                 => $this->getNpaMarkedCount($version),
        ];
    }

    /**
     * Family statistics.
     */
    private function getFamilyStats(string $version): array
    {
        $versions = $this->getVersions($version);
        $placeholders = implode(',', array_fill(0, count($versions), '?'));

        $familyCount = $this->countQuery(
            "SELECT COUNT(DISTINCT family_id) AS total
             FROM member_schemes
             WHERE member_scheme_active = ?
             AND app_version IN ($placeholders)",
            array_merge(['1'], $versions)
        );

        $applicationFamilies = $this->countQuery(
            "SELECT COUNT(DISTINCT family_id) AS total
             FROM member_schemes
             WHERE member_scheme_active = ?
             AND noscheme = ?
             AND app_version IN ($placeholders)",
            array_merge(['1', '0'], $versions)
        );

        $inProgressFamilies = $this->countQuery(
            "SELECT COUNT(DISTINCT msa.family_id) AS total
             FROM member_schemes msa
             WHERE msa.member_scheme_active = '1'
             AND msa.sent_approve = '1'
             AND msa.sention_status = '0'
             AND msa.app_version IN ($placeholders)
             AND msa.family_id NOT IN (
                 SELECT DISTINCT ms.family_id
                 FROM member_schemes ms
                 WHERE ms.member_scheme_active = '1'
                 AND ms.sent_approve = '1'
                 AND ms.sention_status = '1'
             )",
            $versions
        );
        // Eligible families
        $eligibleFamilies = $this->getEligibleFamilies();
        return [
            'profiled_families'       => $familyCount,
            'application_families'    => $applicationFamilies,
            'inprogress_families'     => $inProgressFamilies,
            'eligible_familiess'        => $eligibleFamilies,
            'unattended_families'          => $this->getUnattendedFamilies($version),
            'noschemeopted_families'       => $this->getNoSchemeOptedFamilies(),
            'sanctioned_families'          => $this->getSanctionedFamilies($version),
            'forwarded_tobank_families'    => $this->getForwardedToBankFamilies($version),
            'loan_sanction_families'       => $this->getLoanSanctionFamilies($version),
            'loan_disbursed_families'      => $this->getLoanDisbursedFamilies($version),
            'rejected_family'              => $this->getRejectedFamilies(1, $version),
            'not_interested_family'        => $this->getRejectedFamilies(2, $version),
            'not_trace_family'             => $this->getRejectedFamilies(3, $version),
            'rejected_bybank_family'       => $this->getRejectedByBankFamilies(),
            'wage_employment_family'       => $this->getWageEmploymentFamilies(),
            'total_private_sector'         => $this->getTotalPrivateSectorFamilies(),
        ];
    }

    /**
     * Member statistics.
     */
    private function getMemberStats(string $version): array
    {
        $versions = $this->getVersions($version);
        $placeholders = implode(',', array_fill(0, count($versions), '?'));

        // Profiled members
        $profiledMembers = $this->countQuery(
            "SELECT COUNT(DISTINCT member_id) AS total
         FROM member_schemes
         WHERE member_scheme_active = ?
           AND app_version IN ($placeholders)",
            array_merge(['1'], $versions)
        );

        // Eligible members (original CI3 method)
        $eligibleMembers = $this->getEligibleMembers($version);

        // Members in progress
        $inProgressMembers = $this->countQuery(
            "SELECT COUNT(DISTINCT msa.member_id) AS total
         FROM member_schemes msa
         WHERE msa.member_scheme_active = '1'
           AND msa.sent_approve = '1'
           AND msa.sention_status = '0'
           AND msa.app_version IN ($placeholders)
           AND msa.member_id NOT IN (
               SELECT DISTINCT ms.member_id
               FROM member_schemes ms
               WHERE ms.member_scheme_active = '1'
                 AND ms.sent_approve = '1'
                 AND ms.sention_status = '1'
           )",
            $versions
        );

        /*
     * The following methods preserve the conditions
     * from the original CI3 Mission_model.
     */
        $applicationsReceived = $this->getApplicationsReceived($version);
        $unattendedMembers    = $this->getUnattendedMembers($version);
        $noSchemeMembers     = $this->getNoSchemeMembers($version);

        $sanctionedMembers   = $this->getSanctionedMembers($version);
        $forwardedToBank     = $this->getForwardedToBankMembers($version);
        $loanSanctionMembers = $this->getLoanSanctionMembers($version);

        $rejectedMembers     = $this->getRejectedMembers(1, $version);
        $notInterested       = $this->getRejectedMembers(2, $version);
        $notTraced           = $this->getRejectedMembers(3, $version);

        $loanDisbursed       = $this->getLoanDisbursedMembers($version);

        return [
            'profiled_members'          => $profiledMembers,
            'eligible_members'          => $eligibleMembers,
            'inprogress_members'        => $inProgressMembers,

            // Application workflow
            'applications_received'     => $applicationsReceived,
            'unattended_members'        => $unattendedMembers,
            'noscheme_members'          => $noSchemeMembers,

            // Sanction / bank workflow
            'sanctioned_members'        => $sanctionedMembers,
            'forwarded_to_bank_members' => $forwardedToBank,
            'loan_sanction_members'     => $loanSanctionMembers,
            'rejected_member'           => $rejectedMembers,
            'not_interested_member'     => $notInterested,
            'not_trace_member'          => $notTraced,
            'loan_disbursed_members'    => $loanDisbursed,
        ];
    }
    /**
     * Applications received.
     * Preserves the original CI3 first-record-per-member logic.
     */
    private function getApplicationsReceived(string $version): int
    {
        $verAnd = build_version_condition($version);

        $sql = "SELECT COUNT(DISTINCT ms.member_id) AS total
            FROM member_schemes ms
            INNER JOIN district d ON ms.district_id = d.id
            WHERE ms.id IN (
                SELECT MIN(ms2.id)
                FROM member_schemes ms2
                WHERE ms2.member_scheme_active = '1'
                  AND ms2.noscheme = '0'
                GROUP BY ms2.member_id
            )
            AND ms.member_scheme_active = '1'
            AND ms.noscheme = '0'
            {$verAnd}";

        return $this->countQuery($sql);
    }


    /**
     * Unattended members.
     */
    private function getUnattendedMembers(string $version): int
    {
        $verAnd = build_version_condition($version);

        $sql = "SELECT SUM(Applicationsunattended) AS total
            FROM (
                SELECT COUNT(DISTINCT ms.member_id) AS Applicationsunattended
                FROM member_schemes ms
                INNER JOIN district d ON ms.district_id = d.id
                LEFT JOIN (
                    SELECT MIN(id) AS min_id
                    FROM member_schemes
                    WHERE member_scheme_active = '1'
                      AND noscheme = '0'
                    GROUP BY member_id
                ) min_schemes ON ms.id = min_schemes.min_id
                WHERE ms.member_scheme_active = '1'
                  AND ms.sent_approve = '0'
                  AND ms.reject_status = '0'
                  AND ms.noscheme = '0'
                  AND min_schemes.min_id IS NOT NULL
                  {$verAnd}
            ) AS t";

        return $this->countQuery($sql);
    }


    /**
     * Members having no scheme.
     */
    private function getNoSchemeMembers(string $version): int
    {
        $verAnd = build_version_condition($version);

        $sql = "SELECT COUNT(DISTINCT ms.member_id) AS total
            FROM member_schemes ms
            WHERE ms.member_id NOT IN (
                SELECT DISTINCT dms.member_id
                FROM member_schemes dms
                WHERE dms.noscheme = '0'
                  AND dms.member_scheme_active = '1'
            )
            AND ms.member_scheme_active = '1'
            AND ms.noscheme = '1'
            {$verAnd}";

        return $this->countQuery($sql);
    }


    /**
     * Sanctioned / approved members.
     */
    private function getSanctionedMembers(string $version): int
    {
        $verAnd = build_version_condition($version);
        $cond = get_ms_conditions($version);

        $sql = "SELECT COUNT(DISTINCT member_id) AS total
            FROM member_schemes ms
            WHERE member_scheme_active = '1'
              AND (
                  ms.sention_status = '1'
                  {$cond['rejected_after_approved_or']}
              )
              {$verAnd}";

        return $this->countQuery($sql);
    }


    /**
     * Members forwarded to bank.
     */
    private function getForwardedToBankMembers(string $version): int
    {
        $verAnd = build_version_condition($version);

        $sql = "SELECT COUNT(DISTINCT member_id) AS total
            FROM member_schemes
            WHERE forwarded_to_bank IS NOT NULL
            {$verAnd}";

        return $this->countQuery($sql);
    }


    /**
     * Loan sanctioned members.
     */
    private function getLoanSanctionMembers(string $version): int
    {
        $verAnd = build_version_condition($version);
        $cond = get_ms_conditions($version);

        $sql = "SELECT COUNT(DISTINCT member_id) AS total
            FROM member_schemes
            WHERE radiobuttonStatus {$cond['loan_sanction_in']}
            {$verAnd}";

        return $this->countQuery($sql);
    }


    /**
     * Rejected / not interested / not traced members.
     *
     * status:
     * 1 = Rejected
     * 2 = Not Interested
     * 3 = Not Traced
     */
    private function getRejectedMembers(int $status, string $version): int
    {
        $verAnd = build_version_condition($version);
        $cond = get_ms_conditions($version);

        if ($status === 2) {
            $sql = "SELECT SUM(total) AS total
                FROM (
                    SELECT COUNT(DISTINCT ms.member_id) AS total
                    FROM member_schemes ms
                    WHERE ms.member_scheme_active = '1'
                      {$cond['rejected_after_approved_and']}
                      AND ms.noscheme = '0'
                      {$verAnd}
                ) AS t";
        } else {
            $sql = "SELECT SUM(total) AS total
                FROM (
                    SELECT COUNT(DISTINCT ms.member_id) AS total
                    FROM member_schemes ms
                    WHERE ms.member_scheme_active = '1'
                      AND ms.reject_status = ?
                      AND ms.noscheme = '0'
                      {$verAnd}

                    UNION

                    SELECT COUNT(DISTINCT member_id) AS total
                    FROM member_schemes
                    WHERE sention_status = '1'
                      AND radiobuttonStatus = '5'
                      {$verAnd}
                ) AS t";

            return $this->countQuery($sql, [$status]);
        }

        return $this->countQuery($sql);
    }


    /**
     * Loan disbursed members.
     */
    private function getLoanDisbursedMembers(string $version): int
    {
        $verAnd = build_version_condition($version);
        $cond = get_ms_conditions($version);

        $sql = "SELECT COUNT(DISTINCT member_id) AS total
            FROM member_schemes
            WHERE radiobuttonStatus {$cond['loan_disbursed_in']}
            {$verAnd}";

        return $this->countQuery($sql);
    }

    /**
     * Application statistics.
     *
     * The first-record-per-member rule from the old application_received()
     * method is preserved.
     */
    private function getApplicationStats(string $version): array
    {
        $versions = $this->getVersions($version);
        $placeholders = implode(',', array_fill(0, count($versions), '?'));

        $applicationsReceived = $this->countQuery(
            "SELECT COUNT(DISTINCT ms.member_id) AS total
             FROM member_schemes ms
             INNER JOIN district d
                 ON ms.district_id = d.id
             WHERE ms.id IN (
                 SELECT MIN(ms2.id)
                 FROM member_schemes ms2
                 WHERE ms2.member_scheme_active = '1'
                 AND ms2.noscheme = '0'
                 GROUP BY ms2.member_id
             )
             AND ms.member_scheme_active = '1'
             AND ms.noscheme = '0'
             AND ms.app_version IN ($placeholders)",
            $versions
        );

        $familyApplicationsReceived = $this->countQuery(
            "SELECT COUNT(DISTINCT family_id) AS total
             FROM member_schemes
             WHERE member_scheme_active = '1'
             AND noscheme = '0'
             AND app_version IN ($placeholders)",
            $versions
        );

        $noSchemeFamilies = $this->countQuery(
            "SELECT COUNT(DISTINCT ms.family_id) AS total
             FROM member_schemes ms
             WHERE ms.member_scheme_active = '1'
             AND ms.noscheme = '1'
             AND ms.family_id NOT IN (
                 SELECT DISTINCT dms.family_id
                 FROM member_schemes dms
                 WHERE dms.noscheme = '0'
                 AND dms.member_scheme_active = '1'
             )"
        );

        return [
            'applications_received'        => $applicationsReceived,
            'family_applications_received'  => $familyApplicationsReceived,
            'no_scheme_families'            => $noSchemeFamilies,
        ];
    }

    /**
     * Reported-family statistics.
     */
    private function getReportedStats(string $version): array
    {
        $versions = $this->getVersions($version);
        $placeholders = implode(',', array_fill(0, count($versions), '?'));

        $incomeMismatch = $this->countQuery(
            "SELECT COUNT(DISTINCT family_id) AS total
             FROM report_member
             WHERE income_mismatch != ''
             AND app_version IN ($placeholders)",
            $versions
        );

        $splittedFamilies = $this->countQuery(
            "SELECT COUNT(DISTINCT family_id) AS total
             FROM report_member
             WHERE splitted_family != ''
             AND app_version IN ($placeholders)",
            $versions
        );

        $npaMarked = $this->countQuery(
            "SELECT COUNT(*) AS total
             FROM member_schemes
             WHERE radiobuttonStatus = '21'
             AND app_version IN ($placeholders)",
            $versions
        );

        return [
            'income_mismatch'  => $incomeMismatch,
            'splitted_families' => $splittedFamilies,
            'npa_marked'       => $npaMarked,
        ];
    }

    /**
     * Eligible Families
     *
     * Counts records from all four Mela eligibility tables.
     * Preserves the original UNION behavior.
     */
    private function getEligibleFamilies(): int
    {
        $sql = "SELECT SUM(total) AS total
        FROM (
            SELECT COUNT(*) AS total
            FROM tbl_mela_schedule_agewise_rec_new

            UNION

            SELECT COUNT(*) AS total
            FROM march_mela_schedule_eligible_famlies

            UNION

            SELECT COUNT(*) AS total
            FROM june_mela_families_scheduled

            UNION

            SELECT COUNT(*) AS total
            FROM mela_phase_4_eligible_families
        ) AS t
    ";

        $row = $this->db->query($sql)->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Eligible Members
     *
     * Excludes district code 25.
     * Age between 18 and 59.
     * Filters by dashboard version.
     */
    private function getEligibleMembers(string $version): int
    {
        $versions = $this->getVersions($version);

        $placeholders = implode(
            ',',
            array_fill(0, count($versions), '?')
        );

        $sql = "SELECT COUNT(memberID) AS total
        FROM family_details_new
        WHERE seccdCode != ?
          AND age BETWEEN ? AND ?
          AND app_version IN ($placeholders)
    ";

        $binds = array_merge(
            ['25', 18, 59],
            $versions
        );

        $row = $this->db->query($sql, $binds)->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Get unattended families
     */
    private function getUnattendedFamilies(string $version): int
    {
        $verAnd = build_version_condition($version, 't.app_version');

        $sql = "
        SELECT SUM(Applicationsunattended) AS totalunatt
        FROM (
            SELECT COUNT(DISTINCT t.family_id) AS Applicationsunattended
            FROM (
                SELECT
                    ms.family_id,
                    ms.member_id,
                    ms.district_id,
                    ms.reject_status,
                    ms.app_version
                FROM member_schemes ms
                WHERE ms.family_id NOT IN (
                    SELECT ms2.family_id
                    FROM member_schemes ms2
                    WHERE ms2.member_scheme_active = '1'
                      AND ms2.noscheme = '0'
                      AND (
                          ms2.reject_status = '1'
                          OR ms2.sent_approve = '1'
                      )
                )
                AND ms.member_scheme_active = '1'
                AND ms.noscheme = '0'
            ) t
            INNER JOIN district d ON t.district_id = d.id
            WHERE t.reject_status = '0'
            {$verAnd}
            GROUP BY d.dist_name
        ) AS result
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();
        return (int) ($row['totalunatt'] ?? 0);
    }


    /**
     * Get families that opted for no scheme
     */
    private function getNoSchemeOptedFamilies(): int
    {
        $sql = "
        SELECT COUNT(DISTINCT ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.family_id NOT IN (
            SELECT DISTINCT dms.family_id
            FROM member_schemes dms
            WHERE dms.noscheme = '0'
              AND dms.member_scheme_active = '1'
        )
        AND ms.member_scheme_active = '1'
        AND ms.noscheme = '1'
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get sanctioned families
     */
    private function getSanctionedFamilies(string $version): int
    {
        $verAnd = build_version_condition($version, 'ms.app_version');
        $cond = get_ms_conditions($version);

        $sql = "
        SELECT COUNT(DISTINCT ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.member_scheme_active = '1'
          AND (
              ms.sention_status = '1'
              {$cond['rejected_after_approved_or']}
          )
          {$verAnd}
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get families forwarded to bank
     */
    private function getForwardedToBankFamilies(string $version): int
    {
        $verAnd = build_version_condition($version, 'app_version');

        $sql = "
        SELECT COUNT(DISTINCT family_id) AS total
        FROM member_schemes
        WHERE forwarded_to_bank IS NOT NULL
        {$verAnd}
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get loan sanctioned families
     */
    private function getLoanSanctionFamilies(string $version): int
    {
        $verAnd = build_version_condition($version, 'app_version');
        $cond = get_ms_conditions($version);

        $sql = "
        SELECT COUNT(DISTINCT family_id) AS total
        FROM member_schemes
        WHERE radiobuttonStatus {$cond['loan_sanction_in']}
        {$verAnd}
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get loan disbursed families
     */
    private function getLoanDisbursedFamilies(string $version): int
    {
        $verAnd = build_version_condition($version, 'app_version');
        $cond = get_ms_conditions($version);

        $sql = "
        SELECT COUNT(DISTINCT family_id) AS total
        FROM member_schemes
        WHERE radiobuttonStatus {$cond['loan_disbursed_in']}
        {$verAnd}
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get rejected / not interested / not traced families
     *
     * Status:
     * 1 = Rejected
     * 2 = Not Interested
     * 3 = Not Traced
     */
    private function getRejectedFamilies(int $status, string $version): int
    {
        $verAnd = build_version_condition($version, 'ms.app_version');
        $cond = get_ms_conditions($version);

        $sql = "
        SELECT COUNT(DISTINCT ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.family_id NOT IN (
            SELECT ms2.family_id
            FROM member_schemes ms2
            WHERE ms2.member_scheme_active = '1'
              AND ms2.reject_status = '0'
              AND ms2.noscheme = '0'
              AND (
                  ms2.sention_status = '1'
                  OR ms2.sent_approve = '1'
              )
        )
        AND ms.member_scheme_active = '1'
        AND ms.reject_status = ?
        AND ms.noscheme = '0'
        {$verAnd}
    ";

        if ($status === 2) {
            $sql = "
            SELECT COUNT(DISTINCT ms.family_id) AS total
            FROM member_schemes ms
            WHERE ms.family_id NOT IN (
                SELECT ms2.family_id
                FROM member_schemes ms2
                WHERE ms2.member_scheme_active = '1'
                  AND ms2.reject_status = '0'
                  AND ms2.noscheme = '0'
                  AND (
                      ms2.sention_status = '1'
                      OR ms2.sent_approve = '1'
                  )
            )
            AND ms.member_scheme_active = '1'
            {$cond['rejected_after_approved_and']}
            AND ms.noscheme = '0'
            {$verAnd}
        ";

            $query = $this->db->query($sql);
        } else {
            $query = $this->db->query($sql, [$status]);
        }

        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get families rejected by bank
     */
    private function getRejectedByBankFamilies(): int
    {
        $sql = "
        SELECT COUNT(DISTINCT ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.member_scheme_active = '1'
          AND ms.reject_status = '1'
          AND ms.radiobuttonStatus = '5'
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get wage employment families
     */
    private function getWageEmploymentFamilies(): int
    {
        $sql = "
        SELECT COUNT(DISTINCT ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.member_scheme_active = '1'
          AND ms.sent_approve = '1'
          AND ms.sention_status = '1'
          AND ms.radiobuttonStatus IN ('2', '9')
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * Get private sector families
     *
     * Preserves original CI3 COUNT(family_id) behavior.
     */
    private function getTotalPrivateSectorFamilies(): int
    {
        $sql = "
        SELECT COUNT(ms.family_id) AS total
        FROM member_schemes ms
        WHERE ms.newschm_id = '69'
          AND ms.newdepart_id = '13'
          AND ms.member_scheme_active = '1'
          AND ms.sent_approve = '1'
          AND ms.radiobuttonStatus = '9'
          AND ms.sention_status = '1'
          AND ms.noscheme = '0'
    ";

        $query = $this->db->query($sql);
        $row = $query->getRowArray();

        return (int) ($row['total'] ?? 0);
    }

    /**
     * Phase 1 Mela statistics
     */
    public function getMelaStatsPhase1(): array
    {
        $sql = "
        SELECT SUM(dayDate) AS dayDate, SUM(Total) AS Total
        FROM (
            SELECT SUM(dayDate) AS dayDate, SUM(melaVenue) AS Total
            FROM (
                SELECT
                    COUNT(DISTINCT dayDate) AS dayDate,
                    COUNT(DISTINCT melaVenue) AS melaVenue
                FROM tbl_mela_schedule
                WHERE part < '50'
                GROUP BY melaVenue
            ) a

            UNION

            SELECT SUM(dayDate) AS dayDate, 0 AS Total
            FROM (
                SELECT
                    COUNT(DISTINCT dayDate) AS dayDate,
                    COUNT(DISTINCT melaVenue) AS melaVenue
                FROM tbl_follow_up_sechedule
                WHERE part < '50'
                GROUP BY melaVenue
            ) b
        ) t
    ";

        return $this->db->query($sql)->getRowArray() ?? [
            'dayDate' => 0,
            'Total'   => 0
        ];
    }


    /**
     * Phase 2 Mela statistics
     */
    public function getMelaStatsPhase2(): array
    {
        $sql = "
        SELECT
            SUM(days) AS mela_days,
            SUM(melaVenue) AS total_mela_venues,
            SUM(melas) AS melas
        FROM (
            SELECT
                0 AS days,
                COUNT(DISTINCT melaVenue) AS melaVenue,
                COUNT(DISTINCT start_date, melaVenue) AS melas
            FROM mela_schedule
            WHERE phase = '2'

            UNION

            SELECT
                SUM(start_date) AS days,
                0 AS melaVenue,
                0 AS melas
            FROM (
                SELECT DATEDIFF(end_date, start_date) + 1 AS start_date
                FROM mela_schedule
                WHERE phase = '2'
            ) g
        ) t
    ";

        return $this->db->query($sql)->getRowArray() ?? [
            'mela_days' => 0,
            'total_mela_venues' => 0,
            'melas' => 0
        ];
    }


    /**
     * Phase 3 Mela statistics
     */
    public function getMelaStatsPhase3(): array
    {
        $sql = "
        SELECT
            SUM(days) AS mela_days,
            SUM(melaVenue) AS total_mela_venues,
            SUM(melas) AS melas
        FROM (
            SELECT
                0 AS days,
                COUNT(DISTINCT melaVenue) AS melaVenue,
                COUNT(DISTINCT start_date, melaVenue) AS melas
            FROM mela_schedule
            WHERE phase = '3'
              AND start_date <= ?

            UNION

            SELECT
                SUM(start_date) AS days,
                0 AS melaVenue,
                0 AS melas
            FROM (
                SELECT DATEDIFF(end_date, start_date) + 1 AS start_date
                FROM mela_schedule
                WHERE phase = '3'
                  AND start_date <= ?
                GROUP BY start_date, melavenue
            ) g
        ) t
    ";

        $today = date('Y-m-d');

        return $this->db->query($sql, [$today, $today])->getRowArray() ?? [
            'mela_days' => 0,
            'total_mela_venues' => 0,
            'melas' => 0
        ];
    }


    /**
     * Harhit Mela statistics
     */
    public function getHarhitMelaStats(): array
    {
        $today = date('Y-m-d');

        $sql = "
        SELECT
            SUM(days) AS mela_days,
            SUM(melaVenue) AS total_mela_venues,
            SUM(melas) AS melas
        FROM (
            SELECT
                0 AS days,
                COUNT(DISTINCT location) AS melaVenue,
                COUNT(DISTINCT meladate, location) AS melas
            FROM december_mela_2022
            WHERE mela_phase != '1'
              AND meladate <= ?

            UNION

            SELECT
                SUM(start_date) AS days,
                0 AS melaVenue,
                0 AS melas
            FROM (
                SELECT DATEDIFF(meladate, meladate) + 1 AS start_date
                FROM december_mela_2022
                WHERE mela_phase != '1'
                  AND meladate <= ?
                GROUP BY meladate, location
            ) g
        ) t
    ";

        return $this->db->query($sql, [$today, $today])->getRowArray() ?? [
            'mela_days' => 0,
            'total_mela_venues' => 0,
            'melas' => 0
        ];
    }


    /**
     * Phase 4 Mela statistics
     */
    public function getMelaStatsPhase4(): array
    {
        $sql = "
        SELECT
            SUM(days) AS mela_days,
            SUM(melaVenue) AS total_mela_venues,
            SUM(melas) AS melas
        FROM (
            SELECT
                0 AS days,
                COUNT(DISTINCT melaVenue) AS melaVenue,
                COUNT(DISTINCT start_date, melaVenue) AS melas
            FROM mela_phase_4_schedule_id
            WHERE PHASE = '4'

            UNION

            SELECT
                SUM(start_date) AS days,
                0 AS melaVenue,
                0 AS melas
            FROM (
                SELECT DATEDIFF(end_date, start_date) + 1 AS start_date
                FROM mela_phase_4_schedule_id
                WHERE PHASE = '4'
                GROUP BY start_date, melavenue
            ) g
        ) t
    ";

        return $this->db->query($sql)->getRowArray() ?? [
            'mela_days' => 0,
            'total_mela_venues' => 0,
            'melas' => 0
        ];
    }

    /**
     * HKRN approved applications
     */
    public function getJoinedHkrnApplications(): int
    {
        $sql = "
        SELECT COUNT(DISTINCT member_id) AS total
        FROM member_schemes ms
        WHERE ms.member_scheme_active = '1'
          AND ms.sent_approve = '1'
          AND ms.sention_status = '1'
          AND ms.newdepart_id = '25'
          AND ms.newschm_id = '70'
    ";

        return (int) ($this->db->query($sql)->getRowArray()['total'] ?? 0);
    }


    /**
     * Approved Harhit applications
     */
    public function getApprovedHarhitApplications(): int
    {
        $sql = "
        SELECT COUNT(DISTINCT member_id) AS total
        FROM member_schemes ms
        WHERE ms.member_scheme_active = '1'
          AND ms.sent_approve = '1'
          AND ms.sention_status = '1'
          AND ms.newdepart_id = '19'
          AND ms.newschm_id = '42'
    ";

        return (int) ($this->db->query($sql)->getRowArray()['total'] ?? 0);
    }


    /**
     * Rejection request statistics
     *
     * $status:
     * 1 = Pending
     * 2 = Approved
     * 3 = Disapproved
     *
     * $requestType:
     * 5 = Not Interested
     * null = Normal rejection request (request_type != 5)
     */
    private function getRejectionRequestCount(
        string $version,
        int $status,
        ?int $requestType = null
    ): int {
        $versionCondition = build_version_condition($version, 'ms.app_version');

        $requestCondition = ($requestType === 5)
            ? "rd.request_type = '5'"
            : "rd.request_type != '5'";

        $sql = "
        SELECT SUM(total) AS total
        FROM (
            SELECT COUNT(*) AS total
            FROM (
                SELECT MAX(rr.id) AS max_id
                FROM reject_requests rr
                GROUP BY rr.ms_id
            ) max_ids
            INNER JOIN reject_requests rd
                ON max_ids.max_id = rd.id
               AND {$requestCondition}
            INNER JOIN member_schemes ms
                ON rd.ms_id = ms.id
               {$versionCondition}
            WHERE rd.status = ?
            GROUP BY rd.ms_id
        ) t
    ";

        $row = $this->db->query($sql, [$status])->getRowArray();

        return (int) ($row['total'] ?? 0);
    }


    /**
     * NPA marked count
     * Preserves original COUNT(*) behavior.
     */
    public function getNpaMarkedCount(string $version): int
    {
        $versionCondition = build_version_condition($version, 'ms.app_version');

        $sql = "
        SELECT COUNT(*) AS total
        FROM member_schemes ms
        WHERE ms.radiobuttonStatus = '21'
        {$versionCondition}
    ";

        return (int) ($this->db->query($sql)->getRowArray()['total'] ?? 0);
    }


    private function getHighlightStats(string $version): array
    {
        return [
            'joined_hkrn_applications'     => $this->getJoinedHkrnApplications(),
            'approved_harhit_applications' => $this->getApprovedHarhitApplications(),
            'npa_marked'                   => $this->getNpaMarkedCount($version),
        ];
    }

    //  new cloude code
    public function getGroupStats(string $group, string $version): array
    {
        if (!in_array($version, ['1', '2'], true)) {
            throw new \InvalidArgumentException('Invalid dashboard version.');
        }

        return match ($group) {
            'overview'     => ['administration' => $this->getOverviewStats()],
            'highlights' => ['administration' => $this->getHighlightStats($version)],
            'adc'          => ['administration' => $this->getAdcStats($version)],
            'mela'         => ['melaStats' => [
                'phase_1' => $this->getMelaStatsPhase1(),
                'phase_2' => $this->getMelaStatsPhase2(),
                'phase_3' => $this->getMelaStatsPhase3(),
                'harhit'  => $this->getHarhitMelaStats(),
                'phase_4' => $this->getMelaStatsPhase4(),
            ]],
            'families'     => ['families'     => $this->getFamilyStats($version)],
            'members'      => ['members'      => $this->getMemberStats($version)],
            'applications' => ['applications' => $this->getApplicationStats($version)],
            'reported'     => ['reported'     => $this->getReportedStats($version)],
            default        => throw new \InvalidArgumentException('Invalid group.'),
        };
    }

    /** Light counts: shown immediately on page load. */
    private function getOverviewStats(): array
    {
        return [
            'districts'    => 22,
            'departments'  => $this->countQuery("SELECT COUNT(*) AS total FROM departments_list WHERE `status` = ?", ['1']),
            'schemes'      => $this->countQuery("SELECT COUNT(*) AS total FROM scheme_list WHERE `status` = ?", ['1']),
            'formed_zones' => $this->countQuery("SELECT COUNT(*) AS total FROM alloted_zones WHERE district_id != ?", ['25']),
            'total_zones'  => $this->countQuery("SELECT COUNT(DISTINCT Zonecode) AS total FROM new_masters WHERE DistrictSeccode != ?", ['25']),
        ];
    }

    /** ADC submissions + HKRN/Harhit + NPA: heavy, loaded on tab click. */
    private function getAdcStats(string $version): array
    {
        return [
            'rejection_pending'            => $this->getRejectionRequestCount($version, 1),
            'rejection_approved'           => $this->getRejectionRequestCount($version, 2),
            'rejection_disapproved'        => $this->getRejectionRequestCount($version, 3),
            'not_interested_pending'       => $this->getRejectionRequestCount($version, 1, 5),
            'not_interested_approved'      => $this->getRejectionRequestCount($version, 2, 5),
            'not_interested_disapproved'   => $this->getRejectionRequestCount($version, 3, 5),
        ];
    }




    // ------------------------------------------------------------------
    // FAMILY WISE
    // ------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>> district rows (sorted) followed by one "Total" row
     */
    public function getFamilyWise(string $version = '1'): array
    {
        $cond = get_ms_conditions($version);
        $act  = self::ACTIVE;

        $ms = static fn(string $expr, string $where): array => [
            'district' => 'd.dist_name',
            'expr'     => $expr,
            'from'     => self::MS_FROM,
            'where'    => $where,
            'group'    => 'd.dist_name',
        ];

        // Applications of a family that has no approved / rejected scheme (old "unattended" logic).
        $unattendedFrom = "(SELECT ms.family_id, ms.district_id, ms.reject_status
                            FROM member_schemes ms
                            WHERE NOT EXISTS (
                                SELECT 1 FROM member_schemes x
                                WHERE x.family_id = ms.family_id
                                  AND ((x.member_scheme_active = '1' AND x.noscheme = '0' AND x.reject_status = '1')
                                       OR x.sent_approve = '1')
                            )
                            AND ms.member_scheme_active = '1'
                            AND ms.noscheme = '0') t
                           INNER JOIN district d ON t.district_id = d.id";

        $branches = [
            'DistrictCount' => [
                'district' => 'd.dist_name',
                'id'       => 'MAX(d.id)',
                'expr'     => 'COUNT(*)',
                'from'     => 'district d',
                'group'    => 'd.dist_name',
            ],
            'EligibleFamilycount' => [
                'district' => 'p.districtName',
                'expr'     => 'SUM(p.cnt)',
                'from'     => $this->eligibleFamiliesFrom(),
                'group'    => 'p.districtName',
            ],
            'FamilySurveyed'       => $ms('COUNT(DISTINCT ms.family_id)', $act),
            'ApplicationsReceived' => $ms('COUNT(DISTINCT ms.family_id)', "{$act} AND ms.noscheme = '0'"),
            'Applicationsunattended' => [
                'district' => 'd.dist_name',
                'expr'     => 'COUNT(DISTINCT t.family_id)',
                'from'     => $unattendedFrom,
                'where'    => "t.reject_status = '0'",
                'group'    => 'd.dist_name',
            ],
            'ApplicationsInprogress' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.family_id = ms.family_id
                               AND x.member_scheme_active = '1'
                               AND x.sent_approve = '1'
                               AND x.sention_status = '1')
                 AND {$act} AND ms.sent_approve = '1' AND ms.sention_status = '0'"
            ),
            'ApplicationsRejected' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.family_id = ms.family_id
                               AND x.member_scheme_active = '1'
                               AND x.reject_status = '0'
                               AND x.noscheme = '0'
                               AND (x.sention_status = '1' OR x.sent_approve = '1'))
                 AND {$act} AND ms.reject_status IN ('1','2') AND ms.noscheme = '0'"
            ),
            'ApplicationsSanction' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'"
            ),
            'noscheme' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "NOT EXISTS (SELECT 1 FROM member_schemes dms
                             WHERE dms.family_id = ms.family_id
                               AND dms.noscheme = '0'
                               AND dms.member_scheme_active = '1')
                 AND {$act} AND ms.noscheme = '1'"
            ),
            'LoanApplication' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "ms.radiobuttonStatus {$cond['loan_sanction_in']} AND {$act} AND ms.noscheme = '0'"
            ),
            'LoanDisbursed' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "ms.radiobuttonStatus {$cond['loan_disbursed_in']} AND {$act} AND ms.noscheme = '0'"
            ),
            'forwardtobank' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "ms.forwarded_to_bank IS NOT NULL AND {$act}"
            ),
            'wage_emp' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
                 AND ms.radiobuttonStatus IN ('2','9')"
            ),
            'training' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
                 AND (ms.radiobuttonStatus = '4' OR ms.training_honorarium_status = '2')"
            ),
            'honorarium' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
                 AND (ms.radiobuttonStatus = '6' OR ms.training_honorarium_status = '3')"
            ),
            'apporved_no_action' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
                 AND ms.forwarded_to_bank IS NULL"
            ),
            'forwarded_to_bank_no_action' => $ms(
                'COUNT(DISTINCT ms.family_id)',
                "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
                 AND ms.forwarded_to_bank IS NOT NULL"
            ),
        ];

        $rows = $this->runReport(self::FAMILY_COLUMNS, $branches, '');

        return $this->finalise(
            $rows,
            self::FAMILY_COLUMNS,
            static function (array $r): array {
                $r['pending_disbursal'] = ($r['LoanApplication'] ?? 0) - ($r['LoanDisbursed'] ?? 0);

                // These four columns are shown by the old view but were never calculated
                // by the old family-wise query. Kept as null so the view prints "—".
                $r['not_interested_by_dept'] = null;
                $r['LoanApplicationByDept']  = null;
                $r['LoanDisbursedByDept']    = null;
                $r['Rejected_by_bank']       = null;

                return $r;
            }
        );
    }

    /** Eligible families come from four mela tables, grouped by district name. */
    private function eligibleFamiliesFrom(): string
    {
        return "(
            SELECT fn.districtName AS districtName, COUNT(DISTINCT fn.familyid) AS cnt
            FROM tbl_mela_schedule_agewise_rec_new fn
            GROUP BY fn.districtName

            UNION ALL
            SELECT mf.districtName, COUNT(DISTINCT mf.familyID)
            FROM march_mela_schedule_eligible_famlies mf
            GROUP BY mf.districtName

            UNION ALL
            SELECT mf.districtName, COUNT(DISTINCT mf.familyID)
            FROM june_mela_scheduling_eligible_famlies_with_venue_copy2 mf
            WHERE mf.is_ladd = '1' AND mf.is_scheduled = '1'
            GROUP BY mf.districtName

            UNION ALL
            SELECT mf.districtName, COUNT(DISTINCT mf.familyID)
            FROM mela_phase_4_eligible_families mf
            GROUP BY mf.districtName
        ) p";
    }

    // ------------------------------------------------------------------
    // MEMBER WISE
    // ------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>> district rows (sorted) followed by one "Total" row
     */
    // public function getMemberWise(string $version, int $melaPhase = 0, int $isSsa = 0): array
    // {
    //     $verAnd = build_version_condition($version);   // values are intval()'d
    //     $cond   = get_ms_conditions($version, $melaPhase);
    //     $act    = self::ACTIVE;

    //     // Version / phase conditions for family_details_new (fn) – same rules as the old code.
    //     $verFdn = $verAnd;

    //     if ($melaPhase > 0) {
    //         $verAnd .= " AND ms.mela_phase = {$melaPhase} AND ms.is_ssa = {$isSsa}";

    //         if ($isSsa !== 0) {
    //             $verFdn = " AND is_ssa_pushed = {$isSsa}";
    //         } else {
    //             $verFdn .= " {$cond['fdn_phase_and']} AND is_ssa_pushed = {$isSsa}";
    //         }
    //     } else {
    //         $verFdn = ' AND ((fn.app_version = 2 AND fn.PHASE IN (14, 16) AND fn.is_ssa_pushed = 0)'
    //             . ' OR fn.is_ssa_pushed = 1)';
    //     }

    //     $ms = static fn(string $expr, string $where): array => [
    //         'district' => 'd.dist_name',
    //         'expr'     => $expr,
    //         'from'     => self::MS_FROM,
    //         'where'    => $where,
    //         'group'    => 'd.dist_name',
    //     ];

    //     $cm = 'COUNT(DISTINCT ms.member_id)';

    //     $branches = [
    //         'DistrictCount' => [
    //             'district' => 'd.dist_name',
    //             'id'       => 'MAX(d.id)',
    //             'expr'     => 'COUNT(*)',
    //             'from'     => 'district d',
    //             'group'    => 'd.dist_name',
    //         ],
    //         'FamilyCount' => [
    //             'district' => 'fn.districtName',
    //             'expr'     => 'COUNT(DISTINCT fn.familyID)',
    //             'from'     => 'family_details_new fn',
    //             'where'    => "fn.hofName = 'H' {$verFdn}",
    //             'group'    => 'fn.districtName',
    //         ],
    //         'FamilySurveyed' => $ms('COUNT(DISTINCT ms.family_id)', "{$act} {$verAnd}"),
    //         'MembersSurveyed' => $ms($cm, "{$act} {$cond['no_schm_and']} {$verAnd}"),

    //         'ApplicationsReceived' => $ms(
    //             $cm,
    //             "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
    //                        WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
    //                        GROUP BY m.member_id)
    //              AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),

    //         'Applicationsunattended' => $ms(
    //             $cm,
    //             "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
    //                        WHERE NOT EXISTS (SELECT 1 FROM member_schemes x
    //                                          WHERE x.member_id = m.member_id
    //                                            AND x.member_scheme_active = '1'
    //                                            AND x.sent_approve = '1')
    //                          AND m.member_scheme_active = '1' AND m.noscheme = '0'
    //                        GROUP BY m.member_id)
    //              AND {$act} AND ms.sent_approve = '0' AND ms.noscheme = '0'
    //              AND ms.reject_status = '0' {$verAnd}"
    //         ),

    //         'ApplicationsInprogress' => $ms(
    //             $cm,
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$verAnd}"
    //         ),

    //         'ApplicationsSanction' => $ms(
    //             $cm,
    //             "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$verAnd}"
    //         ),

    //         'ZoneName' => [
    //             'district' => 'dname',
    //             'expr'     => 'COUNT(DISTINCT Zone)',
    //             'from'     => 'new_masters',
    //             'group'    => 'dname',
    //         ],

    //         'noscheme' => $ms(
    //             $cm,
    //             "NOT EXISTS (SELECT 1 FROM member_schemes dms
    //                          WHERE dms.member_id = ms.member_id
    //                            AND dms.noscheme = '0'
    //                            AND dms.member_scheme_active = '1')
    //              AND {$act} AND ms.noscheme = '1' {$verAnd}"
    //         ),

    //         'LoanApplication' => $ms(
    //             $cm,
    //             "ms.radiobuttonStatus {$cond['loan_sanction_bank_in']}
    //              AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),
    //         'LoanDisbursed' => $ms(
    //             $cm,
    //             "ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']}
    //              AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),

    //         // Loan sanctioned / disbursed at department level (mostly dept id 9 and 21)
    //         'LoanApplicationByDept' => $ms(
    //             $cm,
    //             "ms.radiobuttonStatus {$cond['loan_sanction_dept_in']}
    //              AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),
    //         'LoanDisbursedByDept' => $ms(
    //             $cm,
    //             "ms.radiobuttonStatus {$cond['loan_disbursed_in_dept']} AND ms.forwarded_to_bank IS NULL
    //              AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),

    //         'Rejected_by_dept' => $ms(
    //             $cm,
    //             "{$act} AND ms.noscheme = '0' {$cond['rejected']} {$verAnd}"
    //         ),
    //         'not_interested_by_dept' => $ms(
    //             $cm,
    //             "{$act} {$cond['rejected_after_approved_and']} {$verAnd}"
    //         ),

    //         'apporved_no_action' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
    //              AND ms.forwarded_to_bank IS NULL {$verAnd}"
    //         ),
    //         'wage_emp' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1' {$cond['wage_in']} {$verAnd}"
    //         ),
    //         'training_given' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1' {$cond['training_given']} {$verAnd}"
    //         ),
    //         'honorarium_given' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1' {$cond['honorarium_given']} {$verAnd}"
    //         ),

    //         'forwarded_to_bank' => $ms(
    //             $cm,
    //             "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
    //              {$cond['excluded_case_from_fwd_bank']} {$verAnd}"
    //         ),
    //         'forwarded_to_bank_no_action' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
    //              AND ms.forwarded_to_bank IS NOT NULL {$verAnd}"
    //         ),
    //         'pending_disbursal' => $ms(
    //             $cm,
    //             "{$act} AND ms.sention_status = '1'
    //              AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} {$verAnd}"
    //         ),
    //         'recjeted_by_bank' => $ms(
    //             $cm,
    //             "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
    //              {$cond['rejected_after_fwd_to_bank_and']} {$cond['and_not']} {$verAnd}"
    //         ),
    //     ];

    //     $rows = $this->runReport(self::MEMBER_COLUMNS, $branches, "WHERE District <> 'TEST DISTRICT'");

    //     return $this->finalise(
    //         $rows,
    //         self::MEMBER_COLUMNS,
    //         static function (array $r): array {
    //             $r['percentage'] = ($r['FamilyCount'] ?? 0) > 0
    //                 ? round(($r['FamilySurveyed'] / $r['FamilyCount']) * 100, 2)
    //                 : null;

    //             return $r;
    //         }
    //     );
    // }

    // ------------------------------------------------------------------
    // Query builder helpers
    // ------------------------------------------------------------------

    /**
     * @param list<string>                $columns
     * @param array<string,array<string,string>> $branches metric => definition
     */
    private function runReport(array $columns, array $branches, string $outerWhere): array
    {
        $parts = [];

        foreach ($branches as $metric => $b) {
            $select = [
                "{$b['district']} AS District",
                ($b['id'] ?? 'NULL') . ' AS id',
            ];

            foreach ($columns as $col) {
                $select[] = ($col === $metric ? $b['expr'] : '0') . " AS {$col}";
            }

            $sql = 'SELECT ' . implode(', ', $select) . ' FROM ' . $b['from'];

            if (! empty($b['where'])) {
                $sql .= ' WHERE ' . $b['where'];
            }

            $parts[] = $sql . ' GROUP BY ' . $b['group'];
        }

        $sums = implode(', ', array_map(static fn(string $c): string => "SUM({$c}) AS {$c}", $columns));

        $sql = "SELECT District, MAX(id) AS id, {$sums}
                FROM (" . implode("\nUNION ALL\n", $parts) . ") tbb
                {$outerWhere}
                GROUP BY District";

        return $this->db->query($sql)->getResultArray();
    }

    /**
     * Cast numbers, build the Total row (before district 25 is removed, like the old SQL),
     * hide district 25, sort by name and append Total.
     *
     * @param list<string> $columns
     */
    private function finalise(array $rows, array $columns, callable $derive): array
    {
        $total = ['District' => 'Total', 'id' => ''];

        foreach ($columns as $c) {
            $total[$c] = 0;
        }

        foreach ($rows as &$row) {
            foreach ($columns as $c) {
                $row[$c]    = (int) ($row[$c] ?? 0);
                $total[$c] += $row[$c];
            }
        }
        unset($row);

        // District id 25 is never shown (same as the old view).
        $rows = array_values(array_filter(
            $rows,
            static fn(array $r): bool => (string) ($r['id'] ?? '') !== '25'
        ));

        usort($rows, static fn(array $a, array $b): int => strcasecmp((string) $a['District'], (string) $b['District']));

        $rows   = array_map($derive, $rows);
        $rows[] = $derive($total);

        return $rows;
    }



    private const DEPARTMENT_COLUMNS = [
        'fwdbank',
        'applicationreceived',
        'applicationinprogress',
        'applicationinrejected',
        'applicationinnotinterested',
        'applicationinrejectedbybank',
        'ApplicationsSanction',
        'honorariumGivenList',
        'loanapplication',
        'trainingapplication',
        'employmentapplication',
        'UnattendedAppli',
        'LoanDisbursed',
        'LoanApplicationByDept',
        'LoanDisbursedByDept',
        'ApplicationsSanction_no_action',
        'fwdbank_no_action',
        'pending_disbursal',
    ];

    /**
     * @return list<array<string,mixed>> department rows (sorted by name) followed by one "Total" row.
     *                                   Keys: departmentid, department, + the DEPARTMENT_COLUMNS.
     */
    // public function getDepartmentWise(string $version, int $melaPhase = 0, int $isSsa = 0): array
    // {
    //     $verAnd = build_version_condition($version);   // values are intval()'d
    //     $cond   = get_ms_conditions($version);
    //     $act    = self::ACTIVE;

    //     if ($melaPhase > 0) {
    //         $verAnd .= " AND ms.mela_phase = {$melaPhase} AND ms.is_ssa = {$isSsa}";
    //     }

    //     $fromDept = 'member_schemes ms INNER JOIN departments_list dl ON ms.newdepart_id = dl.id';

    //     $dept = static fn(string $where): array => [
    //         'district' => 'dl.name',          // runReport() aliases this as "District"; renamed below
    //         'id'       => 'MAX(dl.id)',
    //         'expr'     => 'COUNT(DISTINCT ms.member_id)',
    //         'from'     => $fromDept,
    //         'where'    => $where,
    //         'group'    => 'dl.name',
    //     ];

    //     $branches = [
    //         // every active department, so departments with no applications still appear
    //         '_all' => [
    //             'district' => 'dl.name',
    //             'id'       => 'dl.id',
    //             'expr'     => '0',
    //             'from'     => 'departments_list dl',
    //             'where'    => "dl.status = '1'",
    //             'group'    => 'dl.id, dl.name',
    //         ],

    //         'fwdbank' => $dept(
    //             "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
    //          {$cond['excluded_case_from_fwd_bank']} {$verAnd}"
    //         ),

    //         'applicationreceived' => $dept(
    //             "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
    //                    WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
    //                    GROUP BY m.member_id)
    //          AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),

    //         'applicationinprogress' => $dept(
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$verAnd}"
    //         ),

    //         'applicationinrejected' => $dept("{$act} {$cond['rejected']} {$verAnd}"),

    //         'applicationinnotinterested' => $dept("{$act} {$cond['rejected_after_approved_and']} {$verAnd}"),

    //         'ApplicationsSanction' => $dept(
    //             "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$verAnd}"
    //         ),

    //         'loanapplication' => $dept(
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
    //          AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']} {$verAnd}"
    //         ),

    //         'honorariumGivenList' => $dept(
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
    //          {$cond['honorarium_given']} {$verAnd}"
    //         ),

    //         'trainingapplication' => $dept(
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
    //          {$cond['training_given']} {$verAnd}"
    //         ),

    //         'employmentapplication' => $dept(
    //             "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'
    //          {$cond['wage_in']} {$verAnd}"
    //         ),

    //         // Old query joined `district` and the "first scheme per member" list; kept the same.
    //         'UnattendedAppli' => [
    //             'district' => 'dl.name',
    //             'id'       => 'MAX(dl.id)',
    //             'expr'     => 'COUNT(DISTINCT ms.member_id)',
    //             'from'     => $fromDept . ' INNER JOIN district d ON ms.district_id = d.id',
    //             'where'    => "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
    //                                  WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
    //                                  GROUP BY m.member_id)
    //                        AND {$act} AND ms.sent_approve = '0' AND ms.reject_status = '0'
    //                        AND ms.noscheme = '0' {$verAnd}",
    //             'group'    => 'dl.name',
    //         ],

    //         'LoanDisbursed' => $dept(
    //             "{$act} AND ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']} {$verAnd}"
    //         ),

    //         // Loan sanctioned / disbursed at department level (mostly dept id 9 and 21)
    //         'LoanApplicationByDept' => $dept(
    //             "ms.radiobuttonStatus {$cond['loan_sanction_dept_in']}
    //          AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),
    //         'LoanDisbursedByDept' => $dept(
    //             "ms.radiobuttonStatus {$cond['loan_disbursed_in_dept']}
    //          AND {$act} AND ms.noscheme = '0' {$verAnd}"
    //         ),

    //         'applicationinrejectedbybank' => $dept(
    //             "{$act} AND ms.forwarded_to_bank IS NOT NULL
    //          {$cond['rejected_after_fwd_to_bank_and']} {$cond['and_not']} {$verAnd}"
    //         ),

    //         'ApplicationsSanction_no_action' => $dept(
    //             "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
    //          AND ms.forwarded_to_bank IS NULL {$verAnd}"
    //         ),

    //         'fwdbank_no_action' => $dept(
    //             "{$act} AND ms.sention_status = '1' AND ms.forwarded_to_bank IS NOT NULL
    //          AND ms.radiobuttonStatus IS NULL {$verAnd}"
    //         ),

    //         'pending_disbursal' => $dept(
    //             "{$act} AND ms.sention_status = '1'
    //          AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} {$verAnd}"
    //         ),
    //     ];

    //     $rows = $this->runReport(self::DEPARTMENT_COLUMNS, $branches, '');

    //     // Build output rows with department keys + Total row.
    //     $total = ['departmentid' => '', 'department' => 'Total'];

    //     foreach (self::DEPARTMENT_COLUMNS as $c) {
    //         $total[$c] = 0;
    //     }

    //     $out = [];

    //     foreach ($rows as $r) {
    //         $row = [
    //             'departmentid' => (string) ($r['id'] ?? ''),
    //             'department'   => (string) ($r['District'] ?? ''),
    //         ];

    //         foreach (self::DEPARTMENT_COLUMNS as $c) {
    //             $row[$c]    = (int) ($r[$c] ?? 0);
    //             $total[$c] += $row[$c];
    //         }

    //         $out[] = $row;
    //     }

    //     usort($out, static fn(array $a, array $b): int => strcasecmp($a['department'], $b['department']));

    //     $out[] = $total;

    //     return $out;
    // }



    private const BANK_COLUMNS = [
        'Applicationsforwardedtobank',
        'Applicationsloansanction',
        'Applicationsloandisbursed',
        'ApplicationsRejectedbybank',
        'disbursal_pending',
        'adc_pending',
        'ApplicationsPending',          // "No action taken by bank"
    ];

    private const BRANCH_COLUMNS = [
        'Applications_forwarded_to_bank',
        'Applications_loan_sanctioned',
        'Applications_loan_disbursed',
        'Applications_Rejected_by_bank',
        'Applications_forwarded_to_bank_no_action',
        'Applications_loan_disbursed_no_action',   // "Pending for disbursal"
        'adc_pending',
    ];

    /** @return list<array{id:string,dist_name:string}> */
    public function getDistrictOptions(): array
    {
        return $this->db->query('SELECT DISTINCT id, dist_name FROM district ORDER BY dist_name')->getResultArray();
    }

    /** Version + district + mela phase conditions shared by the bank and branch reports. */
    private function bankReportConditions(string $version, string $districtId, int $melaPhase, int $isSsa): string
    {
        $and = build_version_condition($version, 'ms.app_version');   // intval()'d values

        if ($districtId !== '') {
            $and .= ' AND ms.district_id = ' . $this->db->escape($districtId);
        }

        if ($melaPhase > 0) {
            $and .= " AND ms.mela_phase = {$melaPhase} AND ms.is_ssa = {$isSsa}";
        }

        return $and;
    }

    /**
     * Metric definitions shared by both reports: [column => [expr, where]].
     * Note: loan sanction / disbursed use COUNT(member_id) (not DISTINCT) exactly like the old SQL.
     *
     * @return array<string,array{0:string,1:string}>
     */
    private function bankMetrics(array $cond, string $ver, array $names): array
    {
        $act = self::ACTIVE;
        $d   = 'COUNT(DISTINCT ms.member_id)';

        return [
            $names['fwd'] => [
                $d,
                "ms.forwarded_to_bank IS NOT NULL AND {$act} {$cond['excluded_case_from_fwd_bank']} {$ver}"
            ],

            $names['sanction'] => [
                'COUNT(ms.member_id)',
                "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']} {$ver}"
            ],

            $names['disbursed'] => [
                'COUNT(ms.member_id)',
                "{$act} AND ms.sention_status = '1' AND ms.forwarded_to_bank IS NOT NULL
             AND ms.radiobuttonStatus {$cond['loan_disbursed_in']} {$ver}"
            ],

            $names['rejected'] => [
                $d,
                "{$act} AND ms.forwarded_to_bank IS NOT NULL {$cond['rejected_after_fwd_to_bank_and']} {$ver}"
            ],

            $names['pending'] => [
                $d,
                "{$act} AND ms.sention_status = '1' AND ms.forwarded_to_bank IS NOT NULL
             AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} {$ver}"
            ],

            'adc_pending' => [
                $d,
                "{$act} AND ms.is_reject_requesting = '1' AND ms.reject_status = '0'
             AND ms.forwarded_to_bank IS NOT NULL {$ver}"
            ],

            $names['no_action'] => [
                $d,
                "{$act} AND ms.radiobuttonStatus IS NULL AND ms.sention_status = '1'
             AND ms.forwarded_to_bank IS NOT NULL {$ver}"
            ],
        ];
    }




    public function getSchemeIdsByType(int $type): array
    {
        $rows = $this->db->query('SELECT id FROM scheme_list WHERE `type` = ?', [$type])->getResultArray();

        return array_map(static fn(array $r): string => (string) $r['id'], $rows);
    }

    /**
     * @param list<string> $schemeIds
     * @return list<array<string,mixed>> one row per scheme, ordered by applications received
     */
    public function getSchemeDepartmentWiseReport(array $schemeIds, string $version): array
    {
        if ($schemeIds === []) {
            return [];
        }

        $cond      = get_ms_conditions($version);
        $verInner  = build_version_condition($version);                    // single-table subqueries
        $verOuter  = build_version_condition($version, 'ms.app_version');  // main query (has joins)
        $sent      = "ms.sent_approve = '1' AND ms.sention_status = '1'";

        $count = static fn(string $when): string => "COALESCE(SUM(CASE WHEN {$when} THEN 1 ELSE 0 END), 0)";
        $caseWhen = static fn(string $whenFragment): string => "COALESCE(SUM(CASE {$whenFragment} THEN 1 ELSE 0 END), 0)";

        $metrics = [
            'applicationreceived'          => $count('f1.min_id IS NOT NULL'),
            'UnattendedAppli'              => $count("f2.min_id IS NOT NULL AND ms.sent_approve = '0' AND ms.reject_status = '0'"),
            'applicationinprogress'        => $count("ms.sent_approve = '1' AND ms.sention_status = '0'"),
            'ApplicationsSanction'         => $count("ms.sent_approve = '1' AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']})"),
            'ApplicationsPendingDept'      => $count("{$sent} AND ms.radiobuttonStatus IS NULL AND ms.forwarded_to_bank IS NULL"),
            'ApplicationsPendingDisburse'  => $count("{$sent} AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']}"),
            'bankpending'                  => $count('ms.forwarded_to_bank IS NOT NULL AND ms.radiobuttonStatus IS NULL'),
            'applicationinrejected'        => $caseWhen($cond['rejected_when']),
            'applicationinNotInterested'   => $caseWhen($cond['rejected_after_approved_when']),
            'applicationinrejectedbybank'  => $caseWhen($cond['rejected_after_fwd_to_bank_when']),
            'fwdbank'                      => $count('ms.forwarded_to_bank IS NOT NULL'),
            'loanapplication'              => $count("{$sent} AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']}"),
            'LoanDisbursed_1st'            => $count("ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']}"),
            'employmentapplication'        => $count("{$sent} AND ms.radiobuttonStatus IN ('2','9')"),
            'trainingcompletedapplication' => $count("{$sent} AND (ms.radiobuttonStatus = '4' OR ms.training_honorarium_status IN ('2'))"),
            'trainingstartedapplication'   => $count("{$sent} AND ms.training_honorarium_status IN ('1')"),
            'honorariumGivenList'          => $count("{$sent} AND (ms.radiobuttonStatus = '6' OR ms.training_honorarium_status IN ('3'))"),
            'purchasing_done_1st'          => $count("{$sent} AND ms.radiobuttonStatus IN ('1','12','13','14','15','16') AND ms.newdepart_id = '4'"),
            'LoanDisbursed_2nd'            => $count("ms.radiobuttonStatus IN ('15','16')"),
            'subsidy_released_1st'         => $count("ms.radiobuttonStatus IN ('13','14','15','16')"),
            'purchasing_done_2nd'          => $count("ms.radiobuttonStatus IN ('14','15','16')"),
            'subsidy_released_2nd'         => $count("ms.radiobuttonStatus IN ('16')"),
            'assets_released'              => $count("ms.radiobuttonStatus IN ('17')"),
            'finial_benefit_given'         => $count("ms.is_final_benefit = '1'"),
            'job_joined'                   => $count("ms.radiobuttonStatus = '9'"),
        ];

        $select = [];

        foreach ($metrics as $alias => $expr) {
            $select[] = "{$expr} AS {$alias}";
        }

        $placeholders = implode(',', array_fill(0, count($schemeIds), '?'));

        $sql = "SELECT sl.scheme_name,
                   dl.name AS department_name,
                   ms.newschm_id,
                   ms.newdepart_id,
                   " . implode(",\n                   ", $select) . "
            FROM member_schemes ms

            LEFT JOIN (
                SELECT MIN(m.id) AS min_id
                FROM member_schemes m
                WHERE m.member_scheme_active = '1' AND m.noscheme = '0' {$verInner}
                GROUP BY m.member_id
            ) f1 ON f1.min_id = ms.id

            LEFT JOIN (
                SELECT MIN(m.id) AS min_id
                FROM member_schemes m
                WHERE NOT EXISTS (
                        SELECT 1 FROM member_schemes x
                        WHERE x.member_id = m.member_id
                          AND x.member_scheme_active = '1'
                          AND x.sent_approve = '1'
                      )
                  AND m.member_scheme_active = '1' AND m.noscheme = '0' {$verInner}
                GROUP BY m.member_id
            ) f2 ON f2.min_id = ms.id

            INNER JOIN scheme_list sl ON ms.newschm_id = sl.id
            INNER JOIN departments_list dl ON dl.id = ms.newdepart_id

            WHERE ms.newschm_id IN ({$placeholders})
              AND ms.member_scheme_active = '1'
              AND ms.noscheme = '0'
              {$verOuter}

            GROUP BY ms.newschm_id, ms.newdepart_id, sl.scheme_name, dl.name
            ORDER BY applicationreceived DESC";

        $rows = $this->db->query($sql, array_values($schemeIds))->getResultArray();

        foreach ($rows as &$row) {
            foreach (array_keys($metrics) as $alias) {
                $row[$alias] = (int) ($row[$alias] ?? 0);
            }
        }
        unset($row);

        return $rows;
    }



    // ----------------------------------------------------------------------
    // Shared helpers
    // ----------------------------------------------------------------------

    public function getDistrictName(string $districtId): ?string
    {
        $row = $this->db->query('SELECT dist_name FROM district WHERE id = ?', [$districtId])->getRowArray();

        return $row['dist_name'] ?? null;
    }

    /**
     * Rows -> named rows + Total row (used by the district department report).
     *
     * @param list<array<string,mixed>> $rows rows returned by runReport() (keys District, id, columns)
     * @param list<string>              $columns
     */
    private function namedRowsWithTotal(array $rows, array $columns, string $nameKey, string $idKey): array
    {
        $total = [$idKey => '', $nameKey => 'Total'];

        foreach ($columns as $c) {
            $total[$c] = 0;
        }

        $out = [];

        foreach ($rows as $r) {
            $row = [$idKey => (string) ($r['id'] ?? ''), $nameKey => (string) ($r['District'] ?? '')];

            foreach ($columns as $c) {
                $row[$c]    = (int) ($r[$c] ?? 0);
                $total[$c] += $row[$c];
            }

            $out[] = $row;
        }

        usort($out, static fn(array $a, array $b): int => strcasecmp($a[$nameKey], $b[$nameKey]));
        $out[] = $total;

        return $out;
    }

    /** "First scheme of every member" list, evaluated once (replaces ms.id IN (SELECT MIN(id) ...)). */
    private const FIRST_SCHEME_JOIN = "INNER JOIN (
        SELECT MIN(id) AS min_id FROM member_schemes
        WHERE member_scheme_active = '1' AND noscheme = '0'
        GROUP BY member_id
    ) f ON f.min_id = ms.id";

// ----------------------------------------------------------------------
// Member report conditions (single source of truth)
// ----------------------------------------------------------------------

    /**
     * WHERE conditions (alias ms) of every count in the member wise report.
     *
     * @return array{verFdn:string, wheres:array<string,string>}
     */
    private function memberReportWheres(string $version, int $melaPhase, int $isSsa): array
    {
        $cond = get_ms_conditions($version, $melaPhase);
        $act  = self::ACTIVE;

        $ver    = build_version_condition($version, 'ms.app_version');
        $verFdn = build_version_condition($version, 'fn.app_version');

        if ($melaPhase > 0) {
            $ver .= " AND ms.mela_phase = {$melaPhase} AND ms.is_ssa = {$isSsa}";

            if ($isSsa !== 0) {
                $verFdn = " AND is_ssa_pushed = {$isSsa}";
            } else {
                $verFdn .= " {$cond['fdn_phase_and']} AND is_ssa_pushed = {$isSsa}";
            }
        } else {
            $verFdn = ' AND ((fn.app_version = 2 AND fn.PHASE IN (14, 16) AND fn.is_ssa_pushed = 0)'
                . ' OR fn.is_ssa_pushed = 1)';
        }

        $wheres = [
            'FamilySurveyed'  => "{$act} {$ver}",
            'MembersSurveyed' => "{$act} {$cond['no_schm_and']} {$ver}",

            'ApplicationsReceived' =>
            "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
                       WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
                       GROUP BY m.member_id)
             AND {$act} AND ms.noscheme = '0' {$ver}",

            'Applicationsunattended' =>
            "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
                       WHERE NOT EXISTS (SELECT 1 FROM member_schemes x
                                         WHERE x.member_id = m.member_id
                                           AND x.member_scheme_active = '1'
                                           AND x.sent_approve = '1')
                         AND m.member_scheme_active = '1' AND m.noscheme = '0'
                       GROUP BY m.member_id)
             AND {$act} AND ms.sent_approve = '0' AND ms.noscheme = '0'
             AND ms.reject_status = '0' {$ver}",

            'ApplicationsInprogress' =>
            "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$ver}",

            'ApplicationsSanction' =>
            "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$ver}",

            'noscheme' =>
            "NOT EXISTS (SELECT 1 FROM member_schemes dms
                         WHERE dms.member_id = ms.member_id
                           AND dms.noscheme = '0'
                           AND dms.member_scheme_active = '1')
             AND {$act} AND ms.noscheme = '1' {$ver}",

            'LoanApplication' =>
            "ms.radiobuttonStatus {$cond['loan_sanction_bank_in']} AND {$act} AND ms.noscheme = '0' {$ver}",
            'LoanDisbursed' =>
            "ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']} AND {$act} AND ms.noscheme = '0' {$ver}",

            // Loan sanctioned / disbursed at department level (mostly dept id 9 and 21)
            'LoanApplicationByDept' =>
            "ms.radiobuttonStatus {$cond['loan_sanction_dept_in']} AND {$act} AND ms.noscheme = '0' {$ver}",
            'LoanDisbursedByDept' =>
            "ms.radiobuttonStatus {$cond['loan_disbursed_in_dept']} AND ms.forwarded_to_bank IS NULL
             AND {$act} AND ms.noscheme = '0' {$ver}",

            'Rejected_by_dept' =>
            "{$act} AND ms.noscheme = '0' {$cond['rejected']} {$ver}",
            'not_interested_by_dept' =>
            "{$act} {$cond['rejected_after_approved_and']} {$ver}",

            'apporved_no_action' =>
            "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
             AND ms.forwarded_to_bank IS NULL {$ver}",

            'wage_emp' =>
            "{$act} AND ms.sention_status = '1' {$cond['wage_in']} {$ver}",
            'training_given' =>
            "{$act} AND ms.sention_status = '1' {$cond['training_given']} {$ver}",
            'honorarium_given' =>
            "{$act} AND ms.sention_status = '1' {$cond['honorarium_given']} {$ver}",

            'forwarded_to_bank' =>
            "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
             {$cond['excluded_case_from_fwd_bank']} {$ver}",
            'forwarded_to_bank_no_action' =>
            "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
             AND ms.forwarded_to_bank IS NOT NULL {$ver}",

            'pending_disbursal' =>
            "{$act} AND ms.sention_status = '1'
             AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} {$ver}",

            'recjeted_by_bank' =>
            "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
             {$cond['rejected_after_fwd_to_bank_and']} {$cond['and_not']} {$ver}",
        ];

        return ['verFdn' => $verFdn, 'wheres' => $wheres];
    }

    /**
     * REPLACES getMemberWise() of SuperAdminModel_additions.php. Same result, no duplicated conditions.
     *
     * @return list<array<string,mixed>> district rows (sorted) followed by one "Total" row
     */
    public function getMemberWise(string $version, int $melaPhase = 0, int $isSsa = 0): array
    {
        ['verFdn' => $verFdn, 'wheres' => $wheres] = $this->memberReportWheres($version, $melaPhase, $isSsa);

        $branches = [
            'DistrictCount' => [
                'district' => 'd.dist_name',
                'id'       => 'MAX(d.id)',
                'expr'     => 'COUNT(*)',
                'from'     => 'district d',
                'group'    => 'd.dist_name',
            ],
            'FamilyCount' => [
                'district' => 'fn.districtName',
                'expr'     => 'COUNT(DISTINCT fn.familyID)',
                'from'     => 'family_details_new fn',
                'where'    => "fn.hofName = 'H' {$verFdn}",
                'group'    => 'fn.districtName',
            ],
            'ZoneName' => [
                'district' => 'dname',
                'expr'     => 'COUNT(DISTINCT Zone)',
                'from'     => 'new_masters',
                'group'    => 'dname',
            ],
        ];

        foreach ($wheres as $metric => $where) {
            $branches[$metric] = [
                'district' => 'd.dist_name',
                'expr'     => $metric === 'FamilySurveyed' ? 'COUNT(DISTINCT ms.family_id)' : 'COUNT(DISTINCT ms.member_id)',
                'from'     => self::MS_FROM,
                'where'    => $where,
                'group'    => 'd.dist_name',
            ];
        }

        $rows = $this->runReport(self::MEMBER_COLUMNS, $branches, "WHERE District <> 'TEST DISTRICT'");

        return $this->finalise(
            $rows,
            self::MEMBER_COLUMNS,
            static function (array $r): array {
                $r['percentage'] = ($r['FamilyCount'] ?? 0) > 0
                    ? round(($r['FamilySurveyed'] / $r['FamilyCount']) * 100, 2)
                    : null;

                return $r;
            }
        );
    }

// ----------------------------------------------------------------------
// DISTRICT DASHBOARD (family wise = 1, member wise = 2)
// ----------------------------------------------------------------------

    /**
     * Numbers for the district dashboard.
     *
     * Family wise (1) ignores the version, exactly like the old family page.
     * Member wise (2) filters by version. (The old code passed the SQL fragment "AND app_version = 1"
     * as a value to $this->db->where(), so the surveyed / rejected / approved cards always showed 0.)
     *
     * @return array<string,int>
     */
    public function getDistrictDashboard(string $districtId, int $fType, string $version): array
    {
        $act = "member_scheme_active = '1'";
        $d   = [$districtId];

        $stats = [
            'zonal_committee_count' => $this->countQuery(
                'SELECT COUNT(*) AS total FROM alloted_zones WHERE district_id = ?',
                $d
            ),
        ];

        if ($fType === 1) {
            $families = $this->countQuery(
                "SELECT COUNT(DISTINCT family_id) AS total FROM member_schemes
             WHERE {$act} AND noscheme = '0' AND district_id = ?",
                $d
            );

            $stats += [
                'department_count' => $families,   // the old page shows the same number on both cards
                'scheme_count'     => $families,
                'eligible_families' => $this->countQuery(
                    "SELECT COUNT(DISTINCT familyID) AS total FROM family_details_new
                 WHERE hofName = 'H' AND seccdCode = ?",
                    $d
                ),
                'eligible_members' => $this->countQuery(
                    "SELECT COALESCE(SUM(memberCount), 0) AS total FROM family_details_new
                 WHERE hofName = 'H' AND seccdCode = ?",
                    $d
                ),
                'citizens_profiled' => $this->countQuery(
                    "SELECT COUNT(DISTINCT family_id) AS total FROM member_schemes
                 WHERE {$act} AND district_id = ?",
                    $d
                ),
                'application_received' => $families,
                'application_inprogress' => $this->countQuery(
                    "SELECT COUNT(DISTINCT ms.family_id) AS total FROM member_schemes ms
                 WHERE NOT EXISTS (SELECT 1 FROM member_schemes x
                                   WHERE x.family_id = ms.family_id
                                     AND x.member_scheme_active = '1'
                                     AND x.sent_approve = '1' AND x.sention_status = '1')
                   AND ms.member_scheme_active = '1' AND ms.sent_approve = '1'
                   AND ms.sention_status = '0' AND ms.district_id = ?",
                    $d
                ),
                'application_rejected' => $this->countQuery(
                    "SELECT COUNT(DISTINCT ms.family_id) AS total FROM member_schemes ms
                 WHERE NOT EXISTS (SELECT 1 FROM member_schemes x
                                   WHERE x.family_id = ms.family_id
                                     AND x.member_scheme_active = '1'
                                     AND x.reject_status = '0' AND x.noscheme = '0')
                   AND ms.member_scheme_active = '1' AND ms.reject_status = '1'
                   AND ms.noscheme = '0' AND ms.district_id = ?",
                    $d
                ),
                'application_sanction' => $this->countQuery(
                    "SELECT COUNT(DISTINCT ms.family_id) AS total FROM member_schemes ms
                 WHERE EXISTS (SELECT 1 FROM member_schemes x
                               WHERE x.family_id = ms.family_id
                                 AND x.member_scheme_active = '1'
                                 AND x.sent_approve = '1' AND x.sention_status = '1')
                   AND ms.district_id = ?",
                    $d
                ),
            ];

            return $stats;
        }

        // ---- member wise -------------------------------------------------
        $ver   = build_version_condition($version, 'ms.app_version');
        $verFd = build_version_condition($version, 'fd.app_version');
        $first = self::FIRST_SCHEME_JOIN;

        $received = $this->countQuery(
            "SELECT COUNT(DISTINCT ms.member_id) AS total FROM member_schemes ms {$first}
         WHERE ms.member_scheme_active = '1' AND ms.noscheme = '0' AND ms.district_id = ? {$ver}",
            $d
        );

        return $stats + [
            'department_count'  => $received,   // the old page runs the same query for both cards
            'scheme_count'      => $received,
            'eligible_families' => $this->countQuery(
                "SELECT COUNT(DISTINCT fd.familyID) AS total FROM family_details_new fd
             WHERE fd.hofName = 'H' AND fd.seccdCode = ? {$verFd}",
                $d
            ),
            'eligible_members' => $this->countQuery(
                "SELECT COALESCE(SUM(fd.memberCount), 0) AS total FROM family_details_new fd
             WHERE fd.hofName = 'H' AND fd.seccdCode = ? {$verFd}",
                $d
            ),
            'citizens_profiled' => $this->countQuery(
                "SELECT COUNT(DISTINCT ms.family_id) AS total FROM member_schemes ms
             WHERE ms.member_scheme_active = '1' AND ms.district_id = ? {$ver}",
                $d
            ),
            'application_received'   => $received,
            'application_inprogress' => $this->countQuery(
                "SELECT COUNT(DISTINCT ms.member_id) AS total FROM member_schemes ms
             WHERE ms.member_scheme_active = '1' AND ms.sent_approve = '1' AND ms.sention_status = '0'
               AND ms.noscheme = '0' AND ms.district_id = ? {$ver}",
                $d
            ),
            'application_rejected' => $this->countQuery(
                "SELECT COUNT(DISTINCT ms.member_id) AS total FROM member_schemes ms
             WHERE ms.member_scheme_active = '1' AND ms.sent_approve = '0' AND ms.reject_status = '1'
               AND ms.district_id = ? {$ver}",
                $d
            ),
            'application_sanction' => $this->countQuery(
                "SELECT COUNT(DISTINCT ms.member_id) AS total FROM member_schemes ms
             WHERE ms.member_scheme_active = '1' AND ms.sention_status = '1'
               AND ms.district_id = ? {$ver}",
                $d
            ),
        ];
    }

// ----------------------------------------------------------------------
// Simple lists opened from the dashboard (member wise)
// ----------------------------------------------------------------------

    /** @return list<array{departid:int|string,departname:string,department_count:int|string}> */
    public function getDistrictDepartmentCounts(string $districtId, string $version): array
    {
        $ver   = build_version_condition($version, 'ms.app_version');
        $first = self::FIRST_SCHEME_JOIN;

        $sql = "SELECT departid, departname, SUM(department_count) AS department_count
            FROM (
                SELECT id AS departid, name AS departname, 0 AS department_count
                FROM departments_list WHERE status = '1'

                UNION ALL

                SELECT dl.id, dl.name, COUNT(DISTINCT ms.member_id)
                FROM member_schemes ms
                INNER JOIN departments_list dl ON ms.newdepart_id = dl.id AND dl.status = '1'
                {$first}
                WHERE ms.member_scheme_active = '1' AND ms.noscheme = '0' AND ms.district_id = ? {$ver}
                GROUP BY dl.id, dl.name
            ) tb
            GROUP BY departid, departname
            ORDER BY department_count DESC, departname";

        return $this->db->query($sql, [$districtId])->getResultArray();
    }

    /** @return list<array{schemename:string,total:int|string}> */
    public function getDistrictSchemeCounts(string $districtId, string $version): array
    {
        $ver   = build_version_condition($version, 'ms.app_version');
        $first = self::FIRST_SCHEME_JOIN;

        $sql = "SELECT schemename, SUM(total) AS total
            FROM (
                SELECT scheme_name AS schemename, 0 AS total FROM scheme_list WHERE status = '1'

                UNION ALL

                SELECT sl.scheme_name, COUNT(DISTINCT ms.member_id)
                FROM member_schemes ms
                INNER JOIN scheme_list sl ON ms.newschm_id = sl.id
                {$first}
                WHERE ms.member_scheme_active = '1' AND ms.noscheme = '0' AND ms.district_id = ? {$ver}
                GROUP BY sl.scheme_name
            ) tb
            GROUP BY schemename
            ORDER BY total DESC, schemename";

        return $this->db->query($sql, [$districtId])->getResultArray();
    }

    /** @return list<array{scheme_name:string,department_name:string,totalcount:int|string}> */
    public function getDistrictRejectedBySchemeDepartment(string $districtId, string $version): array
    {
        $ver = build_version_condition($version, 'ms.app_version');

        $sql = "SELECT sl.scheme_name, dl.name AS department_name, COALESCE(c.total, 0) AS totalcount
            FROM scheme_list sl
            INNER JOIN departments_list dl ON sl.department_id = dl.id
            LEFT JOIN (
                SELECT ms.newschm_id, COUNT(DISTINCT ms.member_id) AS total
                FROM member_schemes ms
                INNER JOIN scheme_list s ON ms.newschm_id = s.id AND s.status = '1'
                INNER JOIN departments_list d ON ms.newdepart_id = d.id AND d.status = '1'
                WHERE ms.member_scheme_active = '1' AND ms.sent_approve = '0' AND ms.reject_status = '1'
                  AND ms.district_id = ? {$ver}
                GROUP BY ms.newschm_id
            ) c ON c.newschm_id = sl.id
            ORDER BY totalcount DESC, sl.scheme_name";

        return $this->db->query($sql, [$districtId])->getResultArray();
    }

    // ----------------------------------------------------------------------
    // Detailed department table of one district (family wise dashboard)
    // ----------------------------------------------------------------------

    private const DISTRICT_DEPARTMENT_COLUMNS = [
        'applicationreceived',
        'UnattendedAppli',
        'applicationinprogress',
        'ApplicationsSanction',
        'applicationinrejected',
        'ApplicationsSanction_no_action',
        'trainingapplication',
        'employmentapplication',
        'honorariumGivenList',
        'Applicationsforwardedtobank',
        'Applicationsforwardedtobank_no_action',
        'loansanctionapplication',
        'loandisbursedapplication',
        'loansanctionapplication_no_action',
        'rejectedbybank',
    ];

    /**
     * @return list<array<string,mixed>> department rows + Total row. Keys: departmentid, department + columns
     */
    public function getDistrictDepartmentReport(string $districtId): array
    {
        $cond = get_ms_conditions('1');
        $act  = self::ACTIVE;
        $dist = 'ms.district_id = ' . $this->db->escape($districtId);
        $sent = "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'";

        $from = "member_schemes ms INNER JOIN departments_list dl ON ms.newdepart_id = dl.id AND dl.status = '1'";

        $dept = static fn(string $expr, string $where, ?string $customFrom = null): array => [
            'district' => 'dl.name',          // runReport() aliases this as "District"; renamed by namedRowsWithTotal()
            'id'       => 'MAX(dl.id)',
            'expr'     => $expr,
            'from'     => $customFrom ?? $from,
            'where'    => $where,
            'group'    => 'dl.name',
        ];

        $m = 'COUNT(DISTINCT ms.member_id)';

        $branches = [
            // every active department, so departments without applications still appear
            '_all' => [
                'district' => 'dl.name',
                'id'       => 'dl.id',
                'expr'     => '0',
                'from'     => 'departments_list dl',
                'where'    => "dl.status = '1'",
                'group'    => 'dl.id, dl.name',
            ],

            'applicationreceived' => $dept(
                $m,
                "ms.id IN (SELECT MIN(x.id) FROM member_schemes x
                       WHERE x.member_scheme_active = '1' AND x.noscheme = '0' GROUP BY x.member_id)
             AND {$act} AND ms.noscheme = '0' AND {$dist}"
            ),

            'UnattendedAppli' => $dept(
                $m,
                "ms.id IN (SELECT MIN(x.id) FROM member_schemes x
                       WHERE NOT EXISTS (SELECT 1 FROM member_schemes y
                                         WHERE y.member_id = x.member_id
                                           AND y.member_scheme_active = '1' AND y.sent_approve = '1')
                         AND x.member_scheme_active = '1' AND x.noscheme = '0'
                       GROUP BY x.member_id)
             AND {$act} AND ms.sent_approve = '0' AND ms.noscheme = '0' AND ms.reject_status = '0'
             AND {$dist}",
                $from . ' INNER JOIN district d ON ms.district_id = d.id'
            ),

            'applicationinprogress' => $dept(
                $m,
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' AND {$dist}"
            ),

            'ApplicationsSanction' => $dept($m, "{$act} AND ms.sention_status = '1' AND {$dist}"),

            // Rejected = (rejected by department) + (rejected by bank after approval), added together like the old UNION + SUM
            'applicationinrejected' => $dept(
                "COUNT(DISTINCT CASE WHEN ms.reject_status = '1' AND ms.radiobuttonStatus IS NULL THEN ms.member_id END)
             + COUNT(DISTINCT CASE WHEN ms.sention_status = '1' AND ms.radiobuttonStatus = '5' THEN ms.member_id END)",
                "{$act} AND {$dist}
             AND ((ms.reject_status = '1' AND ms.radiobuttonStatus IS NULL)
                  OR (ms.sention_status = '1' AND ms.radiobuttonStatus = '5'))"
            ),

            'ApplicationsSanction_no_action' => $dept(
                $m,
                "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
             AND ms.forwarded_to_bank IS NULL AND {$dist}"
            ),

            'trainingapplication'   => $dept($m, "{$sent} AND ms.radiobuttonStatus = '4' AND {$dist}"),
            'employmentapplication' => $dept($m, "{$sent} AND ms.radiobuttonStatus IN ('2','9') AND {$dist}"),
            'honorariumGivenList'   => $dept($m, "{$sent} AND ms.radiobuttonStatus = '6' AND {$dist}"),

            'Applicationsforwardedtobank' => $dept($m, "{$act} AND ms.forwarded_to_bank IS NOT NULL AND {$dist}"),

            'Applicationsforwardedtobank_no_action' => $dept(
                $m,
                "{$act} AND ms.forwarded_to_bank IS NOT NULL AND ms.sention_status = '1'
             AND ms.radiobuttonStatus IS NULL AND {$dist}"
            ),

            'loansanctionapplication' => $dept(
                $m,
                "{$sent} AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']} AND {$dist}"
            ),
            'loandisbursedapplication' => $dept(
                $m,
                "{$sent} AND ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']} AND {$dist}"
            ),
            'loansanctionapplication_no_action' => $dept(
                $m,
                "{$sent} AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} AND {$dist}"
            ),

            'rejectedbybank' => $dept(
                $m,
                "{$act} AND ms.reject_status = '1' AND ms.radiobuttonStatus = '5'
             AND ms.forwarded_to_bank IS NOT NULL AND {$dist}"
            ),
        ];

        $rows = $this->runReport(self::DISTRICT_DEPARTMENT_COLUMNS, $branches, '');

        return $this->namedRowsWithTotal($rows, self::DISTRICT_DEPARTMENT_COLUMNS, 'department', 'departmentid');
    }

    // ----------------------------------------------------------------------
    // Application list behind every number (view-count-list)
    // ----------------------------------------------------------------------




    private function departmentReportWheres(string $version, int $melaPhase, int $isSsa): array
    {
        $cond = get_ms_conditions($version);
        $act  = self::ACTIVE;
        $ver  = build_version_condition($version, 'ms.app_version');

        if ($melaPhase > 0) {
            $ver .= " AND ms.mela_phase = {$melaPhase} AND ms.is_ssa = {$isSsa}";
        }

        $sent = "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1'";

        return [
            'fwdbank' =>
            "{$act} AND ms.noscheme = '0' AND ms.forwarded_to_bank IS NOT NULL
             {$cond['excluded_case_from_fwd_bank']} {$ver}",

            'applicationreceived' =>
            "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
                       WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
                       GROUP BY m.member_id)
             AND {$act} AND ms.noscheme = '0' {$ver}",

            'applicationinprogress' =>
            "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$ver}",

            'applicationinrejected' => "{$act} {$cond['rejected']} {$ver}",

            'applicationinnotinterested' => "{$act} {$cond['rejected_after_approved_and']} {$ver}",

            'ApplicationsSanction' =>
            "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$ver}",

            'loanapplication' =>
            "{$sent} AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']} {$ver}",

            'honorariumGivenList' => "{$sent} {$cond['honorarium_given']} {$ver}",
            'trainingapplication' => "{$sent} {$cond['training_given']} {$ver}",
            'employmentapplication' => "{$sent} {$cond['wage_in']} {$ver}",

            'UnattendedAppli' =>
            "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
                       WHERE NOT EXISTS (SELECT 1 FROM member_schemes x
                                         WHERE x.member_id = m.member_id
                                           AND x.member_scheme_active = '1' AND x.sent_approve = '1')
                         AND m.member_scheme_active = '1' AND m.noscheme = '0'
                       GROUP BY m.member_id)
             AND {$act} AND ms.sent_approve = '0' AND ms.reject_status = '0'
             AND ms.noscheme = '0' {$ver}",

            'LoanDisbursed' =>
            "{$act} AND ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']} {$ver}",

            // Loan sanctioned / disbursed at department level (mostly dept id 9 and 21)
            'LoanApplicationByDept' =>
            "ms.radiobuttonStatus {$cond['loan_sanction_dept_in']} AND {$act} AND ms.noscheme = '0' {$ver}",
            'LoanDisbursedByDept' =>
            "ms.radiobuttonStatus {$cond['loan_disbursed_in_dept']} AND {$act} AND ms.noscheme = '0' {$ver}",

            'applicationinrejectedbybank' =>
            "{$act} AND ms.forwarded_to_bank IS NOT NULL
             {$cond['rejected_after_fwd_to_bank_and']} {$cond['and_not']} {$ver}",

            'ApplicationsSanction_no_action' =>
            "{$act} AND ms.sention_status = '1' AND ms.radiobuttonStatus IS NULL
             AND ms.forwarded_to_bank IS NULL {$ver}",

            'fwdbank_no_action' =>
            "{$act} AND ms.sention_status = '1' AND ms.forwarded_to_bank IS NOT NULL
             AND ms.radiobuttonStatus IS NULL {$ver}",

            'pending_disbursal' =>
            "{$act} AND ms.sention_status = '1'
             AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']} {$ver}",
        ];
    }

    /**
     * REPLACES getDepartmentWise() of SuperAdminModel_department_additions.php (same report).
     *
     * @return list<array<string,mixed>> department rows (sorted) + one "Total" row.
     *                                   Keys: departmentid, department + DEPARTMENT_COLUMNS
     */
    public function getDepartmentWise(string $version, int $melaPhase = 0, int $isSsa = 0): array
    {
        $wheres   = $this->departmentReportWheres($version, $melaPhase, $isSsa);
        $fromDept = 'member_schemes ms INNER JOIN departments_list dl ON ms.newdepart_id = dl.id';

        $branches = [
            // every active department, so departments with no applications still appear
            '_all' => [
                'district' => 'dl.name',          // runReport() aliases this as "District"; renamed below
                'id'       => 'dl.id',
                'expr'     => '0',
                'from'     => 'departments_list dl',
                'where'    => "dl.status = '1'",
                'group'    => 'dl.id, dl.name',
            ],
        ];

        foreach (self::DEPARTMENT_COLUMNS as $column) {
            $branches[$column] = [
                'district' => 'dl.name',
                'id'       => 'MAX(dl.id)',
                'expr'     => 'COUNT(DISTINCT ms.member_id)',
                // the old query also joined `district` for this one column
                'from'     => $column === 'UnattendedAppli'
                    ? $fromDept . ' INNER JOIN district d ON ms.district_id = d.id'
                    : $fromDept,
                'where'    => $wheres[$column],
                'group'    => 'dl.name',
            ];
        }

        $rows = $this->runReport(self::DEPARTMENT_COLUMNS, $branches, '');

        return $this->namedRowsWithTotal($rows, self::DEPARTMENT_COLUMNS, 'department', 'departmentid');
    }

    // ----------------------------------------------------------------------
    // Department dashboard
    // ----------------------------------------------------------------------

    public function getDepartmentName(string $departmentId): ?string
    {
        $row = $this->db->query('SELECT name FROM departments_list WHERE id = ?', [$departmentId])->getRowArray();

        return $row['name'] ?? null;
    }

    /**
     * Numbers on the department dashboard, calculated with the department report rules.
     * (The old controller left $application_private_employeement undefined for every department except 13.)
     *
     * @return array<string,int>
     */
    public function getDepartmentDashboard(string $departmentId, string $version): array
    {
        $wheres = $this->departmentReportWheres($version, 0, 0);
        $ver    = build_version_condition($version, 'ms.app_version');

        $count = function (string $column) use ($wheres, $departmentId): int {
            $from = 'member_schemes ms'
                . ($column === 'UnattendedAppli' ? ' INNER JOIN district d ON ms.district_id = d.id' : '');

            return $this->countQuery(
                "SELECT COUNT(DISTINCT ms.member_id) AS total FROM {$from}
             WHERE ms.newdepart_id = ? AND ({$wheres[$column]})",
                [$departmentId]
            );
        };

        $received = $count('applicationreceived');

        return [
            'scheme_count'                 => $received,   // the old scheme_count_in_department() is the same first-scheme count
            'application_received'         => $received,
            'application_received_unattened' => $count('UnattendedAppli'),
            'application_inprogress'       => $count('applicationinprogress'),
            'application_rejected'         => $count('applicationinrejected'),
            'application_not_interested'         => $count('applicationinnotinterested'),
            'application_rejected_by_bank' => $count('applicationinrejectedbybank'),
            'application_sanction'         => $count('ApplicationsSanction'),
            'application_private_employeement' => $departmentId === '13'
                ? $this->countQuery(
                    "SELECT COUNT(DISTINCT ms.member_id) AS total FROM member_schemes ms
                 WHERE ms.newdepart_id = ? AND ms.member_scheme_active = '1'
                   AND ms.sention_status = '1' AND ms.sent_approve = '1' AND ms.newschm_id = '69' {$ver}",
                    [$departmentId]
                )
                : 0,
        ];
    }

    /**
     * One row per scheme of a department (old scheme_department_wise()).
     * Same counting rules as the old query, including its own definitions for rejected / approved / subsidy.
     * New: "not interested" is calculated (the old query never selected it, so that column was always empty).
     *
     * @return list<array<string,mixed>>
     */
    public function getSchemeReportByDepartment(string $departmentId, string $version): array
    {
        $cond     = get_ms_conditions($version);
        $verInner = build_version_condition($version);
        $verOuter = build_version_condition($version, 'ms.app_version');
        $sent     = "ms.sent_approve = '1' AND ms.sention_status = '1'";

        $count    = static fn(string $when): string => "COALESCE(SUM(CASE WHEN {$when} THEN 1 ELSE 0 END), 0)";
        $caseWhen = static fn(string $fragment): string => "COALESCE(SUM(CASE {$fragment} THEN 1 ELSE 0 END), 0)";

        $metrics = [
            'applicationreceived'          => $count('f1.min_id IS NOT NULL'),
            'UnattendedAppli'              => $count("f2.min_id IS NOT NULL AND ms.sent_approve = '0' AND ms.reject_status = '0'"),
            'applicationinprogress'        => $count("ms.sent_approve = '1' AND ms.sention_status = '0'"),
            'ApplicationsSanction'         => $count($sent),
            'ApplicationsPendingDept'      => $count("{$sent} AND ms.radiobuttonStatus IS NULL AND ms.forwarded_to_bank IS NULL"),
            'ApplicationsPendingDisburse'  => $count("{$sent} AND ms.radiobuttonStatus {$cond['pending_disbursal_bank_in']}"),
            'applicationinrejected'        => $count("ms.reject_status = '1'"),
            'applicationinNotInterested'   => $caseWhen($cond['rejected_after_approved_when']),
            'applicationinrejectedbybank'  => $count("ms.radiobuttonStatus = '5' AND ms.forwarded_to_bank IS NOT NULL AND ms.reject_status = '1'"),
            'fwdbank'                      => $count('ms.forwarded_to_bank IS NOT NULL'),
            'bankpending'                  => $count('ms.forwarded_to_bank IS NOT NULL AND ms.radiobuttonStatus IS NULL'),
            'loanapplication'              => $count("{$sent} AND ms.radiobuttonStatus {$cond['loan_sanction_bank_in']}"),
            'LoanDisbursed_1st'            => $count("ms.radiobuttonStatus {$cond['loan_disbursed_bank_in']}"),
            'employmentapplication'        => $count("{$sent} AND ms.radiobuttonStatus IN ('2','9')"),
            'trainingcompletedapplication' => $count("{$sent} AND (ms.radiobuttonStatus = '4' OR ms.training_honorarium_status IN ('2'))"),
            'trainingstartedapplication'   => $count("{$sent} AND ms.training_honorarium_status IN ('1')"),
            'honorariumGivenList'          => $count("{$sent} AND (ms.radiobuttonStatus = '6' OR ms.training_honorarium_status IN ('3'))"),
            'purchasing_done_1st'          => $count("{$sent} AND ms.radiobuttonStatus IN ('1','12','13','14','15','16')"),
            'LoanDisbursed_2nd'            => $count("ms.radiobuttonStatus IN ('15','16')"),
            'subsidy_released_1st'         => $count("ms.radiobuttonStatus IN ('13')"),
            'purchasing_done_2nd'          => $count("ms.radiobuttonStatus IN ('14')"),
            'subsidy_released_2nd'         => $count("ms.radiobuttonStatus IN ('16')"),
            'assets_released'              => $count("ms.radiobuttonStatus IN ('17')"),
            'finial_benefit_given'         => $count("ms.is_final_benefit = '1'"),
            'job_joined'                   => $count("ms.radiobuttonStatus = '9'"),
        ];

        $select = [];

        foreach ($metrics as $alias => $expr) {
            $select[] = "{$expr} AS {$alias}";
        }

        $sql = "SELECT sl.scheme_name, dl.name AS department_name, ms.newschm_id, ms.newdepart_id,
                   " . implode(",\n                   ", $select) . "
            FROM member_schemes ms
            LEFT JOIN (
                SELECT MIN(m.id) AS min_id
                FROM member_schemes m
                WHERE m.member_scheme_active = '1' AND m.noscheme = '0' {$verInner}
                GROUP BY m.member_id
            ) f1 ON f1.min_id = ms.id
            LEFT JOIN (
                SELECT MIN(m.id) AS min_id
                FROM member_schemes m
                WHERE NOT EXISTS (
                        SELECT 1 FROM member_schemes x
                        WHERE x.member_id = m.member_id
                          AND x.member_scheme_active = '1' AND x.sent_approve = '1'
                      )
                  AND m.member_scheme_active = '1' AND m.noscheme = '0' {$verInner}
                GROUP BY m.member_id
            ) f2 ON f2.min_id = ms.id
            INNER JOIN scheme_list sl ON ms.newschm_id = sl.id
            INNER JOIN departments_list dl ON dl.id = ms.newdepart_id
            WHERE ms.newdepart_id = ? AND ms.member_scheme_active = '1' AND ms.noscheme = '0' {$verOuter}
            GROUP BY ms.newschm_id, ms.newdepart_id, sl.scheme_name, dl.name
            ORDER BY applicationreceived DESC";

        $rows = $this->db->query($sql, [$departmentId])->getResultArray();

        foreach ($rows as &$row) {
            foreach (array_keys($metrics) as $alias) {
                $row[$alias] = (int) ($row[$alias] ?? 0);
            }
        }
        unset($row);

        return $rows;
    }

    /** @return list<array{id:int|string,schemename:string,total:int|string}> */
    public function getDepartmentSchemeCounts(string $departmentId, string $version): array
    {
        $ver   = build_version_condition($version, 'ms.app_version');
        $first = self::FIRST_SCHEME_JOIN;

        $sql = "SELECT id, schemename, SUM(total) AS total
            FROM (
                SELECT id, scheme_name AS schemename, 0 AS total
                FROM scheme_list WHERE department_id = ? AND status = '1'

                UNION ALL

                SELECT sl.id, sl.scheme_name, COUNT(DISTINCT ms.member_id)
                FROM member_schemes ms
                INNER JOIN scheme_list sl ON ms.newschm_id = sl.id
                {$first}
                WHERE ms.member_scheme_active = '1' AND ms.noscheme = '0'
                  AND ms.newdepart_id = ? AND sl.status = '1' {$ver}
                GROUP BY sl.id, sl.scheme_name
            ) tb
            GROUP BY id, schemename
            ORDER BY schemename DESC";

        return $this->db->query($sql, [$departmentId, $departmentId])->getResultArray();
    }

    /**
     * District wise counts inside one department (optionally one scheme).
     * Uses exactly the member wise report rules (memberReportWheres) + the department / scheme filter.
     *
     * @return list<array<string,mixed>> district rows (sorted) + one "Total" row
     */
    public function getDepartmentDistrictWise(string $departmentId, string $schemeId, string $version): array
    {
        $wheres = $this->memberReportWheres($version, 0, 0)['wheres'];

        $filter = ' AND ms.newdepart_id = ' . $this->db->escape($departmentId);

        if ($schemeId !== '') {
            $filter .= ' AND ms.newschm_id = ' . $this->db->escape($schemeId);
        }

        $columns  = array_keys($wheres);
        $branches = [
            // every district, also those without applications
            '_all' => [
                'district' => 'd.dist_name',
                'id'       => 'MAX(d.id)',
                'expr'     => '0',
                'from'     => 'district d',
                'group'    => 'd.dist_name',
            ],
        ];

        foreach ($wheres as $metric => $where) {
            $branches[$metric] = [
                'district' => 'd.dist_name',
                'expr'     => $metric === 'FamilySurveyed' ? 'COUNT(DISTINCT ms.family_id)' : 'COUNT(DISTINCT ms.member_id)',
                'from'     => self::MS_FROM,
                'where'    => "({$where}) {$filter}",
                'group'    => 'd.dist_name',
            ];
        }

        $rows = $this->runReport($columns, $branches, "WHERE District <> 'TEST DISTRICT'");

        return $this->finalise($rows, $columns, static fn(array $r): array => $r);
    }

























    private function adcReportWheres(string $version): array
    {
        $ver = build_version_condition($version, 'ms.app_version');

        // application whose LATEST request has this status and type
        $latest = static fn(string $status, string $typeCondition): string =>
        "ms.id IN (SELECT rr.ms_id FROM reject_requests rr
                   INNER JOIN (SELECT ms_id, MAX(id) AS id FROM reject_requests GROUP BY ms_id) l ON l.id = rr.id
                   WHERE rr.status = '{$status}' AND {$typeCondition})";

        $rejected      = "rr.request_type != '5'";
        $notInterested = "rr.request_type = '5'";

        $wheres = [];

        foreach (['pending' => '1', 'approved' => '2', 'disapproved' => '3'] as $name => $status) {
            $wheres["{$name}_rejected"]      = $latest($status, $rejected) . " {$ver}";
            $wheres["{$name}_notinterested"] = $latest($status, $notInterested) . " {$ver}";
        }

        // split of the "pending" district report: still with the department / already at the bank
        $wheres['pending_rejected_dept']      = $wheres['pending_rejected'] . ' AND ms.forwarded_to_bank IS NULL';
        $wheres['pending_rejected_bank']      = $wheres['pending_rejected'] . ' AND ms.forwarded_to_bank IS NOT NULL';
        $wheres['pending_notinterested_dept'] = $wheres['pending_notinterested'] . ' AND ms.forwarded_to_bank IS NULL';

        return $wheres;
    }

    /**
     * ADC request report.
     *
     * @param string $status pending | approved | disapproved
     * @param int    $type   1 = rejected cases, 2 = not interested cases
     * @param string $group  district | department
     * @return list<array{id:string,name:string,total:int,at_department:int,at_bank:int}> rows + Total row
     */
    public function getAdcRequestReport(string $status, int $type, string $group, string $version): array
    {
        $statusCode = ['pending' => '1', 'approved' => '2', 'disapproved' => '3'][$status] ?? '1';
        $ver        = build_version_condition($version, 'ms.app_version');
        $typeCond   = $type === 2 ? "rr.request_type = '5'" : "rr.request_type != '5'";

        if ($group === 'department') {
            $select = 'dl.id AS id, dl.name AS name, COUNT(*) AS total, 0 AS at_department, 0 AS at_bank';
            $join   = "INNER JOIN departments_list dl ON dl.id = ms.newdepart_id AND dl.status = '1'";
            $by     = 'dl.id, dl.name';
        } else {
            // "bank" counts only rejection requests, exactly like the old query (not interested requests never reach the bank)
            $select = "d.id AS id, d.dist_name AS name, COUNT(*) AS total,
                   SUM(CASE WHEN ms.forwarded_to_bank IS NULL THEN 1 ELSE 0 END) AS at_department,
                   SUM(CASE WHEN ms.forwarded_to_bank IS NOT NULL AND rr.request_type != '5' THEN 1 ELSE 0 END) AS at_bank";
            $join   = 'INNER JOIN district d ON d.id = ms.district_id';
            $by     = 'd.id, d.dist_name';
        }

        $sql = "SELECT {$select}
            FROM reject_requests rr
            INNER JOIN (
                SELECT ms_id, MAX(id) AS id
                FROM reject_requests
                GROUP BY ms_id
            ) latest ON latest.id = rr.id
            INNER JOIN member_schemes ms ON ms.id = rr.ms_id {$ver}
            {$join}
            WHERE rr.status = ? AND {$typeCond}
            GROUP BY {$by}
            ORDER BY name";

        $rows = $this->db->query($sql, [$statusCode])->getResultArray();

        $total = ['id' => '', 'name' => 'Total', 'total' => 0, 'at_department' => 0, 'at_bank' => 0];

        foreach ($rows as &$row) {
            $row['id'] = (string) $row['id'];

            foreach (['total', 'at_department', 'at_bank'] as $c) {
                $row[$c]    = (int) $row[$c];
                $total[$c] += $row[$c];
            }
        }
        unset($row);

        $rows[] = $total;

        return $rows;
    }





















    private function districtStatDefinitions(string $version): array
    {
        $cond = get_ms_conditions($version);
        $ver  = build_version_condition($version, 'ms.app_version');
        $act  = self::ACTIVE;

        $fam = 'COUNT(DISTINCT ms.family_id)';
        $mem = 'COUNT(DISTINCT ms.member_id)';

        // a family without any approved / sanctioned application elsewhere (used by "rejected" style counts)
        $familyNoApproved = "NOT EXISTS (SELECT 1 FROM member_schemes x
                                     WHERE x.family_id = ms.family_id AND x.member_scheme_active = '1'
                                       AND x.reject_status = '0' AND x.noscheme = '0'
                                       AND (x.sention_status = '1' OR x.sent_approve = '1'))";

        $familyNoScheme = "{$act} AND ms.noscheme = '1'
                       AND NOT EXISTS (SELECT 1 FROM member_schemes x
                                       WHERE x.family_id = ms.family_id AND x.noscheme = '0'
                                         AND x.member_scheme_active = '1')";

        $firstScheme = "ms.id IN (SELECT MIN(m.id) FROM member_schemes m
                              WHERE m.member_scheme_active = '1' AND m.noscheme = '0'
                              GROUP BY m.member_id)";

        // "rejected / not traceable" members: rejected applications + applications rejected by the bank
        $memberRejected = static fn(string $status): array => [
            'expr'  => "COUNT(DISTINCT CASE WHEN ms.reject_status = '{$status}' AND ms.noscheme = '0' THEN ms.member_id END)
                    + COUNT(DISTINCT CASE WHEN ms.sention_status = '1' AND ms.radiobuttonStatus = '5' THEN ms.member_id END)",
            'where' => "((ms.member_scheme_active = '1' AND ms.reject_status = '{$status}' AND ms.noscheme = '0')
                     OR (ms.sention_status = '1' AND ms.radiobuttonStatus = '5')) {$ver}",
        ];

        $def = static fn(string $title, string $hindi, string $expr, string $where): array => [
            'title' => $title,
            'hindi' => $hindi,
            'kind'  => 'ms',
            'unit'  => str_contains($expr, 'family_id') ? 'family' : 'member',
            'expr'  => $expr,
            'where' => $where,
        ];

        // reported families (table report_member). Counted through the applications of those families, so the
        // number and the list behind it always match.
        $verRm = build_version_condition($version, 'rm.app_version');

        $familyApplications = $def('Total families surveyed (forwarded to department)', 'सर्वेक्षण किए गए कुल पात्र परिवार (विभाग को अग्रेषित)', $fam, "{$act} AND ms.noscheme = '0' {$ver}");
        $familyNoSchemeDef  = $def('Families opting for no scheme', 'बिना योजना का विकल्प चुनने वाले परिवार', $fam, $familyNoScheme);
        $membersReceived    = $def('Total members surveyed (forwarded to department)', 'सर्वेक्षण किए गए कुल सदस्य (विभाग को अग्रेषित)', $mem, "{$firstScheme} AND {$act} AND ms.noscheme = '0' {$ver}");

        $npaMarked = $def('NPA Marked', '', 'COUNT(ms.id)', "ms.radiobuttonStatus {$cond['npa']} {$ver}");

        $rejectedMember   = $memberRejected('1');
        $notTraceMember   = $memberRejected('3');

        return [
            // ------------------------------------------------------------ families
            'families.eligible_familiess' => [
                'title' => 'Total eligible families (Below 18 and above 60 are excluded)',
                'hindi' => 'कुल पात्र परिवार',
                'kind' => 'eligible_families',
                'unit' => 'family',
                'expr' => '',
                'where' => '',
            ],
            'families.profiled_families' => $def('Total Families Surveyed', 'सर्वेक्षण किए गए कुल परिवार', $fam, "{$act} {$ver}"),
            'families.application_families'   => $familyApplications,
            'families.noschemeopted_families' => $familyNoSchemeDef,
            'families.unattended_families' => $def(
                'Total families unattended',
                '',
                $fam,
                "{$act} AND ms.noscheme = '0' AND ms.reject_status = '0' {$ver}
             AND NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.family_id = ms.family_id AND x.member_scheme_active = '1' AND x.noscheme = '0'
                               AND (x.reject_status = '1' OR x.sent_approve = '1'))"
            ),
            'families.inprogress_families' => $def(
                'Applications In Progress',
                'कुल प्राप्त आवेदन (प्रगति में)',
                $fam,
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$ver}
             AND NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.family_id = ms.family_id AND x.member_scheme_active = '1'
                               AND x.sent_approve = '1' AND x.sention_status = '1')"
            ),
            'families.sanctioned_families' => $def(
                'Total applications approved',
                'कुल प्राप्त आवेदन अनुमोदित',
                $fam,
                "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$ver}"
            ),
            'families.forwarded_tobank_families' => $def(
                'Total families applications forwarded to bank',
                'कुल बैंक अग्रेषित आवेदन',
                $fam,
                "ms.forwarded_to_bank IS NOT NULL {$ver}"
            ),
            'families.loan_sanction_families' => $def(
                'Total loan applications sanctioned',
                'कुल ऋण आवेदन स्वीकृत',
                $fam,
                "ms.radiobuttonStatus {$cond['loan_sanction_in']} {$ver}"
            ),
            'families.loan_disbursed_families' => $def(
                'Total loan applications disbursed',
                'कुल ऋण आवेदन वितरित',
                $fam,
                "ms.radiobuttonStatus {$cond['loan_disbursed_in']} {$ver}"
            ),
            'families.rejected_family' => $def(
                'Total applications rejected',
                'कुल प्राप्त आवेदन खारिज',
                $fam,
                "{$act} AND ms.reject_status = '1' AND ms.noscheme = '0' {$ver} AND {$familyNoApproved}"
            ),
            'families.not_interested_family' => $def(
                'Total applications not interested',
                'कुल प्राप्त आवेदन दिलचस्पी नहीं है',
                $fam,
                "{$act} {$cond['rejected_after_approved_and']} AND ms.noscheme = '0' {$ver} AND {$familyNoApproved}"
            ),
            'families.not_trace_family' => $def(
                'Total applications not traceable',
                'कुल आवेदनों का पता नहीं लगाया जा सका',
                $fam,
                "{$act} AND ms.reject_status = '3' AND ms.noscheme = '0' {$ver} AND {$familyNoApproved}"
            ),
            'families.rejected_bybank_family' => $def(
                'Total applications rejected by bank',
                'कुल प्राप्त आवेदन खारिज',
                $fam,
                "{$act} AND ms.reject_status = '1' AND ms.radiobuttonStatus = '5'"
            ),
            'families.wage_employment_family' => $def(
                'Total applications of wage employment',
                '',
                $fam,
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '1' AND ms.radiobuttonStatus IN ('2','9')"
            ),
            // the dashboard counts family_id rows here (not DISTINCT), kept the same
            'families.total_private_sector' => $def(
                'Total job joined private sector employment applications',
                'कुल स्वीकृत प्राइवेट सेक्टर रोजगार आवेदन',
                'COUNT(ms.family_id)',
                "ms.newschm_id = '69' AND ms.newdepart_id = '13' AND {$act} AND ms.sent_approve = '1'
             AND ms.radiobuttonStatus = '9' AND ms.sention_status = '1' AND ms.noscheme = '0'"
            ),

            // ------------------------------------------------------------ members
            'members.eligible_members' => [
                'title' => 'Eligible Members',
                'hindi' => 'कुल पात्र सदस्य',
                'kind' => 'eligible_members',
                'unit' => 'member',
                'expr' => '',
                'where' => '',
            ],
            'members.profiled_members' => $def('Total Member Surveyed', 'सर्वेक्षण किए गए कुल सदस्य', $mem, "{$act} {$ver}"),
            'members.inprogress_members' => $def(
                'Total applications in-progress members',
                'कुल प्राप्त आवेदन सदस्य (प्रगति में)',
                $mem,
                "{$act} AND ms.sent_approve = '1' AND ms.sention_status = '0' {$ver}
             AND NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.member_id = ms.member_id AND x.member_scheme_active = '1'
                               AND x.sent_approve = '1' AND x.sention_status = '1')"
            ),
            'members.unattended_members' => $def(
                'Total members unattended',
                '',
                $mem,
                "{$firstScheme} AND {$act} AND ms.sent_approve = '0' AND ms.reject_status = '0' AND ms.noscheme = '0' {$ver}"
            ),
            'members.applications_received' => $membersReceived,
            'members.noscheme_members' => $def(
                'Members opting for no scheme',
                'बिना योजना का विकल्प चुनने वाले सदस्य',
                $mem,
                "{$act} AND ms.noscheme = '1' {$ver}
             AND NOT EXISTS (SELECT 1 FROM member_schemes x
                             WHERE x.member_id = ms.member_id AND x.noscheme = '0' AND x.member_scheme_active = '1')"
            ),
            'members.sanctioned_members' => $def(
                'Total members applications approved',
                'कुल प्राप्त आवेदन सदस्य अनुमोदित',
                $mem,
                "{$act} AND (ms.sention_status = '1' {$cond['rejected_after_approved_or']}) {$ver}"
            ),
            'members.forwarded_to_bank_members' => $def(
                'Total members applications forwarded to bank',
                'कुल बैंक अग्रेषित आवेदन',
                $mem,
                "ms.forwarded_to_bank IS NOT NULL {$ver}"
            ),
            'members.loan_sanction_members' => $def(
                'Total member loan applications sanctioned',
                'कुल सदस्य ऋण आवेदन स्वीकृत',
                $mem,
                "ms.radiobuttonStatus {$cond['loan_sanction_in']} {$ver}"
            ),
            'members.loan_disbursed_members' => $def(
                'Total member loan applications disbursed',
                'कुल सदस्य ऋण आवेदन वितरित',
                $mem,
                "ms.radiobuttonStatus {$cond['loan_disbursed_in']} {$ver}"
            ),
            'members.rejected_member' => $def(
                'Total members applications rejected',
                'कुल प्राप्त आवेदन सदस्य खारिज',
                $rejectedMember['expr'],
                $rejectedMember['where']
            ),
            'members.not_interested_member' => $def(
                'Total members applications not interested',
                'कुल प्राप्त आवेदन सदस्य दिलचस्पी नहीं है',
                $mem,
                "{$act} {$cond['rejected_after_approved_and']} AND ms.noscheme = '0' {$ver}"
            ),
            'members.not_trace_member' => $def(
                'Total members applications not traceable',
                'कुल सदस्यों के आवेदनों का पता नहीं लगाया जा सका',
                $notTraceMember['expr'],
                $notTraceMember['where']
            ),

            // ------------------------------------------------------------ reported families tab
            'reported.income_mismatch' => $def(
                'Income Mismatch',
                '',
                $fam,
                "ms.family_id IN (SELECT rm.family_id FROM report_member rm WHERE rm.income_mismatch != '' {$verRm})"
            ),
            'reported.splitted_families' => $def(
                'Splitted Families',
                '',
                $fam,
                "ms.family_id IN (SELECT rm.family_id FROM report_member rm WHERE rm.splitted_family != '' {$verRm})"
            ),
            'reported.npa_marked'       => $npaMarked,
            'administration.npa_marked' => $npaMarked,   // "NPA Mark Count" card of the Overview tab

            // ------------------------------------------------------------ applications tab
            'applications.applications_received'        => $membersReceived,
            'applications.family_applications_received' => $familyApplications,
            'applications.no_scheme_families'           => $familyNoSchemeDef,
        ];
    }

    /**
     * District wise numbers of one dashboard stat.
     *
     * @param string $stat e.g. "families.profiled_families" or "members.sanctioned_members"
     * @return array{title:string,hindi:string,f_type:int,linkable:bool,rows:list<array{id:string,name:string,total:int}>}|null  null = unknown stat
     */
    public function getDistrictWiseStat(string $stat, string $version): ?array
    {
        $definitions = $this->districtStatDefinitions($version);

        if (! isset($definitions[$stat])) {
            return null;
        }

        $def = $definitions[$stat];

        if ($def['kind'] === 'eligible_families') {
            // same source as the "Total Scheduled" column of the family wise report
            $sql = 'SELECT d.id AS id, d.dist_name AS name, COALESCE(SUM(p.cnt), 0) AS total
                FROM district d
                LEFT JOIN ' . $this->eligibleFamiliesFrom() . ' ON p.districtName = d.dist_name
                GROUP BY d.id, d.dist_name';
        } elseif ($def['kind'] === 'eligible_members') {
            $verFd = build_version_condition($version, 'app_version');

            $sql = "SELECT d.id AS id, d.dist_name AS name, COALESCE(c.total, 0) AS total
                FROM district d
                LEFT JOIN (
                    SELECT districtName, COUNT(memberID) AS total
                    FROM family_details_new
                    WHERE seccdCode != '25' AND age BETWEEN 18 AND 59 {$verFd}
                    GROUP BY districtName
                ) c ON c.districtName = d.dist_name";
        } else {
            $sql = "SELECT d.id AS id, d.dist_name AS name, {$def['expr']} AS total
                FROM district d
                LEFT JOIN member_schemes ms ON ms.district_id = d.id AND ({$def['where']})
                GROUP BY d.id, d.dist_name";
        }

        $rows  = $this->db->query($sql)->getResultArray();
        $total = 0;
        $out   = [];

        foreach ($rows as $row) {
            $count  = (int) $row['total'];
            $total += $count;

            // district 25 is never listed (same as the other district reports), but it is part of the Total
            if ((string) $row['id'] !== '25') {
                $out[] = ['id' => (string) $row['id'], 'name' => (string) $row['name'], 'total' => $count];
            }
        }

        usort($out, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $out[] = ['id' => '', 'name' => 'Total', 'total' => $total];

        return [
            'title'    => $def['title'],
            'hindi'    => $def['hindi'],
            'f_type'   => $def['unit'] === 'family' ? 1 : 2,      // count list: one row per family / per application
            'linkable' => $def['kind'] === 'ms',                  // the eligible counts have no application list
            'rows'     => $out,
        ];
    }

    /** stat key => title. Headings of the count list (src=stat). */
    public function getDistrictStatTitles(): array
    {
        return array_map(
            static fn(array $d): string => $d['title'],
            $this->districtStatDefinitions('1')
        );
    }

    /**
     * stat key => WHERE condition, for the count list (src=stat). Same rules as the district wise page.
     *
     * @return array<string,string>
     */
    private function districtStatWheres(string $version): array
    {
        $wheres = [];

        foreach ($this->districtStatDefinitions($version) as $key => $def) {
            if ($def['kind'] === 'ms') {
                $wheres[$key] = $def['where'];
            }
        }

        return $wheres;
    }



    private const BRANCH_COUNT_COLUMNS = [
        'fwd_to_bank',
        'loan_sanctioned',
        'loan_disbursed',
        'rejectedby_bank',
        'pending',
        'adc_pending',
    ];

    // ----------------------------------------------------------------------
    // Names
    // ----------------------------------------------------------------------

    public function getBankName(string $bankId): ?string
    {
        $row = $this->db->query('SELECT Name FROM m_bank WHERE id = ?', [$bankId])->getRowArray();

        return $row['Name'] ?? null;
    }

    public function getBranchName(string $branchId): ?string
    {
        $row = $this->db->query('SELECT Name FROM branch_details_new WHERE id = ?', [$branchId])->getRowArray();

        return $row['Name'] ?? null;
    }

// ----------------------------------------------------------------------
// Rules of the bank branch page (old bankbranch_wise_count)
// ----------------------------------------------------------------------

    /**
     * WHERE conditions (alias ms) of every count of the bank branch page.
     * Same rules as the old query. "Pending" is now counted directly (members forwarded to the bank that are
     * neither sanctioned nor rejected) instead of forwarded - (sanctioned + rejected).
     *
     * @return array<string,string>
     */
    private function bankBranchWheres(string $version): array
    {
        $cond = get_ms_conditions($version);
        $ver  = build_version_condition($version, 'ms.app_version');
        $base = self::ACTIVE . " AND ms.forwarded_to_bank IS NOT NULL {$ver}";

        $sanctioned = "ms.sention_status = '1' AND ms.radiobuttonStatus {$cond['loan_sanction_in']}";
        $rejected   = "ms.reject_status IN ('1','2') AND ms.radiobuttonStatus = '5'";

        return [
            'fwd_to_bank'     => $base,
            'loan_sanctioned' => "{$base} AND {$sanctioned}",
            'loan_disbursed'  => "{$base} AND ms.sention_status = '1' AND ms.radiobuttonStatus {$cond['loan_disbursed_in']}",
            'rejectedby_bank' => "{$base} AND {$rejected}",
            // COALESCE: a NULL radiobuttonStatus must count as "not sanctioned / not rejected"
            'pending'         => "{$base} AND COALESCE(({$sanctioned}), 0) = 0 AND COALESCE(({$rejected}), 0) = 0",
            'adc_pending'     => "{$base} AND ms.is_reject_requesting = '1' AND ms.reject_status = '0'",
        ];
    }

    /**
     * One row per branch of a bank (+ Total row).
     *
     * @return list<array<string,mixed>> keys: bank_id, bankname, branch_id, branchname, district_id + BRANCH_COUNT_COLUMNS
     */
    public function getBankBranchCounts(string $bankId, string $districtId, string $version): array
    {
        $wheres = $this->bankBranchWheres($version);
        $ver    = build_version_condition($version, 'ms.app_version');

        $select = [];

        foreach (self::BRANCH_COUNT_COLUMNS as $column) {
            $select[] = "COUNT(DISTINCT CASE WHEN ({$wheres[$column]}) THEN ms.member_id END) AS {$column}";
        }

        $binds    = [$bankId];
        $district = '';

        if ($districtId !== '') {
            $district = ' AND ms.district_id = ?';
            $binds[]  = $districtId;
        }

        $sql = "SELECT b.id AS bank_id, b.Name AS bankname, bd.id AS branch_id, bd.Name AS branchname,
                   " . implode(",\n                   ", $select) . "
            FROM member_schemes ms
            INNER JOIN family_details_new fdn ON fdn.memberID = ms.member_id
            INNER JOIN m_bank b ON ms.forwarded_to_bank = b.id
            INNER JOIN branch_details_new bd ON ms.forwarded_to_branch = bd.id
            WHERE b.id = ?
              AND ms.member_scheme_active = '1'
              AND ms.forwarded_to_bank IS NOT NULL
              {$ver}{$district}
            GROUP BY b.id, b.Name, bd.id, bd.Name
            ORDER BY bd.Name";

        $rows = $this->db->query($sql, $binds)->getResultArray();

        if ($rows === []) {
            return [];
        }

        $total = [
            'bank_id'    => (string) $rows[0]['bank_id'],
            'bankname'   => (string) $rows[0]['bankname'],
            'branch_id'  => '',
            'branchname' => 'Total',
        ];

        foreach (self::BRANCH_COUNT_COLUMNS as $c) {
            $total[$c] = 0;
        }

        foreach ($rows as &$row) {
            $row['district_id'] = $districtId;       // used by the links

            foreach (self::BRANCH_COUNT_COLUMNS as $c) {
                $row[$c]    = (int) $row[$c];
                $total[$c] += $row[$c];
            }
        }
        unset($row);

        $total['district_id'] = $districtId;
        $rows[]               = $total;

        return $rows;
    }

// ----------------------------------------------------------------------
// BANK WISE (REPLACES getAplicationsCountBankWise) – rows also carry the district filter for the links
// ----------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>> bank rows (sorted) + one "Total" row. Keys: id, bankname, district_id + BANK_COLUMNS
     */
    public function getAplicationsCountBankWise(
        string $version,
        string $districtId = '',
        int $melaPhase = 0,
        int $isSsa = 0
    ): array {
        $cond = get_ms_conditions($version);
        $ver  = $this->bankReportConditions($version, $districtId, $melaPhase, $isSsa);
        $from = 'member_schemes ms INNER JOIN m_bank mb ON ms.forwarded_to_bank = mb.id';

        $metrics = $this->bankMetrics($cond, $ver, [
            'fwd'       => 'Applicationsforwardedtobank',
            'sanction'  => 'Applicationsloansanction',
            'disbursed' => 'Applicationsloandisbursed',
            'rejected'  => 'ApplicationsRejectedbybank',
            'pending'   => 'disbursal_pending',
            'no_action' => 'ApplicationsPending',
        ]);

        $branches = [];

        foreach ($metrics as $column => [$expr, $where]) {
            $branches[$column] = [
                'district' => 'mb.Name',          // runReport() aliases this as "District"; renamed below
                'id'       => 'MAX(mb.id)',
                'expr'     => $expr,
                'from'     => $from,
                'where'    => $where,
                'group'    => 'mb.Name',
            ];
        }

        $rows = $this->runReport(self::BANK_COLUMNS, $branches, '');

        $total = ['id' => '', 'bankname' => 'Total', 'district_id' => $districtId];

        foreach (self::BANK_COLUMNS as $c) {
            $total[$c] = 0;
        }

        $out = [];

        foreach ($rows as $r) {
            $row = ['id' => (string) ($r['id'] ?? ''), 'bankname' => (string) ($r['District'] ?? ''), 'district_id' => $districtId];

            foreach (self::BANK_COLUMNS as $c) {
                $row[$c]    = (int) ($r[$c] ?? 0);
                $total[$c] += $row[$c];
            }

            $out[] = $row;
        }

        usort($out, static fn(array $a, array $b): int => strcasecmp($a['bankname'], $b['bankname']));
        $out[] = $total;

        return $out;
    }

// ----------------------------------------------------------------------
// BRANCH WISE (REPLACES getAplicationsCountBranchWise) – rows also carry ids for the links
// ----------------------------------------------------------------------

    /**
     * @return list<array<string,mixed>> rows + one "Total" row.
     *         Keys: bankname, branch_name, district, bank_id, branch_id, district_id,
     *               mela_phase (shown), mela_phase_raw (for the links) + BRANCH_COLUMNS
     */
    public function getAplicationsCountBranchWise(
        string $version,
        string $districtId = '',
        int $melaPhase = 0,
        int $isSsa = 0
    ): array {
        $cond      = get_ms_conditions($version);
        $ver       = $this->bankReportConditions($version, $districtId, $melaPhase, $isSsa);
        $withPhase = $version !== '2';   // version 2 has no mela phase column

        $from = "member_schemes ms
             INNER JOIN m_bank mb ON ms.forwarded_to_bank = mb.id AND is_status = '1'
             INNER JOIN branch_details_new bdn ON bdn.id = ms.forwarded_to_branch
             INNER JOIN district d ON d.id = ms.district_id";

        $group = 'mb.id, mb.Name, bdn.id, bdn.Name, d.id, d.dist_name' . ($withPhase ? ', ms.mela_phase' : '');

        $metrics = $this->bankMetrics($cond, $ver, [
            'fwd'       => 'Applications_forwarded_to_bank',
            'sanction'  => 'Applications_loan_sanctioned',
            'disbursed' => 'Applications_loan_disbursed',
            'rejected'  => 'Applications_Rejected_by_bank',
            'pending'   => 'Applications_loan_disbursed_no_action',
            'no_action' => 'Applications_forwarded_to_bank_no_action',
        ]);

        $parts = [];

        foreach ($metrics as $metric => [$expr, $where]) {
            $select = [
                'mb.Name AS bankname',
                'bdn.Name AS branch_name',
                'd.dist_name AS district',
                'mb.id AS bank_id',
                'bdn.id AS branch_id',
                'd.id AS district_id',
                ($withPhase ? 'ms.mela_phase' : '0') . ' AS mela_phase',
            ];

            foreach (self::BRANCH_COLUMNS as $col) {
                $select[] = ($col === $metric ? $expr : '0') . " AS {$col}";
            }

            $parts[] = 'SELECT ' . implode(', ', $select) . " FROM {$from} WHERE {$where} GROUP BY {$group}";
        }

        $sums = implode(', ', array_map(
            static fn(string $c): string => "SUM({$c}) AS {$c}",
            self::BRANCH_COLUMNS
        ));

        $sql = "SELECT bankname, branch_name, district, bank_id, branch_id, district_id, mela_phase, {$sums}
            FROM (" . implode("\nUNION ALL\n", $parts) . ") t
            GROUP BY bankname, branch_name, district, bank_id, branch_id, district_id, mela_phase
            ORDER BY bankname, branch_name, district, mela_phase";

        $rows = $this->db->query($sql)->getResultArray();

        $total = [
            'bankname'       => 'Total',
            'branch_name'    => '-',
            'district'       => '-',
            'bank_id'        => '',
            'branch_id'      => '',
            'district_id'    => $districtId,
            'mela_phase'     => '-',
            'mela_phase_raw' => '',
        ];

        foreach (self::BRANCH_COLUMNS as $c) {
            $total[$c] = 0;
        }

        foreach ($rows as &$row) {
            foreach (self::BRANCH_COLUMNS as $c) {
                $row[$c]    = (int) ($row[$c] ?? 0);
                $total[$c] += $row[$c];
            }

            // Old display rule: phases above 4 are shown minus one. The raw value is what the links filter on.
            if (! $withPhase || $row['mela_phase'] === null) {
                $row['mela_phase_raw'] = '';
                $row['mela_phase']     = '';
            } else {
                $phase                 = (int) $row['mela_phase'];
                $row['mela_phase_raw'] = (string) $phase;
                $row['mela_phase']     = $phase > 4 ? $phase - 1 : $phase;
            }
        }
        unset($row);

        $rows[] = $total;

        return $rows;
    }

// ----------------------------------------------------------------------
// Shared count list (REPLACES getApplicationList)
// ----------------------------------------------------------------------

    /** Rules of the bank wise / branch wise reports (the same bankMetrics() the reports use). */
    private function bankReportWheres(string $version, int $melaPhase, int $isSsa): array
    {
        $metrics = $this->bankMetrics(
            get_ms_conditions($version),
            $this->bankReportConditions($version, '', $melaPhase, $isSsa),   // the district comes from the list filters
            [
                'fwd'       => 'Applicationsforwardedtobank',
                'sanction'  => 'Applicationsloansanction',
                'disbursed' => 'Applicationsloandisbursed',
                'rejected'  => 'ApplicationsRejectedbybank',
                'pending'   => 'disbursal_pending',
                'no_action' => 'ApplicationsPending',
            ]
        );

        return array_map(static fn(array $m): string => $m[1], $metrics);
    }

    /**
     * Which set of rules a count belongs to.
     *   member = member / district reports      dept   = department wise report
     *   bank   = bank wise + branch wise reports  branch = bank branch page (click on a bank name)
     *   adc    = ADC request report (adcReportWheres)
     *   stat   = district wise count page of the dashboard tabs (districtStatWheres)
     *
     * @return array<string,string> metric => WHERE condition
     */
    private function listWheres(string $source, string $version, int $melaPhase, int $isSsa): array
    {
        return match ($source) {
            'member' => $this->memberReportWheres($version, $melaPhase, $isSsa)['wheres'],
            'dept'   => $this->departmentReportWheres($version, $melaPhase, $isSsa),
            'bank'   => $this->bankReportWheres($version, $melaPhase, $isSsa),
            'branch' => $this->bankBranchWheres($version),
            'adc'    => $this->adcReportWheres($version),
            'stat'   => $this->districtStatWheres($version),
            // a forgotten source must be loud, not an empty "no data found" page
            default  => throw new \InvalidArgumentException("Unknown count list source: {$source}"),
        };
    }

    /**
     * REPLACES getApplicationList(). People / applications behind one count.
     *
     * @param array<string,string> $filters any of dist_id, de (department), schm_id (scheme), bank_id,
     *                                      branch_id, mp (raw mela phase); empty values are ignored
     * @param int                  $fType   1 = one row per family, 2 = one row per application
     * @return array{rows:list<array<string,mixed>>,total:int}
     */
    public function getApplicationList(
        string $metric,
        string $source,
        array $filters,
        int $fType,
        string $version,
        int $melaPhase,
        int $isSsa,
        int $page,
        int $perPage
    ): array {
        $wheres = $this->listWheres($source, $version, $melaPhase, $isSsa);

        if (! isset($wheres[$metric])) {
            log_message('error', "Count list: metric '{$metric}' does not exist for source '{$source}'.");

            return ['rows' => [], 'total' => 0];
        }

        $where = '(' . $wheres[$metric] . ')';

        $columns = [
            'dist_id'   => 'ms.district_id',
            'de'        => 'ms.newdepart_id',
            'schm_id'   => 'ms.newschm_id',
            'bank_id'   => 'ms.forwarded_to_bank',
            'branch_id' => 'ms.forwarded_to_branch',
            'mp'        => 'ms.mela_phase',
        ];

        foreach ($filters as $name => $value) {
            if ($value !== '' && isset($columns[$name])) {
                $where .= " AND {$columns[$name]} = " . $this->db->escape($value);
            }
        }

        $from = 'member_schemes ms
             INNER JOIN district d ON ms.district_id = d.id
             INNER JOIN family_details_new fd ON ms.member_id = fd.memberID
             INNER JOIN scheme_list sl ON ms.newschm_id = sl.id
             INNER JOIN departments_list dl ON dl.id = ms.newdepart_id
             LEFT JOIN m_bank mb ON mb.id = ms.forwarded_to_bank
             LEFT JOIN branch_details_new bdn ON bdn.id = ms.forwarded_to_branch';

        $offset = max(0, ($page - 1) * $perPage);

        if ($fType === 1) {
            $total = $this->countQuery("SELECT COUNT(DISTINCT ms.family_id) AS total FROM {$from} WHERE {$where}");

            $sql = "SELECT MIN(fd.name) AS name,MIN(fd.familyid) AS familyid, MIN(fd.mobileno) AS mobileno, MIN(fd.address) AS address,
                       MIN(fd.districtName) AS districtName, MIN(dl.name) AS dept_name,
                       MIN(sl.scheme_name) AS scheme, MIN(ms.sention_remarks) AS sention_remarks,
                       MIN(mb.name) AS bank_name, MIN(bdn.name) AS branch_name
                FROM {$from}
                WHERE {$where}
                GROUP BY ms.family_id
                ORDER BY MIN(ms.id)
                LIMIT {$perPage} OFFSET {$offset}";
        } else {
            $total = $this->countQuery("SELECT COUNT(*) AS total FROM {$from} WHERE {$where}");

            $sql = "SELECT fd.name,fd.familyid, fd.mobileno, fd.address, fd.districtName, dl.name AS dept_name,
                       sl.scheme_name AS scheme, ms.sention_remarks,
                       mb.name AS bank_name, bdn.name AS branch_name
                FROM {$from}
                WHERE {$where}
                ORDER BY ms.id
                LIMIT {$perPage} OFFSET {$offset}";
        }

        return ['rows' => $this->db->query($sql)->getResultArray(), 'total' => $total];
    }
}
