<?php
/**
 * One animated sprite of a game look (see GameProfiles::sprites): a frame
 * of its sheet, scaled by the --zoom of where it stands, its feet on the
 * bottom centre of the spot, looping its idle frames. The attack it plays
 * on demand is kept in data attributes for public.js.
 *
 * @var array $sprite @var ?string $side 'melee' or 'ranged': which attack it plays
 * @var string $class more classes (optional)
 * @var string $attrs more attributes, already escaped (optional) @var string $style more inline style, already escaped (optional)
 */
$attack = $side !== null ? ($sprite['attacks'][$side] ?? null) : null;
?>
<span class="gp-sprite<?= !empty($sprite['flip']) ? ' gp-flip' : '' ?><?= isset($class) && $class !== '' ? ' ' . e($class) : '' ?>" data-gp-sprite data-row="<?= (int) $sprite['row'] ?>" data-count="<?= (int) $sprite['count'] ?>"
      <?php if ($attack !== null): ?>data-attack-row="<?= (int) $attack['row'] ?>" data-attack-count="<?= (int) $attack['count'] ?>"<?php endif; ?>
      style="--sheet: url('<?= e($sprite['url']) ?>'); --fw: <?= (int) $sprite['w'] ?>; --fh: <?= (int) $sprite['h'] ?>; --sw: <?= (int) $sprite['sheet'][0] ?>; --sh: <?= (int) $sprite['sheet'][1] ?>; --row: <?= (int) $sprite['row'] ?>; --count: <?= (int) $sprite['count'] ?>; --ms: <?= (int) $sprite['ms'] ?>; --fx: <?= sprintf('%.1F', $sprite['feet'][0]) ?>; --fy: <?= sprintf('%.1F', $sprite['feet'][1]) ?><?= isset($style) ? '; ' . $style : '' ?>"<?= isset($attrs) ? ' ' . $attrs : '' ?>></span>
