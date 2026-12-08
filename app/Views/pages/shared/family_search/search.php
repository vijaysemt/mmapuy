<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
// Documents are stored here (same folder as the old pages)
$docUrl = static fn(string $file): string => base_url('assets/mmapua/saral_uploaded_doc/' . rawurlencode($file));

// [header, key]
$columns = [
    ['District',               'districtName'],
    ['Block',                  'btName'],
    ['Mela Phase',             'mela_phase'],
    ['Name',                   'name'],
    ['Mobile',                 'mobileno'],
    ['Caste Category',         'castecategory'],
    ['Ward/Village',           'wvName'],
    ['Family ID',              'family_id'],
    ['Scheme Name',            'scheme_name'],
    ['Department Name',        'department_name'],
    ['Bank Name',              'bank_name'],
    ['Branch Name',            'branch_name'],
    ['IFSC Code',              'ifsc_code'],
    ['Forwarded to bank',      'fwd_to_bank'],
    ['Loan Sanctioned',        'loan_sanctioned'],
    ['Loan disbursed',         'loan_disbursed'],
    ['Application rejected by bank', 'rejectedby_bank'],
];

?>

<div class="dashboard-heading">
    <div>
        <h2>Search Family</h2>
        <p>Enter a family id to see the status of its applications</p>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3 mb-3">
    <form method="get" action="<?= site_url('shared/family-search') ?>" class="row g-2 align-items-center">
        <input type="hidden" name="v" value="<?= esc($version, 'attr') ?>">

        <div class="col-sm-6 col-md-4">
            <input type="text" name="family_id" class="form-control" maxlength="30" autocomplete="off"
                value="<?= esc($family_id, 'attr') ?>" placeholder="Search family status ..." required>
        </div>

        <div class="col-auto">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-search"></i> Search
            </button>
        </div>
    </form>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= esc($error) ?></div>
<?php elseif ($searched && $rows === []): ?>
    <div class="alert alert-warning">No application found for family id <strong><?= esc($family_id) ?></strong>.</div>
<?php endif; ?>

<?php if ($rows !== []): ?>
    <div class="bg-white rounded-3 shadow-sm p-3">
        <div class="table-responsive table-static-header">
            <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

                <thead class="bg-info text-white text-center">
                    <tr class="bg-info">
                        <th class="text-white text-center">Sr. No</th>

                        <?php foreach ($columns as [$label]): ?>
                            <th class="text-white text-center"><?= esc($label) ?></th>
                        <?php endforeach; ?>

                        <th class="text-white text-center">Pending disburse reason</th>
                        <th class="text-white text-center">Pending docs remark</th>
                        <th class="text-white text-center">Current Status</th>
                        <th class="text-white text-center">ADC disapprove remarks</th>
                        <th class="text-white text-center">View documents</th>
                        <th class="text-white text-center">Status</th>

                        <?php if ($actions !== null): ?>
                            <th class="text-white text-center">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($rows as $i => $row): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>

                            <?php foreach ($columns as [$label, $key]): ?>
                                <td><?= esc((string) ($row[$key] ?? '')) ?></td>
                            <?php endforeach; ?>

                            <td><?= esc((string) ($row['pending_disburse_reason'] ?: '-')) ?></td>
                            <td><?= esc((string) ($row['pending_docs_remark'] ?: '-')) ?></td>
                            <td><?= esc($row['current_status']) ?></td>
                            <td><?= esc((string) ($row['disapproved_reason_byADC'] ?? '')) ?></td>

                            <td>
                                <?php if (! empty($row['saral_approved_doc'])): ?>
                                    <div><a href="<?= esc($docUrl($row['saral_approved_doc'])) ?>" target="_blank" rel="noopener">View Saral Document</a></div>
                                <?php endif; ?>
                                <?php if (! empty($row['physical_docs'])): ?>
                                    <div><a href="<?= esc($docUrl($row['physical_docs'])) ?>" target="_blank" rel="noopener">View Physical Document</a></div>
                                <?php endif; ?>
                                <?php if (! empty($row['health_insurance_doc'])): ?>
                                    <div><a href="<?= esc($docUrl($row['health_insurance_doc'])) ?>" target="_blank" rel="noopener">View Health/insurance Certificate</a></div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php foreach ($row['status_notes'] as $note): ?>
                                    <div><?= esc($note) ?></div>
                                <?php endforeach; ?>
                            </td>

                            <?php if ($actions !== null): ?>
                                <td>
                                    <?= view('pages/shared/family_search/actions/' . $actions, ['row' => $row]) ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>

            </table>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>