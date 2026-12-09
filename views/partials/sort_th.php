<?php
/**
 * A column heading that orders a paged list on the server: a link to the
 * list ordered by $key, marked when it is the current order.
 *
 * @var string $key @var string $label @var string $sort @var callable $link (array $change): string @var ?string $class
 */
$on = $sort === $key;
?>
<th class="<?= e(trim(($class ?? '') . ($on ? ' sorted' : ''))) ?>"<?= $on ? ' aria-sort="descending"' : '' ?>>
    <a class="sort-link" href="<?= e($link(['sort' => $key, 'page' => null])) ?>"><?= e($label) ?><?= $on ? ' ▾' : '' ?></a>
</th>
