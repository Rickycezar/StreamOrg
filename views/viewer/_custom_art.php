<?php
/**
 * A custom prize's picture in the frame a game's box art would use: its
 * image shown whole over a blurred copy of itself, or its icon on a soft
 * tile (see CustomPrizes::look).
 *
 * @var array{image:?string, icon:string} $look @var string $class the frame's class
 */
?>
<?php if ($look['image'] !== null): ?>
    <?= View::partial('viewer/_art', ['art' => ['url' => $look['image'], 'wide' => true], 'class' => $class]) ?>
<?php else: ?>
    <span class="<?= e($class) ?> is-custom-icon"><?= Icons::svg($look['icon']) ?></span>
<?php endif; ?>
