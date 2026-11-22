<?php
/**
 * A hero in a square of a scene (GameProfiles::sceneSquare): the scene's
 * square cut as the background, the hero standing on its spot, sized to
 * the square (container units), with the effect around them when given.
 *
 * @var ?array $square @var ?array $hero GameProfiles::sprites() hero @var ?string $side
 * @var ?array $effect GameProfiles::sprites() effect @var string $label shown at the bottom (optional)
 */
$label ??= '';
if ($square === null) {
    return;
}
$style = GameProfiles::squareStyle($square);
?>
<div class="pp-square" style="<?= $style ?>">
    <span class="pp-feet">
        <?php if ($hero !== null): ?>
            <?= View::partial('viewer/_sprite', ['sprite' => $hero, 'side' => $side]) ?>
            <?php if (!empty($effect)): ?><span class="gp-effect"><?= View::partial('viewer/_effect', ['effect' => $effect, 'hero' => $hero]) ?></span><?php endif; ?>
        <?php endif; ?>
    </span>
    <?php if ($label !== ''): ?><span class="pp-square-label"><?= $label ?></span><?php endif; ?>
</div>
