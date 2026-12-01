<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
/*
 * One page for all six ADC reports (pending / approved / disapproved  x  rejected / not interested),
 * by district or by department.
 */
$caseLabel   = $type === 2 ? 'Not Interested' : 'Rejected';
$kind        = $type === 2 ? 'notinterested' : 'rejected';
$byDistrict  = $group === 'district';
$showSplit   = $status === 'pending' && $byDistrict;   // department / bank split exists for pending only

$titles = [
    'pending'     => "Pending for decision regarding approve/disapprove of {$caseLabel} cases",
    'approved'    => "{$caseLabel} cases approved by ADC",
    'disapproved' => "{$caseLabel} cases disapproved by ADC",
];

$totalLabels = [
    'pending'     => 'Total Applications Pending',
    'approved'    => 'Total applications approved',
    'disapproved' => 'Total applications disapproved',
];

/** Link to the list behind a number (shared count list, src=adc). */
$listUrl = static function (string $metric, string $id) use ($count_url, $byDistrict, $version): string {
    return $count_url . '?' . http_build_query([
        'src'    => 'adc',
        'metric' => $metric,
        ($byDistrict ? 'dist_id' : 'de') => $id,
        'grp'    => $byDistrict ? 'district' : 'department',
        'f_type' => 2,
        'v'      => $version,
    ]);
};

/** One number: a link when it is above 0. */
$cell = static function (int $value, ?string $url): string {
    return ($url !== null && $value > 0)
        ? '<a href="' . esc($url) . '">' . $value . '</a>'
        : (string) $value;
};

$colCount = $showSplit ? 5 : 3;
?>

<div class="dashboard-heading">
    <div>
        <h2><?= esc($titles[$status]) ?></h2>
        <p><?= $byDistrict ? 'District wise' : 'Department wise' ?></p>
    </div>

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?= view('includes/excel_export_button', ['filename' => 'adc_' . $status . '_' . $kind . '_' . $group]) ?>

        <a class="btn btn-outline-secondary btn-sm"
            href="<?= current_url() . '?' . http_build_query(['status' => $status, 'type' => $type, 'group' => $group, 'v' => $version, 'refresh' => 1]) ?>">
            <i class="bi bi-arrow-clockwise"></i> Refresh
        </a>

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
                    <th class="text-white text-center"><?= $byDistrict ? 'District' : 'Department' ?></th>

                    <?php if ($showSplit): ?>
                        <th class="text-white text-center">Department</th>
                        <th class="text-white text-center">Bank</th>
                    <?php endif; ?>

                    <th class="text-white text-center"><?= esc($totalLabels[$status]) ?></th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($rows) < 2): ?>
                    <tr>
                        <td colspan="<?= $colCount ?>" class="text-center text-muted py-4">No applications found.</td>
                    </tr>
                <?php else: ?>

                    <?php $sr = 1; ?>
                    <?php foreach ($rows as $row): ?>
                        <?php $isTotal = $row['name'] === 'Total'; ?>
                        <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">
                            <td><?= $isTotal ? '' : $sr++ ?></td>
                            <td><?= esc($row['name']) ?></td>

                            <?php if ($showSplit): ?>
                                <td>
                                    <?= $cell($row['at_department'], $listUrl("{$status}_{$kind}_dept", $row['id'])) ?>
                                </td>
                                <td>
                                    <?php
                                    // "bank" exists for rejected cases only (a not interested request never reaches the bank)
                                    echo $cell($row['at_bank'], $type === 1 ? $listUrl("{$status}_rejected_bank", $row['id']) : null);
                                    ?>
                                </td>
                            <?php endif; ?>

                            <td><?= $cell($row['total'], $listUrl("{$status}_{$kind}", $row['id'])) ?></td>
                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </tbody>

        </table>
    </div>
</div>

<?= $this->endSection() ?>