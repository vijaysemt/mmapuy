<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
// [header, key]   every count opens the shared count list (src=branch)
$columns = [
    ['Total applications forwarded to bank',                                         'fwd_to_bank'],
    ['Total applications loan sanction',                                             'loan_sanctioned'],
    ['Total applications loan disbursed',                                            'loan_disbursed'],
    ['Total applications rejected by bank',                                          'rejectedby_bank'],
    ['Total applications pending by bank',                                           'pending'],
    ['Total rejected applications pending for approval / disapproval at ADC level',  'adc_pending'],
];

$backUrl = site_url('super-admin/bank-wise-report') . '?' . http_build_query([
    'v' => $version,
    'd' => $district_id === '' ? 'all' : $district_id,
]);
?>

<div class="dashboard-heading">
    <div>
        <h2><?= esc($bank_name) ?></h2>
        <p>Bank wise count<?= $district_name !== '' ? ' &mdash; district ' . esc($district_name) : ' &mdash; all districts' ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'bank_' . $bank_id . '_branches']) ?>

        <a class="btn btn-outline-primary btn-sm" href="<?= esc($backUrl) ?>">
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
                    <th class="text-white text-center">Bank Name</th>
                    <th class="text-white text-center">Branch Name</th>
                    <?php foreach ($columns as [$label]): ?>
                        <th class="text-white text-center"><?= esc($label) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php if (count($rows) < 2): ?>
                    <tr>
                        <td colspan="<?= count($columns) + 3 ?>" class="text-center text-muted py-4">No data found.</td>
                    </tr>
                <?php else: ?>

                    <?php $sr = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $isTotal = $row['branchname'] === 'Total'; ?>
                        <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">
                            <td><?= $isTotal ? '' : $sr++ ?></td>
                            <td><?= esc($row['bankname']) ?></td>
                            <td><?= esc($row['branchname']) ?></td>

                            <?php foreach ($columns as [$label, $key]): ?>
                                <td>
                                    <?php if ((int) $row[$key] > 0): ?>
                                        <a href="<?= $count_url . '?' . http_build_query([
                                                        'src'       => 'branch',
                                                        'metric'    => $key,
                                                        'bank_id'   => $row['bank_id'],
                                                        'branch_id' => $row['branch_id'],
                                                        'dist_id'   => $row['district_id'],
                                                        'f_type'    => 2,
                                                        'v'         => $version,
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