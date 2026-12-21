<?php
/**
 * The art at the top of a prize card. Games with art make the cover; only
 * when none has art do their letter placeholders stand in. One fills it;
 * two or three are cut diagonally into slices; past three, a "+N" badge
 * counts the rest. A custom prize brings its own picture or icon. The
 * channel the prize came from sits on top.
 *
 * @var list<array{game_id:int|string, title:string, custom?:array{image:?string, icon:string}}> $games
 * @var array<int, array{path:string, updated_at:string}> $art
 * @var callable(?array): ?string $urlOf
 * @var string $channel
 */
$titles = [];

foreach ($games as $g) {
    $titles[(int) $g['game_id']] ??= (string) $g['title'];
}

$covers = [];

foreach ($games as $g) {
    if (is_array($g['custom'] ?? null)) {
        $covers[] = $g['custom']['image'] !== null ? ['src' => $g['custom']['image']] : ['icon' => $g['custom']['icon']];
    }
}

foreach ($titles as $id => $title) {
    if (isset($art[$id])) {
        $covers[] = ['src' => $urlOf($art[$id])];
    }
}

if ($covers === []) {
    foreach ($titles as $title) {
        $covers[] = ['letter' => mb_strtoupper(mb_substr($title, 0, 1))];
    }
}

$shown = array_slice($covers, 0, 3);
$count = count($shown);
?>
<div class="vk-card-art<?= $count > 1 ? ' is-sliced' : '' ?>">
    <?php if ($covers === []): ?>
        <span class="vk-slice"><span class="vk-card-noart vk-noart-0">?</span></span>
    <?php endif; ?>
    <?php foreach ($shown as $i => $cover):
        $tilt  = 9;
        $left  = $i === 0 ? -10 : $i * 100 / $count + .6;
        $right = $i === $count - 1 ? 110 : ($i + 1) * 100 / $count - .6;
        $clip  = sprintf('polygon(%1$.2F%% 0, %2$.2F%% 0, %3$.2F%% 100%%, %4$.2F%% 100%%)', $left + $tilt / 2, $right + $tilt / 2, $right - $tilt / 2, $left - $tilt / 2); ?>
        <span class="vk-slice"<?php if ($count > 1): ?> style="clip-path: <?= $clip ?>; --vk-from: <?= sprintf('%.2F', max(0, $i * 100 / $count - $tilt)) ?>%; --vk-width: <?= sprintf('%.2F', 100 / $count + 2 * $tilt) ?>%"<?php endif; ?>>
            <?php if (isset($cover['src'])): ?>
                <img src="<?= e($cover['src']) ?>" alt="" loading="lazy">
            <?php elseif (isset($cover['icon'])): ?>
                <span class="vk-card-noart vk-card-icon"><?= Icons::svg($cover['icon']) ?></span>
            <?php else: ?>
                <span class="vk-card-noart vk-noart-<?= $i ?>"><?= e($cover['letter']) ?></span>
            <?php endif; ?>
        </span>
    <?php endforeach; ?>
    <?php if (count($covers) > 3): ?><span class="vk-card-more">+<?= count($covers) - 3 ?></span><?php endif; ?>
    <span class="vk-card-channel">@<?= e($channel) ?></span>
</div>
