<?php
/**
 * A channel's own statistics: its status and everything in
 * partials/channel_stats, for the streamer or a moderator they let in.
 * Only this channel's data reaches this page (StatsScope).
 *
 * @var int $days @var array $info @var array $stats @var StatsLinks $links @var list<array> $channels @var int $channel @var bool $mod
 */
$L = static fn (string $key): string => __('ui.channel_stats.' . $key);
?>
<?= View::partial('stats/_nav', ['active' => 'overview', 'days' => $days, 'links' => $links, 'channels' => $channels, 'current' => $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1>
            <?= e($info['name']) ?>
            <?php if ($info['is_live']): ?><span class="badge danger live-dot"><?= e($L('live_now')) ?></span><?php endif; ?>
            <?php if ($mod): ?><span class="badge info"><?= e(__('ui.stats.moderator')) ?></span><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <a href="https://www.twitch.tv/<?= e(rawurlencode($info['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e($info['twitch_login']) ?></a>
            <?php if ($info['is_live'] && $info['category'] !== ''): ?> · <?= e(sprintf($L('playing'), $info['category'])) ?><?php endif; ?>
            <?php if (!$info['is_live'] && $info['last_live']): ?> · <?= e(sprintf($L('last_live'), fmt_datetime($info['last_live']))) ?><?php endif; ?>
            <?php if ($info['followers'] !== null): ?> · <?= e(sprintf($L('followers_total'), StatsView::num($info['followers']))) ?><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $links->overview($channel, $d)]) ?>
    </div>
</div>

<?php if (!$info['bot_on']): ?>
    <p class="notice small"><?= e(__('ui.stats.bot_off_note')) ?></p>
<?php endif; ?>

<?= View::partial('partials/channel_stats', $stats) ?>
