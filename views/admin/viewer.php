<?php
/**
 * Administration → Viewers → one viewer: who they are, their participation
 * in each channel in the period (lives, time, messages, follows, support,
 * giveaways), day by day per channel, when they are in the chats, the
 * categories they follow, their lives, what they did and their giveaways.
 *
 * @var int $days @var array $viewer @var list<array> $channels @var array $daily @var list<array> $categories
 * @var list<array> $lives @var array $heat @var list<array> $events @var list<array> $giveaways
 */
$A      = static fn (string $key): string => __('ui.audience.' . $key);
$L      = static fn (string $key): string => __('ui.channel_stats.' . $key);
$sum    = static fn (string $key): float => (float) array_sum(array_column($channels, $key));
$active = array_values(array_filter($channels, static fn (array $c): bool => $c['lives'] > 0));
$watch  = $sum('watch_hours');
$main   = $active[0] ?? null;
$maxW   = max([1, ...array_column($channels, 'watch_hours')]);
$maxC   = max([1, ...array_column($categories, 'watch_hours')]);
$chan   = static fn (int $id): string => url('/admin/channels/view?id=' . $id . '&days=' . $days);
$here   = static fn (int $d): string => url('/admin/viewers/view?id=' . rawurlencode($viewer['id']) . '&days=' . $d);
$names  = array_column($channels, 'channel', 'user_id');
$colors = ['ink', 'soft', 'purple', 'ok', 'warn', 'danger'];
$stack  = [];
$hours  = $daily['hours'];
uasort($hours, static fn (array $x, array $y): int => array_sum($y) <=> array_sum($x));
$n      = 0;
$perDay = array_fill(0, count($daily['days']), 0.0);

foreach ($daily['hours'] as $values) {
    $perDay = array_map(static fn ($x, $y) => $x + $y, $perDay, $values);
}

foreach ($hours as $uid => $values) {
    if ($n < 5) {
        $stack[] = StatsView::series($names[$uid] ?? (string) $uid, $values, ['type' => 'bar', 'stack' => 'h', 'color' => $colors[$n], 'format' => 'hours']);
    } else {
        $other ??= array_fill(0, count($values), 0.0);
        $other = array_map(static fn ($x, $y) => $x + $y, $other, $values);
    }
    $n++;
}

if (isset($other)) {
    $stack[] = StatsView::series($A('other_channels'), $other, ['type' => 'bar', 'stack' => 'h', 'color' => 'muted', 'format' => 'hours']);
}
?>
<?= View::partial('partials/stats_nav', ['active' => 'viewers', 'days' => $days]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e(url('/admin/viewers?days=' . $days)) ?>">← <?= e($A('viewers_title')) ?></a>
        <h1>
            <?= e($viewer['name']) ?>
            <?php if ($viewer['is_bot']): ?><span class="badge off"><?= e($A('bot')) ?></span><?php endif; ?>
            <?php if ($viewer['streamer_id'] !== null): ?><a class="badge info" href="<?= e($chan($viewer['streamer_id'])) ?>"><?= e($A('streamer')) ?></a><?php endif; ?>
            <?php if ($viewer['account_id'] !== null): ?><span class="badge ok" title="<?= e($A('has_account_hint')) ?>"><?= e($A('has_account')) ?></span><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <a href="https://www.twitch.tv/<?= e(rawurlencode($viewer['login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e($viewer['login']) ?></a>
            · <?= e(sprintf($A('seen_between'), fmt_date((string) $viewer['first_seen']), fmt_datetime((string) $viewer['last_seen']))) ?>
            <?php if ($viewer['account_id'] !== null): ?>
                · <?= e(sprintf($A('account_since'), fmt_date((string) $viewer['account_since']))) ?>
                <?php if ($viewer['last_login_at']): ?> · <?= e(sprintf($A('last_login'), fmt_datetime((string) $viewer['last_login_at']))) ?><?php endif; ?>
            <?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => $here]) ?>
    </div>
</div>

<?php if ($main !== null): ?>
<section class="insights">
    <p class="insight tone-accent"><?= e(sprintf($A('insight_main'), $main['channel'], StatsView::num(StatsView::share($main['watch_hours'], $watch), 'pct'), StatsView::num($main['lives']), StatsView::num($main['channel_lives']))) ?></p>
    <?php if (count($active) > 1): ?>
        <p class="insight tone-muted"><?= e(sprintf($A('insight_spread'), count($active) - 1, implode(', ', array_column(array_slice($active, 1, 5), 'channel')) . (count($active) > 6 ? '…' : ''))) ?></p>
    <?php endif; ?>
    <?php if ($categories !== []): ?>
        <p class="insight tone-muted"><?= e(sprintf($A('insight_category'), $categories[0]['category'] ?: '—', StatsView::num(StatsView::share($categories[0]['watch_hours'], max(0.1, $watch)), 'pct'))) ?></p>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="kpis">
    <?= StatsView::kpi($A('channels'), count($active), null) ?>
    <?= StatsView::kpi($L('lives'), $sum('lives'), null) ?>
    <?= StatsView::kpi($A('time_in_chat'), $watch, null, 'hours', $perDay) ?>
    <?= StatsView::kpi($L('messages'), $sum('messages'), null, 'int', $daily['messages'], '', $watch > 0 ? sprintf($L('per_hour'), StatsView::num($sum('messages') / $watch, 'dec')) : '') ?>
    <?= StatsView::kpi($L('support'), $sum('subs') + $sum('gifted'), null, 'int', [], $A('support_hint'), StatsView::support(['subs' => (int) $sum('subs'), 'gifted' => (int) $sum('gifted'), 'bits' => (int) $sum('bits')])) ?>
    <?= StatsView::kpi($A('giveaways'), $sum('entered'), null, 'int', [], '', sprintf($A('won_n'), (int) $sum('won'))) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('over_time')) ?></h2></div>
    <?php if ($stack === []): ?>
        <p class="empty"><?= e($A('no_presence')) ?></p>
    <?php else: ?>
        <?= StatsView::chart([
            'kind' => 'date', 'labels' => $daily['days'], 'height' => 260,
            'views' => [
                ['name' => $A('time_in_chat'), 'series' => $stack],
                ['name' => $L('messages'), 'series' => [StatsView::series($L('messages'), $daily['messages'], ['type' => 'bar', 'color' => 'ink'])]],
            ],
        ]) ?>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('by_channel')) ?></h2></div>
        <?php if ($channels === []): ?>
            <p class="empty"><?= e($A('no_presence')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="stats-table" data-sortable data-table="viewer_channels">
                    <thead><tr>
                        <th data-col="channel"><?= e($A('channel')) ?></th>
                        <th data-col="lives" class="num"><?= e($A('lives_in')) ?></th>
                        <th data-col="watch"><?= e($A('time_in_chat')) ?></th>
                        <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                        <th data-col="support"><?= e($L('support')) ?></th>
                        <th data-col="gives" class="num"><?= e($A('giveaways')) ?></th>
                        <th data-col="first"><?= e($L('first_seen')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($channels as $c): ?>
                        <tr>
                            <td data-col="channel" data-card-title>
                                <a href="<?= e($chan($c['user_id'])) ?>"><strong><?= e($c['channel']) ?></strong></a>
                                <?php if ($c['followed_at']): ?><span class="badge ok" title="<?= e(fmt_datetime((string) $c['followed_at'])) ?>"><?= e($A('followed')) ?></span><?php endif; ?>
                                <?php if ($c['raids'] > 0): ?><span class="badge info"><?= e(sprintf($A('raided_n'), $c['raids'])) ?></span><?php endif; ?>
                            </td>
                            <td data-col="lives" class="num" data-sort="<?= e((string) StatsView::share($c['lives'], max(1, $c['channel_lives']))) ?>">
                                <?= e(StatsView::num($c['lives'])) ?> <small class="muted">/ <?= e(StatsView::num($c['channel_lives'])) ?> · <?= e(StatsView::num(StatsView::share($c['lives'], max(1, $c['channel_lives'])), 'pct')) ?></small>
                            </td>
                            <td data-col="watch" data-sort="<?= e((string) $c['watch_hours']) ?>"><?= StatsView::bar($c['watch_hours'], $maxW, StatsView::num($c['watch_hours'], 'hours')) ?></td>
                            <td data-col="messages" class="num"><?= e(StatsView::num($c['messages'])) ?></td>
                            <td data-col="support" class="small nowrap" data-sort="<?= $c['subs'] * 500 + $c['gifted'] * 500 + $c['bits'] ?>"><?= e(StatsView::support($c)) ?></td>
                            <td data-col="gives" class="num" data-sort="<?= $c['entered'] ?>"><?= $c['entered'] > 0 ? e(StatsView::num($c['entered'])) . ($c['won'] > 0 ? ' <span class="badge ok">' . e(sprintf($A('won_n'), $c['won'])) . '</span>' : '') : '—' ?></td>
                            <td data-col="first" class="nowrap cell-last" data-sort="<?= e(sort_key((string) $c['first_seen'])) ?>"><?= $c['first_seen'] ? e(fmt_datetime((string) $c['first_seen'], 'd/m/y')) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($A('when_in_chat')) ?></h2></div>
        <?= StatsView::heatmap($heat, 'ui.audience.heat_cell', 'ui.audience.no_presence') ?>

        <h3 class="stats-sub"><?= e($A('categories')) ?></h3>
        <?php if ($categories === []): ?>
            <p class="empty small"><?= e($A('no_presence')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach (array_slice($categories, 0, 10) as $cat): ?>
                    <li>
                        <span><a href="<?= e(url('/admin/categories/view?id=' . rawurlencode($cat['category_id']) . '&days=' . $days)) ?>"><?= e($cat['category'] ?: '—') ?></a>
                            <small class="muted"><?= e(sprintf($A('cat_meta'), StatsView::num($cat['lives']), StatsView::num($cat['channels']))) ?></small></span>
                        <?= StatsView::bar($cat['watch_hours'], $maxC, StatsView::num($cat['watch_hours'], 'hours')) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($A('lives_title')) ?></h2><small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num(count($lives)))) ?></small></div>
    <?php if ($lives === []): ?>
        <p class="empty"><?= e($A('no_presence')) ?></p>
    <?php else: ?>
        <div class="table-wrap stats-scroll">
            <table class="stats-table" data-sortable data-table="viewer_lives">
                <thead><tr>
                    <th data-col="when"><?= e($L('date')) ?></th>
                    <th data-col="channel"><?= e($A('channel')) ?></th>
                    <th data-col="title"><?= e($L('title_col')) ?></th>
                    <th data-col="stay"><?= e($A('stayed')) ?></th>
                    <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                    <th data-col="arrived"><?= e($A('arrived')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($lives as $lv): ?>
                    <tr>
                        <td data-col="when" class="nowrap" data-sort="<?= e(sort_key($lv['started_at'])) ?>"><?= e(fmt_datetime($lv['started_at'])) ?></td>
                        <td data-col="channel"><a href="<?= e($chan($lv['user_id'])) ?>"><?= e($lv['channel']) ?></a></td>
                        <td data-col="title" data-card-title><?= e(mb_strimwidth($lv['title'], 0, 70, '…')) ?><?php if ($lv['categories'] !== ''): ?><br><small class="muted"><?= e($lv['categories']) ?></small><?php endif; ?></td>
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
                        <a href="<?= e($chan($ev['user_id'])) ?>"><?= e($ev['channel']) ?></a>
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
            <p class="empty small"><?= e($A('no_giveaways')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="stats-table">
                    <thead><tr><th><?= e($A('giveaway')) ?></th><th><?= e($A('channel')) ?></th><th><?= e($L('date')) ?></th><th><?= e($A('result')) ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($giveaways as $g): ?>
                        <tr>
                            <td data-card-title><?= e($g['title']) ?><?php if ($g['direct']): ?> <span class="badge"><?= e($A('direct_gift')) ?></span><?php endif; ?></td>
                            <td><a href="<?= e($chan($g['user_id'])) ?>"><?= e($g['channel']) ?></a></td>
                            <td class="nowrap"><?= e(fmt_datetime($g['at'], 'd/m/y')) ?></td>
                            <td class="cell-last"><?= $g['won'] ? '<span class="badge ok">' . e($g['claimed'] ? $A('won_claimed') : $A('won')) . '</span>' : '<span class="muted">' . e($A('entered')) . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
