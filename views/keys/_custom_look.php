<?php
/**
 * A custom prize's picture: its uploaded image, or its icon on a soft
 * tile when it has none.
 *
 * @var ?string $image the image address @var ?string $icon an Icons name @var ?string $class extra classes
 */
$class = trim('cp-thumb ' . ($class ?? ''));
?>
<span class="<?= e($class) ?>"><?php if (!empty($image)): ?><img src="<?= e($image) ?>" alt="" loading="lazy"><?php else: ?><?= Icons::svg(CustomPrizes::iconOf($icon ?? null)) ?><?php endif; ?></span>
