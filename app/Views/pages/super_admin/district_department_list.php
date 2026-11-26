<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
$isFamily = $f_type === 1;

/*
 * Detailed table (family wise): [header, key, pending list type 1/2/3 or null]
 * Pending columns open the application list of this district + department.
 */
$columns = [
    ['Total members surveyed (forwarded to department)', 'applicationreceived',                   null],
    ['Applications unattended',                          'UnattendedAppli',                       null],
    ['Applications in-progress',                         'applicationinprogress',                 null],
    ['Applications approved',                            'ApplicationsSanction',                  null],
    ['Applications rejected by department',              'applicationinrejected',                 null],
    ['No action by department after approval',           'ApplicationsSanction_no_action',        1],
    ['Training given',                                   'trainingapplication',                   null],
    ['Wage employment given',                            'employmentapplication',                 null],
    ['Honorarium given',                                 'honorariumGivenList',                   null],
    ['Total applications forwarded to bank',             'Applicationsforwardedtobank',           null],
    ['No action taken by bank',                          'Applicationsforwardedtobank_no_action', 2],
    ['Loan sanctioned',                                  'loansanctionapplication',               null],
    ['Loan disbursed',                                   'loandisbursedapplication',              null],
    ['Pending for disbursal',                            'loansanctionapplication_no_action',     3],
    ['Rejected by bank',                                 'rejectedbybank',                        null],
];

$backUrl = site_url('super-admin/district-dashboard') . '?' . http_build_query([
    'dcode' => $district_id, 'v' => $version, 'f_type' => $f_type,
]);
?>

<div class="dashboard-heading">
    <div>
        <h2>Department List</h2>
        <p>District <?= esc($district_name) ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'district_' . $district_id . '_departments']) ?>

        <a class="btn btn-outline-primary btn-sm" href="<?= esc($backUrl) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">
    <div class="table-responsive table-static-header">
        <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

            <?php if ($isFamily): ?>

                <thead class="bg-info text-white text-center">
                    <tr class="bg-info">
                        <th class="text-white text-center">Sr. No</th>
                        <th class="text-white text-center">Department Name</th>
                        <?php foreach ($columns as [$label]): ?>
                            <th class="text-white text-center"><?= esc($label) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>

                <tbody>
                    <?php if (count($rows) < 2): ?>
                        <tr><td colspan="<?= count($columns) + 2 ?>" class="text-muted py-4">No data found.</td></tr>
                    <?php else: ?>
                        <?php $sr = 1; ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $isTotal = $row['department'] === 'Total'; ?>
                            <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">
                                <td><?= $isTotal ? '' : $sr++ ?></td>
                                <td><?= esc($row['department']) ?></td>

                                <?php foreach ($columns as [$label, $key, $type]): ?>
                                    <td>
                                        <?php if ($type !== null && (int) $row[$key] > 0): ?>
                                            <a href="<?= $pending_url . '?' . http_build_query([
                                                            'dist_id' => $district_id,
                                                            'de'      => $row['departmentid'],
                                                            'type'    => $type,
                                                            'f_type'  => 2,
                                                            'v'       => $version,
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

            <?php else: ?>

                <thead class="bg-info text-white text-center">
                    <tr class="bg-info">
                        <th class="text-white text-center">Sr. No</th>
                        <th class="text-white text-center">Department Name</th>
                        <th class="text-white text-center">Count</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($rows === []): ?>
                        <tr><td colspan="3" class="text-muted py-4">No data found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $i => $row): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= esc($row['departname']) ?></td>
                                <td><?= esc((string) $row['department_count']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>

            <?php endif; ?>

        </table>
    </div>
</div>

<?= $this->endSection() ?>