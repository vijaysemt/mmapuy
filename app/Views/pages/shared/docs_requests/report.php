<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
/*
 * One report page for every user type.
 *   $by     district | department | bank
 *   $id     '' = overview (one row per district / department / bank)
 *           otherwise the branches of that one district / department / bank (drill down)
 */
$titles = [
    'district'   => 'District wise',
    'department' => 'Department wise',
    'bank'       => 'Bank wise',
];

$names = ['district' => 'District', 'department' => 'Department', 'bank' => 'Bank'];

$drill = $id !== '';

$backUrl = $drill
    ? site_url('shared/docs-requests') . '?' . http_build_query(['by' => $by, 'v' => $version])
    : site_url('shared/docs-requests-dashboard') . '?' . http_build_query(['v' => $version]);

// the drill down also shows the district when the report is not the district one
$showDistrict = $drill && $by !== 'district';

$colCount = $drill ? ($showDistrict ? 7 : 6) : 5;
?>

<div class="dashboard-heading">
    <div>
        <h2>Docs Requests Count &mdash; <?= esc($titles[$by]) ?></h2>
        <p><?= $drill ? esc($names[$by]) . ': ' . esc((string) $label) : 'Click a name to see its bank branches' ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'docs_requests_' . $by . ($drill ? '_' . $id : '')]) ?>

        <a class="btn btn-outline-secondary btn-sm"
            href="<?= current_url() . '?' . http_build_query(['by' => $by, 'id' => $id, 'v' => $version]) ?>">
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

                    <?php if (! $drill): ?>
                        <th class="text-white text-center"><?= esc($names[$by]) ?> Name</th>
                    <?php else: ?>
                        <?php if ($showDistrict): ?>
                            <th class="text-white text-center">District Name</th>
                        <?php endif; ?>
                        <th class="text-white text-center">Bank Name</th>
                        <th class="text-white text-center">Branch Name</th>
                    <?php endif; ?>

                    <th class="text-white text-center">Upload Pending</th>
                    <th class="text-white text-center">Uploaded Docs</th>
                    <th class="text-white text-center">Total Upload Requested</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($rows) < 2): ?>
                    <tr>
                        <td colspan="<?= $colCount ?>" class="text-center text-muted py-4">No docs requests found.</td>
                    </tr>
                <?php else: ?>

                    <?php $sr = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $isTotal = ($drill ? $row['bank'] : $row['name']) === 'Total'; ?>
                        <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">
                            <td><?= $isTotal ? '' : $sr++ ?></td>

                            <?php if (! $drill): ?>
                                <td>
                                    <?php if (! $isTotal): ?>
                                        <a href="<?= site_url('shared/docs-requests') . '?' . http_build_query(['by' => $by, 'id' => $row['id'], 'v' => $version]) ?>">
                                            <?= esc($row['name']) ?>
                                        </a>
                                    <?php else: ?>
                                        <?= esc($row['name']) ?>
                                    <?php endif; ?>
                                </td>
                            <?php else: ?>
                                <?php if ($showDistrict): ?>
                                    <td><?= esc($row['district']) ?></td>
                                <?php endif; ?>
                                <td><?= esc($row['bank']) ?></td>
                                <td><?= esc($row['branch']) ?></td>
                            <?php endif; ?>

                            <td><?= $row['pending_docs'] ?></td>
                            <td><?= $row['uploaded_docs'] ?></td>
                            <td><?= $row['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>