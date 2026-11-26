<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
$backUrl = site_url('super-admin/department-dashboard') . '?' . http_build_query(['de' => $department_id, 'v' => $version]);
?>

<div class="dashboard-heading">
    <div>
        <h2>Scheme Wise Count</h2>
        <p><?= esc($department_name) ?> &mdash; click a scheme to see its district wise counts</p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'department_' . $department_id . '_scheme_counts']) ?>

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
                    <th class="text-white text-center">Scheme Name</th>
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
                            <td>
                                <a href="<?= site_url('super-admin/department-district-list') . '?' . http_build_query([
                                                'de' => $department_id, 'schm_id' => $row['id'], 'v' => $version,
                                            ]) ?>">
                                    <?= esc($row['schemename']) ?>
                                </a>
                            </td>
                            <td><?= esc((string) $row['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>