<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
// [header, key, pending-list type (1/2/3) or null]
if ($version === '2') {
    // Version 2 layout
    $columns = [
        ['Total families invited',                                   'FamilyCount',                 null],
        ['Families Counselled',                                      'MembersSurveyed',             true],
        ['Families opted no scheme',                                 'noscheme',                    true],
        ['Total forwarded to department',                            'ApplicationsReceived',        true],
        ['Applications unattended',                                  'Applicationsunattended',      true],
        ['Applications in-progress',                                 'ApplicationsInprogress',      true],
        ['Applications rejected by department',                      'Rejected_by_dept',            true],
        ['Applications approved',                                    'ApplicationsSanction',        true],
        ['No action by department after approval',                   'apporved_no_action',          true],
        ['Applicant Not Interested',                                 'not_interested_by_dept',      true],
        ['Wage employment given',                                    'wage_emp',                    true],
        ['Training Given',                                           'training_given',              true],
        ['Honorarium Given',                                         'honorarium_given',            true],
        ['Self-Employment (Asset/Subsidy/Store Opening/Loan)',       'LoanApplicationByDept',       true],
        ['Applications Forwarded To Bank',                           'forwarded_to_bank',           true],
        ['No action taken by bank/Pending for loan sanction',        'forwarded_to_bank_no_action', true],
        ['Loan sanctioned',                                          'LoanApplication',             true],
        ['Pending for loan disbursal',                               'pending_disbursal',           true],
        ['Loan disbursed',                                           'LoanDisbursed',               true],
        ['Applications rejected by bank',                            'recjeted_by_bank',            true],
    ];
} else {
    // Version 1 / all versions layout
    $columns = [
        ['Total zones',                                  'ZoneName',                    null],
        ['Total families',                               'FamilyCount',                 null],
        ['Total families surveyed (attended mela)',      'FamilySurveyed',              true],
        ['Total members surveyed (attended mela)',       'MembersSurveyed',             true],
        ['Total members forwarded to department',        'ApplicationsReceived',        true],
        ['Applications unattended',                      'Applicationsunattended',      true],
        ['Members opted for noscheme',                   'noscheme',                    true],
        ['Applications in-progress',                     'ApplicationsInprogress',      true],
        ['Applications approved',                        'ApplicationsSanction',        true],
        ['Applications rejected by department',          'Rejected_by_dept',            true],
        ['No action by department after approval',       'apporved_no_action',          true],
        ['Applicant Not Interested',                     'not_interested_by_dept',      true],
        ['Wage employment given',                        'wage_emp',                    true],
        ['Training Given',                               'training_given',              true],
        ['Honorarium Given',                             'honorarium_given',            true],
        ['Loan sanctioned by dept.',                     'LoanApplicationByDept',       true],
        ['Loan disbursed by dept.',                      'LoanDisbursedByDept',         true],
        ['Applications Forwarded To Bank',               'forwarded_to_bank',           true],
        ['No Action taken by bank',                      'forwarded_to_bank_no_action', true],
        ['Loan sanctioned',                              'LoanApplication',             true],
        ['Loan disbursed',                               'LoanDisbursed',               true],
        ['Pending for disbursal',                        'pending_disbursal',           true],
        ['Applications rejected by bank',                'recjeted_by_bank',            true],
    ];
}

$tableUrls = [
    'district' => $urls['district_member'],
    'pending'  => $urls['pending'],
];
?>

<div class="dashboard-heading">
    <div>
        <h2>Member wise list</h2>
    </div>

    <div class="d-flex gap-2 align-items-center">
        <?= view('includes/mela_phase_filter', [
            'selected_version'    => $selected_version,
            'selected_mela_phase' => $selected_mela_phase,
            'mela_phases'         => $mela_phases,
        ]) ?>

        <?= view('includes/excel_export_button', ['filename' => 'member_wise_report']) ?>

        <a class="btn btn-outline-primary btn-sm"
            href="<?= site_url('super-admin/district-list?v=' . esc($version, 'url')) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">
    <?= view('pages/super_admin/partials/district_report_table', [
    'columns' => $columns,
    'rows'    => $rows,
    'version' => $version,
    'urls'    => $tableUrls,
    'fType'   => 2,
    'extra'   => ['mela_phase' => $selected_mela_phase],
]) ?>
</div>

<?= $this->endSection() ?>
