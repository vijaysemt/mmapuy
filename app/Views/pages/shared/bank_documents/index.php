<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
$statusLabels = [
    '1' => 'Pending for loan sanctioned',
    '2' => 'Loan sanctioned / pending disbursal',
    '3' => 'Loan disbursed',
    '4' => 'Rejected by bank',
    '5' => 'Rejection Request Pending at ADC Level',
];

// field => [label, button class, folder under assets/mmapua/]
$documentDefs = [
    'saral_approved_doc'   => ['View Complete Documents sent on Portal', 'btn-outline-primary', 'saral_uploaded_doc/'],
    'physical_docs'        => ['View Physical Document Proof',          'btn-outline-success', 'saral_uploaded_doc/'],
    'health_insurance_doc' => ['View Health / Insurance Certificate',   'btn-outline-info',    'saral_uploaded_doc/'],
    'rejection_docs'       => ['View Supporting Doc',                   'btn-outline-info',    'rejection_docs/'],
];

$selected = static fn(string $current, mixed $value): string => $current === (string) $value ? 'selected' : '';

$from = $total === 0 ? 0 : (($page - 1) * $per_page) + 1;
$to   = min($total, $page * $per_page);

$resetUrl = site_url('shared/bank-documents') . '?' . http_build_query(['v' => $version]);
?>

<div class="dashboard-heading">
    <div>
        <h2>Bank Application Documents</h2>
        <p>Applications forwarded to a bank, with their documents</p>
    </div>

    <div class="d-flex gap-2">
        <?= view('includes/excel_export_button', ['filename' => 'bank_application_documents']) ?>
    </div>
</div>

<div class="bg-white rounded-3 shadow-sm p-3 mb-3">
    <form method="get" action="<?= site_url('shared/bank-documents') ?>" id="bankDocsForm">
        <input type="hidden" name="v" value="<?= esc($version, 'attr') ?>">

        <div class="row g-3">

            <div class="col-md-3">
                <label class="form-label">District</label>
                <select name="district_id" class="form-select">
                    <option value="">All Districts</option>
                    <?php foreach ($options['districts'] as $row): ?>
                        <option value="<?= esc((string) $row['id'], 'attr') ?>" <?= $selected($filters['district_id'], $row['id']) ?>>
                            <?= esc($row['dist_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Bank</label>
                <select name="bank_id" id="bankSelect" class="form-select">
                    <option value="">All Banks</option>
                    <?php foreach ($options['banks'] as $row): ?>
                        <option value="<?= esc((string) $row['id'], 'attr') ?>" <?= $selected($filters['bank_id'], $row['id']) ?>>
                            <?= esc($row['Name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Branch (IFSC)</label>
                <select name="branch_id" id="branchSelect" class="form-select" <?= $options['branches'] === [] ? 'disabled' : '' ?>>
                    <option value=""><?= $options['branches'] === [] ? 'Select a bank first' : 'All Branches' ?></option>
                    <?php foreach ($options['branches'] as $row): ?>
                        <option value="<?= esc((string) $row['id'], 'attr') ?>" <?= $selected($filters['branch_id'], $row['id']) ?>>
                            <?= esc($row['branch_name'] . ' | ' . $row['ifsc_code']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-select">
                    <option value="">All Departments</option>
                    <?php foreach ($options['departments'] as $row): ?>
                        <option value="<?= esc((string) $row['id'], 'attr') ?>" <?= $selected($filters['department_id'], $row['id']) ?>>
                            <?= esc($row['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Status Type</label>
                <select name="status_type" class="form-select">
                    <option value="">All Statuses</option>
                    <?php foreach ($statuses as $code): ?>
                        <option value="<?= esc($code, 'attr') ?>" <?= $selected($filters['status_type'], $code) ?>>
                            <?= esc($statusLabels[$code]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label">Family ID</label>
                <input type="text" name="search_familyID" class="form-control" maxlength="30"
                    value="<?= esc($filters['search_familyID'], 'attr') ?>" placeholder="Search Family ID">
            </div>

            <div class="col-md-2">
                <label class="form-label">IFSC Code</label>
                <input type="text" name="ifsc_code" class="form-control" maxlength="15"
                    value="<?= esc($filters['ifsc_code'], 'attr') ?>" placeholder="Search IFSC Code">
            </div>

            <div class="col-md-5 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
                <a href="<?= esc($resetUrl) ?>" class="btn btn-secondary">Reset</a>
            </div>
        </div>
    </form>
</div>

<div class="bg-white rounded-3 shadow-sm p-3">

    <?php if ($rows === []): ?>
        <div class="alert alert-warning text-center mb-0">No records found for the selected filters.</div>
    <?php else: ?>

        <p class="text-muted small mb-2">
            Showing <strong><?= $from ?></strong>&ndash;<strong><?= $to ?></strong> of <strong><?= $total ?></strong> applications.
            Download Excel exports this page only.
        </p>

        <div class="table-responsive table-static-header">
            <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

                <thead class="bg-info text-white text-center">
                    <tr class="bg-info">
                        <th class="text-white text-center">Sr. No</th>
                        <th class="text-white text-center">District</th>
                        <th class="text-white text-center">Block</th>
                        <th class="text-white text-center">Mela Phase</th>
                        <th class="text-white text-center">Name</th>
                        <th class="text-white text-center">Mobile</th>
                        <th class="text-white text-center">Caste Category</th>
                        <th class="text-white text-center">Ward/Village</th>
                        <th class="text-white text-center">Family ID</th>
                        <th class="text-white text-center">Scheme Name</th>
                        <th class="text-white text-center">Department Name</th>
                        <th class="text-white text-center">Bank Name</th>
                        <th class="text-white text-center">Branch Name</th>
                        <th class="text-white text-center">IFSC Code</th>
                        <th class="text-white text-center">Forwarded to Bank</th>
                        <th class="text-white text-center">Loan Sanctioned</th>
                        <th class="text-white text-center">Loan Disbursed</th>
                        <th class="text-white text-center">Application Rejected by Bank</th>
                        <th class="text-white text-center">View Documents</th>
                        <th class="text-white text-center">Status</th>
                        <?php if ($actions !== null): ?>
                            <th class="text-white text-center">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($rows as $i => $row): ?>
                        <tr>
                            <td><?= $from + $i ?></td>
                            <td><?= esc((string) $row['districtName']) ?></td>
                            <td><?= esc((string) $row['btName']) ?></td>
                            <td><?= esc((string) $row['mela_phase']) ?></td>
                            <td><?= esc((string) $row['name']) ?></td>
                            <td><?= esc((string) $row['mobileno']) ?></td>
                            <td><?= esc((string) $row['castecategory']) ?></td>
                            <td><?= esc((string) $row['wvName']) ?></td>
                            <td><?= esc((string) $row['family_id']) ?></td>
                            <td><?= esc((string) $row['scheme_name']) ?></td>
                            <td><?= esc((string) $row['department_name']) ?></td>
                            <td><?= esc((string) $row['bank_name']) ?></td>
                            <td><?= esc((string) $row['branch_name']) ?></td>
                            <td><?= esc((string) $row['ifsc_code']) ?></td>
                            <td><?= esc($row['fwd_to_bank']) ?></td>
                            <td><?= esc($row['loan_sanctioned']) ?></td>
                            <td><?= esc($row['loan_disbursed']) ?></td>
                            <td><?= esc($row['rejectedby_bank']) ?></td>

                            <td style="min-width:220px;">
                                <?php $hasDocument = false; ?>
                                <?php foreach ($documents as $field): ?>
                                    <?php if (! empty($row[$field])): ?>
                                        <?php
                                        $hasDocument         = true;
                                        [$label, $class, $folder] = $documentDefs[$field];
                                        ?>
                                        <div class="mb-2">
                                            <a class="btn btn-sm <?= esc($class, 'attr') ?>" target="_blank" rel="noopener noreferrer"
                                                href="<?= esc(base_url('assets/mmapua/' . $folder . rawurlencode(basename((string) $row[$field])))) ?>">
                                                <?= esc($label) ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <?php if (! $hasDocument): ?>
                                    <span class="text-muted">No documents uploaded</span>
                                <?php endif; ?>
                            </td>

                            <td><?= esc($row['status_text']) ?></td>

                            <?php if ($actions !== null): ?>
                                <td><?= view('pages/shared/bank_documents/actions/' . $actions, ['row' => $row]) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>

            </table>
        </div>

        <?= view('includes/pagination', ['page' => $page, 'pages' => $pages, 'query' => $query]) ?>

    <?php endif; ?>
</div>

<script>
    // Changing the bank loads that bank's branches, so the chosen branch is cleared and the form is sent again.
    document.getElementById('bankSelect').addEventListener('change', function () {
        const branch = document.getElementById('branchSelect');
        branch.disabled = true;      // a disabled field is not sent: no old branch stays selected
        document.getElementById('bankDocsForm').submit();
    });
</script>

<?= $this->endSection() ?>