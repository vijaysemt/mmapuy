<?php
/**
 * Page links.   File: app/Views/includes/pagination.php
 *
 * Expects: $page (current), $pages (last), $query (the current GET parameters without "page")
 * Use:     <?= view('includes/pagination', ['page' => $page, 'pages' => $pages, 'query' => $query]) ?>
 */
if ($pages < 2) {
    return;
}

$url = static fn(int $p): string => current_url() . '?' . http_build_query($query + ['page' => $p]);

// first, last and a window around the current page
$shown = array_unique(array_filter(
    array_merge([1, $pages], range(max(1, $page - 2), min($pages, $page + 2))),
    static fn(int $p): bool => $p >= 1 && $p <= $pages
));
sort($shown);
$previous = 0;
?>
<nav class="mt-3" aria-label="Pages">
    <ul class="pagination pagination-sm justify-content-center mb-0 flex-wrap">

        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= esc($url(max(1, $page - 1))) ?>">&laquo; Previous</a>
        </li>

        <?php foreach ($shown as $p): ?>
            <?php if ($p - $previous > 1): ?>
                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
            <?php endif; ?>

            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= esc($url($p)) ?>"><?= $p ?></a>
            </li>
            <?php $previous = $p; ?>
        <?php endforeach; ?>

        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= esc($url(min($pages, $page + 1))) ?>">Next &raquo;</a>
        </li>

    </ul>
</nav>