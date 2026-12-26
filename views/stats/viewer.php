<?php
/**
 * One viewer in this channel only: when they were first and last in its
 * chat, the lives they were in out of the channel's, time, messages, day by
 * day, when they come, the categories they stay for, what they did in the
 * channel and its giveaways they entered. Nothing about other channels.
 *
 * @var int $days @var array $viewer @var ?array $row @var array $daily @var list<array> $categories @var list<array> $lives
 * @var array $heat @var list<array> $events @var list<array> $giveaways @var StatsLinks $links @var list<array> $channels @var int $channel
 */
$A     = static fn (string $key): string => __('ui.audience.' . $key);
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$r     = $row ?? ['lives' => 0, 'channel_lives' => 0, 'watch_hours' => 0.0, 'messages' => 0, 'per_hour' => 0.0, 'subs' => 0, 'gifted' => 0, 'bits' => 0, 'entered' => 0, 'won' => 0, 'followed_at' => null, 'raids' => 0];
$hours = array_fill(0, count($daily['days']), 0.0);

foreach ($daily['hours'] as $values) {
    $hours = array_map(static fn ($x, $y) => $x + $y, $hours, $values);
}

$maxC = max([1, ...array_column($categories, 'watch_hours')]);
?>
<?= View::partial('stats/_nav', ['active' => 'audience', 'days' => $days, 'links' => $links, 'channels' => $channels, 'current' => $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e($links->audience($channel, $days)) ?>">← <?= e(__('ui.audience.title')) ?></a>
        <h1>
            <?= e($viewer['name']) ?>
            <?php if ($r['followed_at']): ?><span class="badge ok" title="<?= e(fmt_datetime((string) $r['followed_at'])) ?>"><?= e($A('followed')) ?></span><?php endif; ?>
            <?php if ($r['raids'] > 0): ?><span class="badge info"><?= e(sprintf($A('raided_n'), $r['raids'])) ?></span><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <a href="https://www.twitch.tv/<?= e(rawurlencode($viewer['login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e($viewer['login']) ?></a>
            <?php if ($viewer['first_seen']): ?> · <?= e(sprintf(__('ui.stats.in_your_chat'), fmt_date((string) $viewer['first_seen']), fmt_datetime((string) $viewer['last_seen']))) ?><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $links->viewer($viewer['id'], $d)]) ?>
    </div>
</div>

<section class="kpis">
    <?= StatsView::kpi($L('lives'), $r['lives'], null, 'int', [], '', sprintf(__('ui.stats.of_lives'), StatsView::num($r['channel_lives']), StatsView::num(StatsView::share($r['lives'], max(1, $r['channel_lives'])), 'pct'))) ?>
    <?= StatsView::kpi($A('time_in_chat'), $r['watch_hours'], null, 'hours', $hours) ?>
    <?= StatsView::kpi($L('messages'), $r['messages'], null, 'int', $daily['messages'], '', $r['watch_hours'] > 0 ? sprintf($L('per_hour'), StatsView::num($r['per_hour'], 'dec')) : '') ?>
    <?= StatsView::kpi($L('support'), $r['subs'] + $r['gifted'], null, 'int', [], $A('support_hint'), StatsView::support($r)) ?>
    <?= StatsView::kpi($A('giveaways'), $r['entered'], null, 'int', [], '', sprintf($A('won_n'), $r['won'])) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('over_time')) ?></h2></div>
    <?php if (array_sum($hours) <= 0): ?>
        <p class="empty"><?= e(__('ui.stats.no_presence')) ?></p>
    <?php else: ?>
        <?= StatsView::chart([
            'kind' => 'date', 'labels' => $daily['days'], 'height' => 240,
            'views' => [
                ['name' => $A('time_in_chat'), 'series' => [StatsView::series($A('time_in_chat'), $hours, ['type' => 'bar', 'color' => 'ink', 'format' => 'hours'])]],
                ['name' => $L('messages'), 'series' => [StatsView::series($L('messages'), $daily['messages'], ['type' => 'bar', 'color' => 'soft'])]],
            ],
        ]) ?>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('when_in_chat')) ?></h2></div>
        <?= StatsView::heatmap($heat, 'ui.audience.heat_cell', 'ui.stats.no_presence') ?>
    </section>
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('categories')) ?></h2></div>
        <?php if ($categories === []): ?>
            <p class="empty small"><?= e(__('ui.stats.no_presence')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach (array_slice($categories, 0, 12) as $cat): ?>
                    <li><span><a href="<?= e($links->category($cat['category_id'], $days)) ?>"><?= e($cat['category'] ?: '—') ?></a>
                        <small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num($cat['lives']))) ?></small></span>
                        <?= StatsView::bar($cat['watch_hours'], $maxC, StatsView::num($cat['watch_hours'], 'hours')) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($A('lives_title')) ?></h2><small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num(count($lives)))) ?></small></div>
    <?php if ($lives === []): ?>
        <p class="empty"><?= e(__('ui.stats.no_presence')) ?></p>
    <?php else: ?>
        <div class="table-wrap stats-scroll">
            <table class="stats-table" data-sortable data-table="stats_viewer_lives">
                <thead><tr>
                    <th data-col="when"><?= e($L('date')) ?></th>
                    <th data-col="title"><?= e($L('title_col')) ?></th>
                    <th data-col="stay"><?= e($A('stayed')) ?></th>
                    <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                    <th data-col="arrived"><?= e($A('arrived')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($lives as $lv): ?>
                    <tr>
                        <td data-col="when" class="nowrap" data-sort="<?= e(sort_key($lv['started_at'])) ?>"><?= e(fmt_datetime($lv['started_at'])) ?></td>
                        <td data-col="title" data-card-title><?= e(mb_strimwidth($lv['title'], 0, 80, '…')) ?><?php if ($lv['categories'] !== ''): ?><br><small class="muted"><?= e($lv['categories']) ?></small><?php endif; ?></td>
                        <td data-col="stay" data-sort="<?= $lv['watch'] ?>"><?= StatsView::bar($lv['watch'], max(1, $lv['seconds']), StatsView::duration($lv['watch']) . ' / ' . StatsView::duration($lv['seconds'])) ?></td>
                        <td data-col="messages" class="num"><?= e(StatsView::num($lv['messages'])) ?></td>
                        <td data-col="arrived" class="nowrap cell-last" data-sort="<?= e(sort_key($lv['arrived'])) ?>"><?= e(StatsView::duration(max(0, strtotime($lv['arrived']) - strtotime($lv['started_at'])))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('activity')) ?></h2><small class="muted"><?= e(sprintf($A('events_kept'), ChannelStats::EVENTS_DAYS)) ?></small></div>
        <?php if ($events === []): ?>
            <p class="empty small"><?= e($A('no_activity')) ?></p>
        <?php else: ?>
            <ul class="plain-list stats-events stats-scroll is-short">
                <?php foreach ($events as $ev): ?>
                    <li>
                        <span class="badge"><?= e($A('ev_' . $ev['type'])) ?></span>
                        <?php if ($ev['amount'] !== null && $ev['amount'] > 0): ?><strong><?= e(StatsView::num($ev['amount'])) ?></strong><?php endif; ?>
                        <small class="muted"><?= e(fmt_datetime($ev['at'])) ?></small>
                        <?php if ($ev['message'] !== ''): ?><br><small class="muted">“<?= e(mb_strimwidth($ev['message'], 0, 120, '…')) ?>”</small><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('giveaways_title')) ?></h2><small class="muted"><?= e($A('all_time')) ?></small></div>
        <?php if ($giveaways === []): ?>
            <p class="empty small"><?= e(__('ui.stats.no_giveaways')) ?></p>
        <?php else: ?>
            <ul class="plain-list stats-events stats-scroll is-short">
                <?php foreach ($giveaways as $g): ?>
                    <li><?= e($g['title']) ?> <small class="muted"><?= e(fmt_datetime($g['at'], 'd/m/y')) ?></small>
                        <?= $g['won'] ? '<span class="badge ok">' . e($g['claimed'] ? $A('won_claimed') : $A('won')) . '</span>' : '<span class="muted small">' . e($A('entered')) . '</span>' ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
