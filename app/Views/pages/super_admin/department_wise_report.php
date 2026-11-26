<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
/*
 * Column config: [header, key]
 * Every count opens the shared count list: view-count-list?de=<department>&metric=<key>&src=dept
 * (a count of 0 is not a link, the Total row lists all departments).
 */
if ($version === '2') {
    // Version 2 layout
    $columns = [
        ['Forwarded To Department',                              'applicationreceived'],
        ['Unattended',                                           'UnattendedAppli'],
        ['InProgress',                                           'applicationinprogress'],
        ['Rejected by the Department',                           'applicationinrejected'],
        ['Approved',                                             'ApplicationsSanction'],
        ['No action after approval',                             'ApplicationsSanction_no_action'],
        ['Applicant Not Interested',                             'applicationinnotinterested'],
        ['Wage Employment',                                      'employmentapplication'],
        ['Training',                                             'trainingapplication'],
        ['Honorarium',                                           'honorariumGivenList'],
        ['Self-Employment (Asset/Subsidy/Store Opening/Loan)',   'LoanApplicationByDept'],
        ['Forwarded To Bank',                                    'fwdbank'],
        ['No action taken by bank/Pending for loan sanction',    'fwdbank_no_action'],
        ['Loan Sanctioned',                                      'loanapplication'],
        ['Pending for Disbursal',                                'pending_disbursal'],
        ['Loan Disbursed',                                       'LoanDisbursed'],
        ['Rejected By Bank',                                     'applicationinrejectedbybank'],
    ];
} else {
    // Version 1 / all versions layout
    $columns = [
        ['Forwarded To Department',          'applicationreceived'],
        ['Unattended',                       'UnattendedAppli'],
        ['InProgress',                       'applicationinprogress'],
        ['Rejected by the Department',       'applicationinrejected'],
        ['Approved',                         'ApplicationsSanction'],
        ['No action after approval',         'ApplicationsSanction_no_action'],
        ['Applicant Not Interested',         'applicationinnotinterested'],
        ['Loan sanctioned by dept.',         'LoanApplicationByDept'],
        ['Loan disbursed by dept.',          'LoanDisbursedByDept'],
        ['Forwarded To Bank',                'fwdbank'],
        ['No action taken by bank',          'fwdbank_no_action'],
        ['Loan Sanctioned',                  'loanapplication'],
        ['Loan Disbursed',                   'LoanDisbursed'],
        ['Pending for Disbursal',            'pending_disbursal'],
        ['Rejected By Bank',                 'applicationinrejectedbybank'],
        ['Wage Employment',                  'employmentapplication'],
        ['Training',                         'trainingapplication'],
        ['Honorarium',                       'honorariumGivenList'],
    ];
}

$countUrl     = site_url('super-admin/view-count-list');
$dashboardUrl = site_url('super-admin/department-dashboard');   // opened from the department name
?>

<div class="dashboard-heading">
    <div>
        <h2>Department List</h2>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/mela_phase_filter', [
            'selected_version'    => $selected_version,
            'selected_mela_phase' => $selected_mela_phase,
            'mela_phases'         => $mela_phases,
        ]) ?>

        <?= view('includes/excel_export_button', ['filename' => 'department_wise_report']) ?>

        <a class="btn btn-outline-primary btn-sm"
            href="<?= site_url('super-admin/dashboard?v=' . esc($version, 'url')) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">
    <div class="table-responsive table-static-header">
        <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

            <thead class="bg-info text-white text-center">
                <tr class="bg-info">
                    <th class="text-white text-center">Sr. No</th>
                    <th class="text-white text-center">Department</th>
                    <?php foreach ($columns as [$label]): ?>
                        <th class="text-white text-center"><?= esc($label) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php if (count($rows) < 2): ?>
                    <tr>
                        <td colspan="<?= count($columns) + 2 ?>" class="text-center text-muted py-4">No data found.</td>
                    </tr>
                <?php else: ?>

                    <?php $sr = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $deptId  = (string) $row['departmentid'];
                        $isTotal = $row['department'] === 'Total';
                        ?>
                        <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">

                            <td><?= $isTotal ? '' : $sr++ ?></td>

                            <td>
                                <?php if ($deptId !== ''): ?>
                                    <a href="<?= $dashboardUrl . '?' . http_build_query(['de' => $deptId, 'v' => $version]) ?>">
                                        <?= esc($row['department']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= esc($row['department']) ?>
                                <?php endif; ?>
                            </td>

                            <?php foreach ($columns as [$label, $key]): ?>
                                <td>
                                    <?php if ((int) $row[$key] > 0): ?>
                                        <a href="<?= $countUrl . '?' . http_build_query([
                                                        'de'         => $deptId,
                                                        'metric'     => $key,
                                                        'src'        => 'dept',
                                                        'f_type'     => 2,
                                                        'v'          => $version,
                                                        'mela_phase' => $selected_mela_phase,
                                                    ]) ?>">
                                            <?= esc((string) $row[$key]) ?>
                                        </a>
                                    <?php else: ?>
                                        <?= esc((string) $row[$key]) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>

                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>