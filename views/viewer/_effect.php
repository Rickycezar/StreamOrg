<?php
/**
 * An effect around a hero (see GameProfiles::effectCopies): each copy of
 * its animation placed from the hero's feet, at its size next to the
 * hero, with its tint; public.js runs its twinkle.
 *
 * @var array $effect GameProfiles::sprites()['effects'][id] @var ?array $hero the hero it surrounds, when known
 */
foreach (GameProfiles::effectCopies($effect, $hero) as [$x, $y, $delay, $scale]) {
    echo View::partial('viewer/_sprite', [
        'sprite' => ['feet' => [$effect['w'] / 2 - $x / $scale, $effect['h'] / 2 - $y / $scale], 'attacks' => []] + $effect,
        'side'   => null,
        'class'  => 'gp-spark',
        'style'  => '--ratio: ' . sprintf('%.4F', $scale / $effect['heroScale']) . ($effect['filter'] !== null ? '; filter: ' . e($effect['filter']) : ''),
        'attrs'  => $effect['twinkle'] !== null ? 'data-gp-twinkle="' . e((string) json_encode($effect['twinkle'])) . '" data-delay="' . (int) $delay . '"' : '',
    ]);
}
