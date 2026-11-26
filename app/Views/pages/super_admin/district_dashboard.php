<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
$isFamily = $f_type === 1;

/** Link to another district page, keeping district, version and family / member type. */
$url = static fn(string $path): string => site_url($path) . '?' . http_build_query([
    'dcode'  => $district_id,
    'v'      => $version,
    'f_type' => $f_type,
]);

/** One card. $link null = plain card. */
$card = static function (string $title, string $hindi, int|string $value, ?string $link, string $icon, string $color, string $extra = ''): string {
    $body = '<div class="stat-card navigation-card">'
          . '<div><span class="stat-title">' . esc($title) . '</span>'
          . '<h3 class="stat-value">' . esc((string) $value) . '</h3>'
          . '<small>' . esc($hindi) . '</small>' . $extra . '</div>'
          . '<div class="stat-icon ' . esc($color) . '"><i class="bi ' . esc($icon) . '"></i></div>'
          . '</div>';

    $inner = $link !== null
        ? '<a href="' . esc($link) . '" class="dashboard-card-link">' . $body . '</a>'
        : $body;

    return '<div class="col-xl-3 col-md-6">' . $inner . '</div>';
};

$backUrl = site_url($isFamily ? 'super-admin/district-report-family-wise' : 'super-admin/district-report-member-wise')
         . '?v=' . urlencode($version);
?>

<div class="dashboard-heading">
    <div>
        <h2>District <?= esc($district_name) ?> Dashboard</h2>
        <p><?= $isFamily ? 'Family wise' : 'Member wise' ?></p>
    </div>

    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary btn-sm" href="<?= esc($backUrl) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="dashboard-section section-blue">
    <h4 class="dashboard-section-title">Overview</h4>

    <div class="row g-4">
        <?= $card(
            'Department Wise Count',
            'विभाग वार गणना',
            $stats['department_count'],
            $url('super-admin/district-department-list'),
            'bi-building',
            'primary'
        ) ?>

        <?= $card(
            'Scheme Wise Count',
            'योजनावार गणना',
            $stats['scheme_count'],
            $isFamily ? null : $url('super-admin/district-scheme-list'),
            'bi-list-check',
            'warning'
        ) ?>

        <?= $card(
            'Zonal Committee',
            'आंचलिक समिति',
            $stats['zonal_committee_count'],
            // Old: Cm/zonal_committee_list_distwise (page not part of this conversion). Add the route and enable the link.
            null,
            'bi-diagram-3',
            'info'
        ) ?>
    </div>
</div>

<div class="dashboard-section section-teal mt-4">
    <h4 class="dashboard-section-title">Statistics</h4>

    <div class="row g-4">
        <?= $card(
            'Total eligible families',
            'कुल पात्र परिवार',
            $stats['eligible_families'],
            null,
            'bi-people',
            'primary',
            '<div class="mt-2"><span class="stat-subtitle">Total members / कुल पात्र सदस्य:</span> <strong>'
                . esc((string) $stats['eligible_members']) . '</strong></div>'
        ) ?>

        <?= $card('Total families surveyed', 'सर्वेक्षण किए गए कुल परिवार', $stats['citizens_profiled'], null, 'bi-clipboard-check', 'success') ?>

        <?= $card(
            'Total members surveyed (forwarded to department)',
            'सर्वेक्षण किए गए कुल सदस्य (विभाग को अग्रेषित)',
            $stats['application_received'],
            null,
            'bi-person-check',
            'info'
        ) ?>

        <?= $card('Total applications in-progress', 'कुल प्राप्त आवेदन (प्रगति में)', $stats['application_inprogress'], null, 'bi-hourglass-split', 'warning') ?>

        <?= $card(
            $isFamily ? 'Total applications sanction/approved' : 'Total applications approved',
            $isFamily ? 'कुल आवेदन स्वीकृत/अनुमोदित' : 'कुल आवेदन अनुमोदित',
            $stats['application_sanction'],
            null,
            'bi-patch-check',
            'success'
        ) ?>

        <?= $card(
            'Total applications rejected',
            'कुल आवेदन खारिज',
            $stats['application_rejected'],
            $url('super-admin/district-rejected-list'),
            'bi-x-circle',
            'danger'
        ) ?>
    </div>
</div>

<?= $this->endSection() ?>