<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
// report => [title, icon, color]. Only the reports of the user's profile are shown.
$cards = [
    'district'   => ['Districtwise Report',   'bi-geo-alt',  'primary'],
    'department' => ['Departmentwise Report', 'bi-building', 'success'],
    'bank'       => ['Bankwise Report',       'bi-bank',     'info'],
];
?>

<div class="dashboard-heading">
    <div>
        <h2>Docs Requests Count</h2>
        <p>Choose a report</p>
    </div>
</div>

<div class="dashboard-section section-teal">

    <h4 class="dashboard-section-title">Reports</h4>

    <div class="row g-4">
        <?php foreach ($reports as $report): ?>
            <?php [$title, $icon, $color] = $cards[$report]; ?>
            <div class="col-xl-3 col-md-6">
                <a href="<?= site_url('shared/docs-requests') . '?' . http_build_query(['by' => $report, 'v' => $version]) ?>"
                    class="dashboard-card-link">
                    <div class="stat-card navigation-card">
                        <div>
                            <span class="stat-title"><?= esc($title) ?></span>
                            <small>Upload requests and uploaded documents</small>
                        </div>
                        <div class="stat-icon <?= esc($color) ?>"><i class="bi <?= esc($icon) ?>"></i></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?= $this->endSection() ?>