<?= $this->extend('layouts/dashboard') ?>

<?= $this->section('content') ?>

<?php
/** Link to another department page (keeps department and version). */
$url = static fn(string $path): string => site_url($path) . '?' . http_build_query([
    'de' => $department_id,
    'v'  => $version,
]);

/** Link to the list behind a count of the department report. */
$list = static fn(string $metric): string => $count_url . '?' . http_build_query([
    'de'     => $department_id,
    'metric' => $metric,
    'src'    => 'dept',
    'f_type' => 2,
    'v'      => $version,
]);

/** One card. $link null = plain card. A count of 0 is never a link. */
$card = static function (string $title, string $hindi, int|string $value, ?string $link, string $icon, string $color): string {
    $body = '<div class="stat-card navigation-card"><div>'
          . '<span class="stat-title">' . esc($title) . '</span>'
          . '<h3 class="stat-value">' . esc((string) $value) . '</h3>'
          . '<small>' . esc($hindi) . '</small></div>'
          . '<div class="stat-icon ' . esc($color) . '"><i class="bi ' . esc($icon) . '"></i></div></div>';

    $inner = ($link !== null && (int) $value > 0)
        ? '<a href="' . esc($link) . '" class="dashboard-card-link">' . $body . '</a>'
        : $body;

    return '<div class="col-xl-3 col-md-6">' . $inner . '</div>';
};
?>

<div class="dashboard-heading">
    <div>
        <h2><?= esc($department_name) ?> Dashboard</h2>
    </div>

    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary btn-sm"
            href="<?= site_url('super-admin/department-wise-report?v=' . esc($version, 'url')) ?>">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>
</div>

<div class="dashboard-section section-blue">
    <h4 class="dashboard-section-title">Overview</h4>

    <div class="row g-4">
        <?= $card('Scheme Wise Count', 'योजनावार गणना', $stats['scheme_count'], $url('super-admin/department-scheme-report'), 'bi-list-check', 'info') ?>
        <?= $card('Scheme Wise Count Districtwise', 'योजनावार गणना जिलेवार', $stats['scheme_count'], $url('super-admin/department-scheme-list'), 'bi-diagram-3', 'info') ?>
        <?= $card('District Wise Count', 'जिलेवार गणना', 22, $url('super-admin/department-district-list'), 'bi-geo-alt', 'primary') ?>
    </div>
</div>

<div class="dashboard-section section-teal mt-4">
    <h4 class="dashboard-section-title">Applications</h4>

    <div class="row g-4">
        <?= $card(
            'Total members surveyed (forwarded to department)',
            'सर्वेक्षण किए गए कुल सदस्य (विभाग को अग्रेषित)',
            $stats['application_received'],
            $list('applicationreceived'),
            'bi-person-check',
            'info'
        ) ?>

        <?= $card(
            'Total scheme applications unattended',
            'कुल योजना आवेदन अनअटेंडेड',
            $stats['application_received_unattened'],
            $list('UnattendedAppli'),
            'bi-person-dash',
            'warning'
        ) ?>

        <?= $card(
            'Total applications in-progress',
            'कुल प्राप्त आवेदन (प्रगति में)',
            $stats['application_inprogress'],
            $list('applicationinprogress'),
            'bi-hourglass-split',
            'warning'
        ) ?>

        <?= $card(
            'Total applications sanction/approved',
            'कुल आवेदन स्वीकृत/अनुमोदित',
            $stats['application_sanction'],
            $list('ApplicationsSanction'),
            'bi-patch-check',
            'success'
        ) ?>

        <?= $card(
            'Total applications rejected by department',
            'कुल आवेदन खारिज (विभाग द्वारा)',
            $stats['application_rejected'],
            $list('applicationinrejected'),
            'bi-x-circle',
            'danger'
        ) ?>
        <?= $card(
            'Total applications not interested',
            'कुल आवेदन नॉट इंटरेस्टेड',
            $stats['application_not_interested'],
            $list('applicationinnotinterested'),
            'bi-x-circle',
            'danger'
        ) ?>

         <?= $card(
            'Total applications rejected by bank',
            'कुल आवेदन खारिज (बैंक द्वारा)',
            $stats['application_rejected_by_bank'],
            $list('applicationinrejectedbybank'),
            'bi-x-circle',
            'danger'
        ) ?>

        <?php if ($department_id === '13'): ?>
            <?= $card(
                'Total private employment application approved',
                'कुल निजी रोजगार आवेदन',
                $stats['application_private_employeement'],
                null,
                'bi-briefcase',
                'primary'
            ) ?>
        <?php endif; ?>
    </div>
</div>

<?= $this->endSection() ?>