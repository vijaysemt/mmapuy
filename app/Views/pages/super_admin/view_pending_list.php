<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
$isFamily = $f_type === 1;

/** Same page, other page number (keeps every filter). */
$pageUrl = static fn(int $p): string => current_url() . '?' . http_build_query($query + ['page' => $p]);

$from = $total === 0 ? 0 : (($page - 1) * $per_page) + 1;
$to   = min($total, $page * $per_page);

$reportUrl = site_url($isFamily ? 'super-admin/district-report-family-wise' : 'super-admin/district-report-member-wise')
           . '?' . http_build_query(['v' => $version, 'mela_phase' => $query['mela_phase'] ?? '']);

$columns = [
    ['Name',            'name'],
    ['Mobile No.',      'mobileno'],
    ['Address',         'address'],
    ['District',        'districtName'],
    ['Dept. Name',      'dept_name'],
    ['Scheme Name',     'scheme'],
    ['Sanction Remarks', 'sention_remarks'],
    ['Bank Name',       'bank_name'],
    ['Branch Name',     'branch_name'],
];
?>

<div class="dashboard-heading">
    <div>
        <h2><?= esc($district_name !== '' ? $district_name : 'All Districts') ?></h2>
        <p><?= esc($label) ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'application_list']) ?>

        <a class="btn btn-outline-primary btn-sm" href="<?= esc($reportUrl) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">

    <p class="text-muted small mb-2">
        <?php if ($total > 0): ?>
            Showing <strong><?= $from ?></strong>&ndash;<strong><?= $to ?></strong> of <strong><?= $total ?></strong>
            <?= $isFamily ? 'families' : 'applications' ?>.
            <?php if (! $isFamily): ?>
                One row per application, so a member with several applications appears more than once.
            <?php endif; ?>
            Download Excel exports this page only.
        <?php else: ?>
            No records found.
        <?php endif; ?>
    </p>

    <div class="table-responsive table-static-header">
        <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

            <thead class="bg-info text-white text-center">
                <tr class="bg-info">
                    <th class="text-white text-center">Sr. No</th>
                    <?php foreach ($columns as [$label]): ?>
                        <th class="text-white text-center"><?= esc($label) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php if ($rows === []): ?>
                    <tr><td colspan="<?= count($columns) + 1 ?>" class="text-muted py-4">No data found.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $row): ?>
                        <tr>
                            <td><?= $from + $i ?></td>
                            <?php foreach ($columns as [$label, $key]): ?>
                                <td><?= esc((string) ($row[$key] ?? '')) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>

        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="mt-3" aria-label="Pages">
            <ul class="pagination pagination-sm justify-content-center mb-0 flex-wrap">

                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= esc($pageUrl(max(1, $page - 1))) ?>">&laquo; Previous</a>
                </li>

                <?php
                // first, last and a window around the current page
                $shown = array_unique(array_filter(
                    array_merge([1, $pages], range(max(1, $page - 2), min($pages, $page + 2))),
                    static fn(int $p): bool => $p >= 1 && $p <= $pages
                ));
                sort($shown);
                $previous = 0;
                ?>

                <?php foreach ($shown as $p): ?>
                    <?php if ($p - $previous > 1): ?>
                        <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                    <?php endif; ?>

                    <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= esc($pageUrl($p)) ?>"><?= $p ?></a>
                    </li>
                    <?php $previous = $p; ?>
                <?php endforeach; ?>

                <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= esc($pageUrl(min($pages, $page + 1))) ?>">Next &raquo;</a>
                </li>

            </ul>
        </nav>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>