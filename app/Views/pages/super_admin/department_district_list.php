<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
// [header, key, link]  link = true: the number opens the list behind it (view-count-list?metric=<key>)
$columns = [
    ['Total families surveyed',                          'FamilySurveyed',              true],
    ['Total members surveyed',                           'MembersSurveyed',             true],
    ['Total members forwarded to department',            'ApplicationsReceived',        true],
    ['Applications unattended',                          'Applicationsunattended',      true],
    ['Applications in-progress',                         'ApplicationsInprogress',      true],
    ['Applications approved',                            'ApplicationsSanction',        true],
    ['No action by department after approval',           'apporved_no_action',          true],
    ['Applications rejected by department',              'Rejected_by_dept',            true],
    ['Applicant not interested',                         'not_interested_by_dept',      true],
    ['Members opted for no scheme',                      'noscheme',                    true],
    ['Wage employment given',                            'wage_emp',                    true],
    ['Training given',                                   'training_given',              true],
    ['Honorarium given',                                 'honorarium_given',            true],
    ['Loan sanctioned by dept.',                         'LoanApplicationByDept',       true],
    ['Loan disbursed by dept.',                          'LoanDisbursedByDept',         true],
    ['Applications forwarded to bank',                   'forwarded_to_bank',           true],
    ['No action taken by bank',                          'forwarded_to_bank_no_action', true],
    ['Loan sanctioned',                                  'LoanApplication',             true],
    ['Loan disbursed',                                   'LoanDisbursed',               true],
    ['Pending for disbursal',                            'pending_disbursal',           true],
    ['Applications rejected by bank',                    'recjeted_by_bank',            true],
];

$backUrl = $scheme_id !== ''
    ? site_url('super-admin/department-scheme-list') . '?' . http_build_query(['de' => $department_id, 'v' => $version])
    : site_url('super-admin/department-dashboard') . '?' . http_build_query(['de' => $department_id, 'v' => $version]);
?>

<div class="dashboard-heading">
    <div>
        <h2>District Wise Count</h2>
        <p><?= esc($department_name) ?><?= $scheme_id !== '' ? ' &mdash; scheme ' . esc($scheme_id) : '' ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'department_' . $department_id . '_districtwise']) ?>

        <a class="btn btn-outline-primary btn-sm" href="<?= esc($backUrl) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">
    <?= view('pages/super_admin/partials/district_report_table', [
        'columns' => $columns,
        'rows'    => $rows,
        'version' => $version,
        // no district link here: the district dashboard is not department specific
        'urls'    => ['district' => '', 'pending' => $count_url],
        'fType'   => 2,
        'extra'   => ['de' => $department_id, 'schm_id' => $scheme_id],
    ]) ?>
</div>

<?= $this->endSection() ?>