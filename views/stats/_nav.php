<?php
/**
 * The channel statistics area's tabs (overview, audience, categories and,
 * for the streamer, StreamOrg's global numbers and who else has access) and, for someone with access to
 * more than one channel, the channel to look at.
 *
 * @var string $active @var int $days @var StatsLinks $links @var list<array> $channels @var int $current
 */
$tabs = [
    'overview'   => [$links->overview($current, $days), __('ui.stats.overview')],
    'audience'   => [$links->audience($current, $days), __('ui.audience.title')],
    'categories' => [$links->categories($days), __('ui.categories.title')],
];

if (!$links->isModerator() && Auth::check()) {
    $tabs['global'] = [url('/stats/global'), __('ui.global_stats.tab')];
    $tabs['access'] = [url('/stats/access'), __('ui.stats_access.title')];
}
?>
<div class="stats-area-head">
    <nav class="page-tabs stats-nav" aria-label="<?= e(__('ui.stats.title')) ?>">
        <?php foreach ($tabs as $key => [$href, $label]): ?>
            <a href="<?= e($href) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (count($channels) > 1): ?>
        <label class="visually-hidden" for="stats-channel"><?= e(__('ui.channel_stats.switch_channel')) ?></label>
        <select id="stats-channel" data-channel-switch>
            <?php foreach ($channels as $ch): ?>
                <option value="<?= e(url('/stats?' . http_build_query(array_filter(['days' => $days, 'channel' => $ch['own'] ? null : $ch['user_id']])))) ?>" <?= $ch['user_id'] === $current ? 'selected' : '' ?>>
                    <?= e($ch['name'] . ($ch['own'] ? ' · ' . __('ui.stats.yours') : ' · ' . __('ui.stats.moderator'))) ?>
                </option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
</div>
