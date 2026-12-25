<?php
/**
 * The period choice of the statistics screens (7, 30, 90 days, a year),
 * as segmented links, with the period it is compared with as a hint.
 *
 * @var int $days @var callable $link fn (int $days): string @var ?list<int> $periods (ChannelStats::PERIODS by default)
 */
?>
<nav class="segmented" aria-label="<?= e(__('ui.channel_stats.period')) ?>" title="<?= e(sprintf(__('ui.channel_stats.compared_with'), $days)) ?>">
    <?php foreach ($periods ?? ChannelStats::PERIODS as $d): ?>
        <a href="<?= e($link($d)) ?>" class="<?= $d === $days ? 'active' : '' ?>" <?= $d === $days ? 'aria-current="page"' : '' ?>><?= e(__('ui.channel_stats.period_' . $d)) ?></a>
    <?php endforeach; ?>
</nav>
