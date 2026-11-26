<?php
/**
 * Shared table of the family wise and member wise district reports (REPLACES the old partial).
 *
 * Expects:
 *   $columns  list of [label, key, link]
 *               link = null   plain number
 *               link = 1|2|3  old "pending" link  (view-pending-list?type=N)
 *               link = true   open the list behind this count  (view-pending-list?metric=<key>)
 *   $rows     rows from SuperAdminModel (last row = Total)
 *   $version  "1", "2" or "1,2"
 *   $urls     ['district' => district dashboard url, 'pending' => view-pending-list url]
 *   $fType    1 = family wise, 2 = member wise
 *   $extra    (optional) more query parameters for the links, e.g. ['mela_phase' => '6_ssa']
 *
 * A count of 0 is never a link. The Total row links to all districts (empty dist_id).
 */
$extra = array_filter((array) ($extra ?? []), static fn($v): bool => $v !== '' && $v !== null);
?>
<div class="table-responsive table-static-header">
    <table class="table table-bordered table-hover align-middle text-center mt-1" id="table1">

        <thead class="bg-info text-white text-center">
            <tr class="bg-info">
                <th class="text-white text-center">Sr. No</th>
                <th class="text-white text-center">District</th>
                <?php foreach ($columns as [$label]): ?>
                    <th class="text-white text-center"><?= esc($label) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>

        <tbody>
            <?php if (count($rows) < 2): ?>
                <tr>
                    <td colspan="<?= count($columns) + 2 ?>" class="text-center text-muted py-4">
                        No data found.
                    </td>
                </tr>
            <?php else: ?>

                <?php $sr = 1; ?>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $id      = (string) ($row['id'] ?? '');
                    $isTotal = ($row['District'] ?? '') === 'Total';
                    ?>
                    <tr class="<?= $isTotal ? 'fw-bold table-light' : '' ?>">

                        <td><?= $isTotal ? '' : $sr++ ?></td>

                        <td>
                            <?php if ($id !== '' && ! empty($urls['district'])): ?>
                                <a href="<?= $urls['district'] . '?' . http_build_query(['dcode' => $id, 'v' => $version, 'f_type' => $fType]) ?>">
                                    <?= esc($row['District']) ?>
                                </a>
                            <?php else: ?>
                                <?= esc($row['District']) ?>
                            <?php endif; ?>
                        </td>

                        <?php foreach ($columns as [$label, $key, $link]): ?>
                            <?php $value = $row[$key] ?? null; ?>
                            <td>
                                <?php if ($value === null): ?>
                                    <span class="text-muted">&mdash;</span>

                                <?php elseif ($link !== null && $link !== false && (int) $value > 0): ?>
                                    <?php
                                    $query = ['dist_id' => $id, 'f_type' => $fType, 'v' => $version] + $extra;

                                    if (is_int($link)) {
                                        $query['type'] = $link;      // old pending links 1 / 2 / 3
                                    } else {
                                        $query['metric'] = $key;     // the count itself
                                    }
                                    ?>
                                    <a href="<?= $urls['pending'] . '?' . http_build_query($query) ?>">
                                        <?= esc((string) $value) ?>
                                    </a>

                                <?php else: ?>
                                    <?= esc((string) $value) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>

                    </tr>
                <?php endforeach; ?>

            <?php endif; ?>
        </tbody>

    </table>
</div>