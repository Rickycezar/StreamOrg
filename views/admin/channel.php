<?php
/**
 * Administration → Channels → one channel: the channel switcher (with the
 * previous and next channel), the period, the channel's status and its
 * statistics (partials/channel_stats).
 *
 * @var int $days @var array $channel @var ?array $prev @var list<array> $switcher @var array $stats
 */
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$here  = static fn (int $id, int $d): string => url('/admin/channels/view?id=' . $id . '&days=' . $d);
$ids   = array_column($switcher, 'user_id');
$pos   = array_search($channel['user_id'], $ids, true);
$prevC = $pos !== false && $pos > 0 ? $switcher[$pos - 1] : null;
$nextC = $pos !== false && $pos < count($switcher) - 1 ? $switcher[$pos + 1] : null;
?>
<?= View::partial('partials/stats_nav', ['active' => 'channels', 'days' => $days]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e(url('/admin/channels?days=' . $days)) ?>">← <?= e($L('all_channels')) ?></a>
        <h1>
            <?= e($channel['name']) ?>
            <?php if ($channel['is_live']): ?><span class="badge danger live-dot"><?= e($L('live_now')) ?></span><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <a href="https://www.twitch.tv/<?= e(rawurlencode($channel['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e($channel['twitch_login']) ?></a>
            <?php if ($channel['is_live'] && $channel['category'] !== ''): ?> · <?= e(sprintf($L('playing'), $channel['category'])) ?><?php endif; ?>
            <?php if (!$channel['is_live'] && $channel['last_live']): ?> · <?= e(sprintf($L('last_live'), fmt_datetime($channel['last_live']))) ?><?php endif; ?>
            <?php if ($channel['followers'] !== null): ?> · <?= e(sprintf($L('followers_total'), StatsView::num($channel['followers']))) ?><?php endif; ?>
            · <?= $channel['bot_on'] ? '<span class="badge ok">' . e($L('bot_on')) . '</span>' : '<span class="badge off">' . e($L('bot_off')) . '</span>' ?>
        </p>
        <p class="stats-links">
            <a class="btn small" href="<?= e(url('/admin/channels/audience?id=' . $channel['user_id'] . '&days=' . $days)) ?>"><?= e(__('ui.audience.whole_audience')) ?></a>
            <a class="btn small" href="<?= e(url('/admin/categories?channel=' . $channel['user_id'] . '&days=' . $days)) ?>"><?= e(__('ui.categories.growth_link')) ?></a>
            <a class="btn small" href="<?= e(url('/admin/channels/followers?id=' . $channel['user_id'])) ?>"><?= e(__('ui.followers.link')) ?></a>
        </p>
    </div>

    <div class="stats-controls">
        <div class="channel-switch">
            <?php if ($prevC !== null): ?>
                <a class="btn small" href="<?= e($here($prevC['user_id'], $days)) ?>" title="<?= e($prevC['name']) ?>" aria-label="<?= e($L('previous_channel')) ?>">‹</a>
            <?php endif; ?>
            <label class="visually-hidden" for="channel-switch"><?= e($L('switch_channel')) ?></label>
            <select id="channel-switch" data-channel-switch>
                <?php foreach ($switcher as $sw): ?>
                    <option value="<?= e($here($sw['user_id'], $days)) ?>" <?= $sw['user_id'] === $channel['user_id'] ? 'selected' : '' ?>>
                        <?= e(($sw['is_live'] ? '● ' : '') . $sw['name'] . ' (' . $sw['twitch_login'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($nextC !== null): ?>
                <a class="btn small" href="<?= e($here($nextC['user_id'], $days)) ?>" title="<?= e($nextC['name']) ?>" aria-label="<?= e($L('next_channel')) ?>">›</a>
            <?php endif; ?>
        </div>
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $here($channel['user_id'], $d)]) ?>
    </div>
</div>

<?= View::partial('partials/channel_stats', $stats) ?>
