<?php
/**
 * Administration → Channels: every connected Twitch channel in a period.
 * Totals across channels (with the change against the period before), the
 * days of the period for all channels together, the channels ranked by
 * viewers and by time live, and the table of channels with each one's
 * trend; a channel opens its detail (Channels → one channel).
 *
 * @var int $days @var list<array> $channels @var array $totals @var ?array $before @var array $daily
 */
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$s     = $daily['series'];
$b     = static fn (string $key): ?float => $before === null || !ChannelStats::comparable($key, $days) ? null : (float) $before[$key];
$open  = static fn (int $id): string => url('/admin/channels/view?id=' . $id . '&days=' . $days);
$live  = array_values(array_filter($channels, static fn (array $c): bool => $c['is_live']));
$byAvg = array_values(array_filter($channels, static fn (array $c): bool => $c['avg_viewers'] > 0));
usort($byAvg, static fn (array $x, array $y): int => $y['avg_viewers'] <=> $x['avg_viewers']);
$byHrs = array_values(array_filter($channels, static fn (array $c): bool => $c['hours'] > 0));
usort($byHrs, static fn (array $x, array $y): int => $y['hours'] <=> $x['hours']);
$maxAvg = max([1, ...array_column($channels, 'avg_viewers')]);
?>
<?= View::partial('partials/stats_nav', ['active' => 'channels', 'days' => $days]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1><?= e($L('title')) ?></h1>
        <p class="muted small stats-status">
            <?= e(sprintf($L('channels_summary'), StatsView::num($totals['channels']), StatsView::num($totals['active']))) ?>
            <?php if ($live !== []): ?> · <span class="badge danger live-dot"><?= e(sprintf($L('live_count'), count($live))) ?></span><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <?php if ($channels !== []): ?>
            <label class="visually-hidden" for="channel-switch"><?= e($L('switch_channel')) ?></label>
            <select id="channel-switch" data-channel-switch>
                <option value=""><?= e($L('open_channel')) ?></option>
                <?php foreach ($channels as $c): ?>
                    <option value="<?= e($open($c['user_id'])) ?>"><?= e(($c['is_live'] ? '● ' : '') . $c['name'] . ' (' . $c['twitch_login'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => url('/admin/channels?days=' . $d)]) ?>
    </div>
</div>

<?php if ($live !== []): ?>
<section class="live-strip" aria-label="<?= e($L('live_now')) ?>">
    <?php foreach ($live as $c): ?>
        <a class="live-chip" href="<?= e($open($c['user_id'])) ?>">
            <span class="live-pulse" aria-hidden="true"></span>
            <strong><?= e($c['name']) ?></strong>
            <small class="muted"><?= e($c['category'] !== '' ? $c['category'] : $c['twitch_login']) ?><?= $c['live_since'] ? ' · ' . e(StatsView::duration(time() - strtotime($c['live_since']))) : '' ?></small>
        </a>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<h2 class="section-title"><?= e($L('all_channels_period')) ?></h2>
<section class="kpis">
    <?= StatsView::kpi($L('hours_live'), $totals['hours'], $b('hours'), 'hours', $s['hours'], $L('hours_live_hint'), sprintf($L('lives_count'), StatsView::num($totals['broadcasts']))) ?>
    <?= StatsView::kpi($L('viewer_hours'), $totals['viewer_hours'], $b('viewer_hours'), 'hours', $s['viewer_hours'], $L('viewer_hours_hint')) ?>
    <?= StatsView::kpi($L('avg_viewers_sum'), $totals['avg_viewers'], $b('avg_viewers'), 'dec', [], $L('avg_viewers_sum_hint')) ?>
    <?= StatsView::kpi($L('chatters'), $totals['chatters'], $b('chatters'), 'int', $s['chatters'], $L('chatters_hint')) ?>
    <?= StatsView::kpi($L('messages'), $totals['messages'], $b('messages'), 'int', $s['messages']) ?>
    <?= StatsView::kpi($L('follows'), $totals['follows'], $b('follows'), 'int', $s['follows'], $L('follows_hint')) ?>
    <?= StatsView::kpi($L('subs'), $totals['subs'] + $totals['gifted'], $b('subs') === null ? null : (float) ($before['subs'] + $before['gifted']), 'int', array_map(static fn ($x, $y) => $x + $y, $s['subs'], $s['gifted']), $L('subs_hint')) ?>
    <?= StatsView::kpi($L('bits'), $totals['bits'], $b('bits'), 'int', $s['bits']) ?>
    <?= StatsView::kpi($L('giveaways'), $totals['giveaways'], $b('giveaways'), 'int', [], '', sprintf($L('winners_count'), StatsView::num($totals['winners']))) ?>
</section>
<?php if ($days > ChannelStats::EVENTS_DAYS): ?>
    <p class="muted small stats-note"><?= e(sprintf($L('events_kept'), ChannelStats::EVENTS_DAYS)) ?></p>
<?php endif; ?>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('over_time_all')) ?></h2></div>
    <?= StatsView::chart([
        'kind' => 'date', 'labels' => $daily['days'], 'height' => 260,
        'views' => [
            ['name' => $L('view_watched'), 'series' => [
                StatsView::series($L('viewer_hours'), $s['viewer_hours'], ['type' => 'bar', 'color' => 'ink', 'format' => 'hours']),
                StatsView::series($L('hours_live'), $s['hours'], ['axis' => 'right', 'color' => 'purple', 'format' => 'hours']),
            ]],
            ['name' => $L('view_chat'), 'series' => [
                StatsView::series($L('chatters'), $s['chatters'], ['type' => 'bar', 'color' => 'soft', 'total' => 'max']),
                StatsView::series($L('messages'), $s['messages'], ['axis' => 'right', 'color' => 'ink']),
            ]],
            ['name' => $L('view_growth'), 'series' => [
                StatsView::series($L('new_people_short'), $s['new_chatters'], ['type' => 'bar', 'color' => 'ok']),
                StatsView::series($L('follows'), $s['follows'], ['axis' => 'right', 'color' => 'purple']),
            ]],
            ['name' => $L('view_support'), 'series' => [
                StatsView::series($L('subs_own'), $s['subs'], ['type' => 'bar', 'color' => 'ink', 'stack' => 'subs']),
                StatsView::series($L('gifted'), $s['gifted'], ['type' => 'bar', 'color' => 'purple', 'stack' => 'subs']),
                StatsView::series($L('bits'), $s['bits'], ['axis' => 'right', 'color' => 'warn']),
            ]],
        ],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('rank_viewers')) ?></h2></div>
        <?php if ($byAvg === []): ?>
            <p class="empty"><?= e($L('no_lives')) ?></p>
        <?php else: ?>
            <ul class="bar-list rank">
                <?php foreach (array_slice($byAvg, 0, 12) as $c): ?>
                    <li><a href="<?= e($open($c['user_id'])) ?>"><?= e($c['name']) ?></a><?= StatsView::bar($c['avg_viewers'], $byAvg[0]['avg_viewers'], StatsView::num($c['avg_viewers'], 'dec') . ' · ' . sprintf($L('peak_short'), StatsView::num($c['peak']))) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('rank_hours')) ?></h2></div>
        <?php if ($byHrs === []): ?>
            <p class="empty"><?= e($L('no_lives')) ?></p>
        <?php else: ?>
            <ul class="bar-list rank">
                <?php foreach (array_slice($byHrs, 0, 12) as $c): ?>
                    <li><a href="<?= e($open($c['user_id'])) ?>"><?= e($c['name']) ?></a><?= StatsView::bar($c['hours'], $byHrs[0]['hours'], StatsView::num($c['hours'], 'hours') . ' · ' . sprintf($L('lives_count'), StatsView::num($c['broadcasts'])), 'purple') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head">
        <h2><?= e($L('channels')) ?> (<?= count($channels) ?>)</h2>
        <small class="muted"><?= e($L('channels_hint')) ?></small>
    </div>
    <?php if ($channels === []): ?>
        <p class="empty"><?= e($L('no_channels')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="admin_channels">
                <thead><tr>
                    <th data-col="channel"><?= e($L('channel')) ?></th>
                    <th data-col="trend"><?= e($L('trend')) ?></th>
                    <th data-col="avg"><?= e($L('avg_viewers')) ?></th>
                    <th data-col="peak" class="num"><?= e($L('peak')) ?></th>
                    <th data-col="hours" class="num"><?= e($L('hours_live')) ?></th>
                    <th data-col="lives" class="num"><?= e($L('lives')) ?></th>
                    <th data-col="watched" class="num"><?= e($L('viewer_hours')) ?></th>
                    <th data-col="people" class="num"><?= e($L('chatters')) ?></th>
                    <th data-col="rate" class="num"><?= e($L('per_hour_short')) ?></th>
                    <th data-col="follows" class="num"><?= e($L('follows')) ?></th>
                    <th data-col="subs" class="num"><?= e($L('subs')) ?></th>
                    <th data-col="bits" class="num"><?= e($L('bits')) ?></th>
                    <th data-col="raids" class="num"><?= e($L('raids')) ?></th>
                    <th data-col="giveaways" class="num"><?= e($L('giveaways')) ?></th>
                    <th data-col="last"><?= e($L('last_live_col')) ?></th>
                    <th data-col="bot"><?= e(__('ui.nav.chat_bot')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($channels as $c):
                    $was  = $before === null ? null : ($before['by_user'][$c['user_id']] ?? null);
                    $idle = $c['broadcasts'] === 0;
                    $n    = static fn (int|float $v, string $f = 'int'): string => $idle && (float) $v === 0.0 ? '—' : e(StatsView::num($v, $f)); ?>
                    <tr class="<?= $idle ? 'row-idle' : '' ?>">
                        <td data-col="channel" data-card-title data-sort="<?= e(mb_strtolower($c['name'])) ?>">
                            <a href="<?= e($open($c['user_id'])) ?>"><strong><?= e($c['name']) ?></strong></a>
                            <?php if ($c['is_live']): ?><span class="badge danger live-dot"><?= e($L('live_now')) ?></span><?php endif; ?>
                            <small class="muted block"><?= e($c['twitch_login']) ?></small>
                        </td>
                        <td data-col="trend" class="trend-cell"><?= StatsView::spark(StatsView::streamDays($daily['by_channel'][$c['user_id']]['avg_viewers'] ?? []), 'spark small') ?></td>
                        <td data-col="avg" data-sort="<?= e((string) $c['avg_viewers']) ?>">
                            <?php if ($idle): ?>—<?php else: ?>
                                <?= StatsView::bar($c['avg_viewers'], $maxAvg, StatsView::num($c['avg_viewers'], 'dec')) ?>
                                <?= $was !== null && ChannelStats::comparable('avg_viewers', $days) ? StatsView::delta($c['avg_viewers'], (float) $was['avg_viewers']) : '' ?>
                            <?php endif; ?>
                        </td>
                        <td data-col="peak" class="num"><?= $n($c['peak']) ?></td>
                        <td data-col="hours" class="num" data-sort="<?= e((string) $c['hours']) ?>"><?= $n($c['hours'], 'hours') ?></td>
                        <td data-col="lives" class="num"><?= $n($c['broadcasts']) ?></td>
                        <td data-col="watched" class="num" data-sort="<?= e((string) $c['viewer_hours']) ?>"><?= $n($c['viewer_hours'], 'hours') ?></td>
                        <td data-col="people" class="num"><?= $n($c['chatters']) ?></td>
                        <td data-col="rate" class="num" data-sort="<?= e((string) $c['per_hour']) ?>"><?= $n($c['per_hour'], 'dec') ?></td>
                        <td data-col="follows" class="num"><?= $n($c['follows']) ?></td>
                        <td data-col="subs" class="num" data-sort="<?= $c['subs'] + $c['gifted'] ?>"><?= $n($c['subs'] + $c['gifted']) ?></td>
                        <td data-col="bits" class="num"><?= $n($c['bits']) ?></td>
                        <td data-col="raids" class="num"><?= $n($c['raids']) ?></td>
                        <td data-col="giveaways" class="num"><?= $n($c['giveaways']) ?></td>
                        <td data-col="last" class="nowrap" data-sort="<?= e(sort_key($c['last_live'])) ?>"><?= e($c['last_live'] ? fmt_date($c['last_live']) : '—') ?></td>
                        <td data-col="bot" class="cell-last"><?= $c['bot_on'] ? '<span class="badge ok">' . e($L('bot_on')) . '</span>' : '<span class="badge off">' . e($L('bot_off')) . '</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
