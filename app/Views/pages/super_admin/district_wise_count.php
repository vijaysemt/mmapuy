<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
/*
 * One page for every district wise count of the Families / Members / Applications tabs.
 * Replaces ~30 old views (family_surveyed_districtwisecount, forwarded_to_department_family_count, ...).
 */
$backUrl = site_url('super-admin/dashboard') . '?' . http_build_query(['v' => $version]);
?>

<div class="dashboard-heading">
    <div>
        <h2><?= esc($title) ?></h2>
        <p><?= esc($hindi) ?><?= $hindi !== '' ? ' &mdash; ' : '' ?>District wise count</p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'district_wise_' . str_replace('.', '_', $stat)]) ?>

        <a class="btn btn-outline-secondary btn-sm"
            href="<?= current_url() . '?' . http_build_query(['stat' => $stat, 'v' => $version, 'refresh' => 1]) ?>">
            <i class="bi bi-arrow-clockwise"></i> Refresh
        </a>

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
                    <th class="text-white text-center">District Name</th>
                    <th class="text-white text-center">Total</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($rows) < 2): ?>
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4">No data found.</td>
                    </tr>
                <?php else: ?>

                    <?php $sr = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $isTotal = $row['name'] === 'Total'; ?>
                        <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">
                            <td><?= $isTotal ? '' : $sr++ ?></td>
                            <td><?= esc($row['name']) ?></td>
                            <td>
                                <?php if ($linkable && (int) $row['total'] > 0): ?>
                                    <a href="<?= $count_url . '?' . http_build_query([
                                                    'src'     => 'stat',
                                                    'metric'  => $stat,
                                                    'dist_id' => $row['id'],
                                                    'f_type'  => $f_type,
                                                    'v'       => $version,
                                                ]) ?>">
                                        <?= esc((string) $row['total']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= esc((string) $row['total']) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>