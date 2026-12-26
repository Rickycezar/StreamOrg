<?php
/**
 * One channel's statistics for a period: insights, the number tiles (with
 * the change against the period before), the day-by-day chart, lives one
 * by one, when the channel streams, categories, the audience, support,
 * lives in detail, giveaways and, for administrators, the account around
 * the channel. Shared by Administration → Channels and meant for the
 * streamers' own tracking center (without $account).
 *
 * @var array $c @var ?array $prev @var array $daily @var list<array> $broadcasts @var array $heat
 * @var list<array> $categories @var array $audience @var array $events @var list<array> $giveaways
 * @var list<array> $insights @var int $days @var ?array $account
 * @var ?StatsLinks $links where people and categories open (Administration or the channel's own area); none: no links
 */
$s       = $daily['series'];
$L       = static fn (string $key): string => __('ui.channel_stats.' . $key);
$p       = static fn (string $key): ?float => $prev === null || !ChannelStats::comparable($key, $days) ? null : (float) $prev[$key];
$twitch  = static fn (string $login, string $name): string => $login !== ''
    ? '<a href="https://www.twitch.tv/' . e(rawurlencode($login)) . '" target="_blank" rel="noopener noreferrer">' . e($name) . '</a>'
    : e($name);
$links   = $links ?? null;
$who     = static fn (array $p): string => $links !== null && ($p['id'] ?? '') !== ''
    ? '<a href="' . e($links->viewer($p['id'], $days)) . '">' . e($p['name']) . '</a>'
    : $twitch($p['login'], $p['name']);
$catLink = static fn (array $cat): string => $links !== null && $cat['category_id'] !== ''
    ? '<a href="' . e($links->category($cat['category_id'], $days, ['channel' => $c['user_id']])) . '">' . game_name($cat['category']) . '</a>'
    : game_name($cat['category']);
$chrono  = array_reverse($broadcasts);
$maxAvg  = max([1, ...array_column($broadcasts, 'avg_viewers')]);
$maxCatH = max([1, ...array_column($categories, 'chat_hours')]);
$maxTopW = max([1, ...array_column($audience['top'], 'watch_hours')]);
$types   = $events['types'];
$t       = static fn (string $type): int => $types[$type]['count'] ?? 0;
$a       = static fn (string $type): int => $types[$type]['amount'] ?? 0;
$eventsCut = $days > ChannelStats::EVENTS_DAYS;
$per       = static fn (float $now, ?float $before, string $format = 'dec'): string => StatsView::perStream($now, $c['broadcasts'], $before, $p('broadcasts'), $format);
$join      = static fn (string ...$parts): string => implode(' · ', array_filter($parts, static fn (string $x): bool => $x !== ''));
?>
<?php if ($insights !== []): ?>
<section class="insights" aria-label="<?= e($L('insights')) ?>">
    <?php foreach ($insights as $i): ?>
        <p class="insight tone-<?= e($i['tone']) ?>"><?= e($i['text']) ?></p>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<h2 class="section-title"><?= e($L('section_stream')) ?></h2>
<section class="kpis">
    <?= StatsView::kpi($L('hours_live'), $c['hours'], $p('hours'), 'hours', $s['hours'], $L('hours_live_hint'), sprintf($L('lives_count'), StatsView::num($c['broadcasts']))) ?>
    <?= StatsView::kpi($L('avg_viewers'), $c['avg_viewers'], $p('avg_viewers'), 'dec', StatsView::streamDays($s['avg_viewers']), $L('avg_viewers_hint')) ?>
    <?= StatsView::kpi($L('peak'), $c['peak'], $p('peak'), 'int', StatsView::streamDays($s['peak']), $L('peak_hint')) ?>
    <?= StatsView::kpi($L('viewer_hours'), $c['viewer_hours'], $p('viewer_hours'), 'hours', $s['viewer_hours'], $L('viewer_hours_hint'), $per($c['viewer_hours'], $p('viewer_hours'), 'hours')) ?>
    <?= StatsView::kpi($L('lives'), $c['broadcasts'], $p('broadcasts'), 'int', $s['lives'], '', $c['broadcasts'] > 0 ? sprintf($L('avg_length'), StatsView::duration(intdiv($c['seconds_live'], max(1, $c['broadcasts'])))) : '') ?>
</section>

<h2 class="section-title"><?= e($L('section_community')) ?></h2>
<section class="kpis">
    <?= StatsView::kpi($L('chatters'), $c['chatters'], $p('chatters'), 'int', $s['chatters'], $L('chatters_hint'), sprintf($L('new_people'), StatsView::num($audience['new']))) ?>
    <?= StatsView::kpi($L('talkers'), StatsView::share($c['talkers'], $c['chatters']), $p('talkers') === null ? null : StatsView::share($prev['talkers'], $prev['chatters']), 'pct', [], $L('talkers_hint'), sprintf($L('of_people'), StatsView::num($c['talkers']))) ?>
    <?= StatsView::kpi($L('messages'), $c['messages'], $p('messages'), 'int', $s['messages'], '', $join(sprintf($L('per_hour'), StatsView::num($c['per_hour'], 'dec')), $per($c['messages'], $p('messages')))) ?>
    <?= StatsView::kpi($L('follows'), $c['follows'], $p('follows'), 'int', $s['follows'], $L('follows_hint'), $join($per($c['follows'], $p('follows')), $c['followers'] !== null ? sprintf($L('followers_total'), StatsView::num($c['followers'])) : '')) ?>
    <?= StatsView::kpi($L('subs'), $c['subs'] + $c['gifted'], $p('subs') === null ? null : (float) ($prev['subs'] + $prev['gifted']), 'int', array_map(static fn ($x, $y) => $x + $y, $s['subs'], $s['gifted']), $L('subs_hint'), $join(sprintf($L('subs_split'), StatsView::num($c['subs']), StatsView::num($c['gifted'])), $per($c['subs'] + $c['gifted'], $p('subs') === null ? null : (float) ($prev['subs'] + $prev['gifted'])))) ?>
    <?= StatsView::kpi($L('bits'), $c['bits'], $p('bits'), 'int', $s['bits'], '', $per($c['bits'], $p('bits'))) ?>
    <?= StatsView::kpi($L('raids'), $c['raids'], $p('raids'), 'int', $s['raids'], '', sprintf($L('raiders'), StatsView::num($c['raiders']))) ?>
</section>
<?php if ($eventsCut): ?>
    <p class="muted small stats-note"><?= e(sprintf($L('events_kept'), ChannelStats::EVENTS_DAYS)) ?></p>
<?php endif; ?>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('over_time')) ?></h2></div>
    <?= StatsView::chart([
        'kind' => 'date', 'labels' => $daily['days'], 'height' => 280,
        'views' => [
            ['name' => $L('view_viewers'), 'series' => [
                StatsView::series($L('hours_live'), $s['hours'], ['type' => 'bar', 'axis' => 'right', 'color' => 'soft', 'format' => 'hours', 'faint' => true]),
                StatsView::series($L('avg_viewers'), $s['avg_viewers'], ['color' => 'ink', 'format' => 'dec', 'total' => 'avg', 'area' => true, 'skip_empty' => true]),
                StatsView::series($L('peak'), $s['peak'], ['color' => 'purple', 'total' => 'max', 'dashed' => true, 'skip_empty' => true]),
            ]],
            ['name' => $L('view_watched'), 'series' => [
                StatsView::series($L('viewer_hours'), $s['viewer_hours'], ['type' => 'bar', 'color' => 'ink', 'format' => 'hours']),
            ]],
            ['name' => $L('view_chat'), 'series' => [
                StatsView::series($L('chatters'), $s['chatters'], ['type' => 'bar', 'color' => 'soft', 'total' => 'max']),
                StatsView::series($L('messages'), $s['messages'], ['axis' => 'right', 'color' => 'ink']),
            ]],
            ['name' => $L('view_growth'), 'series' => [
                StatsView::series($L('returning_people'), $s['returning'], ['type' => 'bar', 'color' => 'soft', 'stack' => 'people', 'total' => false]),
                StatsView::series($L('new_people_short'), $s['new_chatters'], ['type' => 'bar', 'color' => 'ok', 'stack' => 'people']),
                StatsView::series($L('follows'), $s['follows'], ['axis' => 'right', 'color' => 'purple']),
            ]],
            ['name' => $L('view_support'), 'series' => [
                StatsView::series($L('subs_own'), $s['subs'], ['type' => 'bar', 'color' => 'ink', 'stack' => 'subs']),
                StatsView::series($L('gifted'), $s['gifted'], ['type' => 'bar', 'color' => 'purple', 'stack' => 'subs']),
                StatsView::series($L('bits'), $s['bits'], ['axis' => 'right', 'color' => 'warn']),
                StatsView::series($L('raids'), $s['raids'], ['axis' => 'right', 'color' => 'ok']),
            ]],
        ],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('per_live')) ?></h2><small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num(count($broadcasts)))) ?></small></div>
        <?php if ($broadcasts === []): ?>
            <p class="empty"><?= e($L('no_lives')) ?></p>
        <?php else: ?>
            <?= StatsView::chart([
                'kind' => 'category', 'height' => 240,
                'labels' => array_map(static fn (array $b): string => fmt_datetime($b['started_at'], 'd/m'), $chrono),
                'tips' => array_map(static fn (array $b): string => mb_strimwidth($b['title'], 0, 70, '…') . ($b['categories'] !== '' ? ' — ' . $b['categories'] : '') . ' · ' . StatsView::duration($b['seconds']), $chrono),
                'views' => [
                    ['name' => $L('view_viewers'), 'series' => [
                        StatsView::series($L('avg_viewers'), array_column($chrono, 'avg_viewers'), ['color' => 'ink', 'format' => 'dec', 'total' => 'avg']),
                        StatsView::series($L('peak'), array_column($chrono, 'peak'), ['color' => 'purple', 'total' => 'max', 'dashed' => true]),
                        StatsView::series($L('chatters'), array_column($chrono, 'chatters'), ['type' => 'bar', 'color' => 'soft', 'total' => 'avg', 'faint' => true]),
                    ]],
                    ['name' => $L('view_chat'), 'series' => [
                        StatsView::series($L('per_hour_short'), array_column($chrono, 'per_hour'), ['type' => 'bar', 'color' => 'soft', 'format' => 'dec', 'total' => 'avg']),
                        StatsView::series($L('talkers_count'), array_column($chrono, 'talkers'), ['axis' => 'right', 'color' => 'ink', 'total' => 'avg']),
                    ]],
                    ['name' => $L('view_length'), 'series' => [
                        StatsView::series($L('hours_live'), array_map(static fn (array $b): float => round($b['seconds'] / 3600, 2), $chrono), ['type' => 'bar', 'color' => 'ink', 'format' => 'hours']),
                    ]],
                ],
            ]) ?>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('heat_title')) ?></h2><small class="muted"><?= e($L('heat_hint')) ?></small></div>
        <?= StatsView::heatmap($heat) ?>
    </section>
</div>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('categories')) ?></h2><small class="muted"><?= e($L('categories_hint')) ?></small>
            <?php if ($links !== null): ?><a class="small" href="<?= e($links->categories($days, ['channel' => $c['user_id']])) ?>"><?= e(__('ui.categories.growth_link')) ?> →</a><?php endif; ?></div>
        <?php if ($categories === []): ?>
            <p class="empty"><?= e($L('no_chat_data')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="stats-table" data-sortable data-table="channel_stats_categories">
                    <thead><tr>
                        <th data-col="category"><?= e($L('category')) ?></th>
                        <th data-col="watched"><?= e($L('chat_time')) ?></th>
                        <th data-col="per_live" class="num"><?= e($L('per_live_short')) ?></th>
                        <th data-col="lives" class="num"><?= e($L('lives')) ?></th>
                        <th data-col="people" class="num"><?= e($L('chatters')) ?></th>
                        <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td data-col="category" data-card-title><?= $catLink($cat) ?></td>
                            <td data-col="watched" data-sort="<?= e((string) $cat['chat_hours']) ?>"><?= StatsView::bar($cat['chat_hours'], $maxCatH, StatsView::num($cat['chat_hours'], 'hours')) ?></td>
                            <td data-col="per_live" class="num" data-sort="<?= e((string) round($cat['chat_hours'] / max(1, $cat['broadcasts']), 2)) ?>"><?= e(StatsView::num($cat['chat_hours'] / max(1, $cat['broadcasts']), 'hours')) ?></td>
                            <td data-col="lives" class="num"><?= e(StatsView::num($cat['broadcasts'])) ?></td>
                            <td data-col="people" class="num"><?= e(StatsView::num($cat['chatters'])) ?></td>
                            <td data-col="messages" class="num"><?= e(StatsView::num($cat['messages'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('audience')) ?></h2><small class="muted"><?= e(sprintf($L('audience_hint'), StatsView::num($audience['per_live'], 'dec'))) ?></small></div>
        <?php if ($audience['unique'] === 0): ?>
            <p class="empty"><?= e($L('no_chat_data')) ?></p>
        <?php else: ?>
            <h3 class="stats-sub"><?= e($L('new_vs_returning')) ?></h3>
            <?= StatsView::split([
                ['label' => $L('new_people_short'), 'value' => $audience['new'], 'tone' => 'ok'],
                ['label' => $L('returning_people'), 'value' => $audience['returning'], 'tone' => 'ink'],
            ]) ?>
            <?php if ($audience['partial']): ?>
                <p class="muted small stats-note-inline"><?= e(sprintf($L('tracked_since'), fmt_date($audience['since']))) ?></p>
            <?php endif; ?>
            <h3 class="stats-sub"><?= e($L('talkers_vs_lurkers')) ?></h3>
            <?= StatsView::split([
                ['label' => $L('talked'), 'value' => $audience['talkers'], 'tone' => 'ink'],
                ['label' => $L('lurked'), 'value' => $audience['unique'] - $audience['talkers'], 'tone' => 'soft'],
            ]) ?>
            <h3 class="stats-sub"><?= e($L('loyalty')) ?></h3>
            <ul class="bar-list">
                <?php $maxLoyal = max(1, ...array_values($audience['loyalty'])); foreach ($audience['loyalty'] as $label => $count): ?>
                    <li><span><?= e(sprintf($L('loyalty_' . str_replace(['-', '+'], ['_', 'plus'], (string) $label)), $label)) ?></span><?= StatsView::bar($count, $maxLoyal, StatsView::num($count) . ' · ' . StatsView::num(StatsView::share($count, $audience['unique']), 'pct')) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('lives_detail')) ?></h2><small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num(count($broadcasts)))) ?></small></div>
    <?php if ($broadcasts === []): ?>
        <p class="empty"><?= e($L('no_lives')) ?></p>
    <?php else: ?>
        <div class="table-wrap stats-scroll">
            <table class="stats-table" data-sortable data-table="channel_stats_lives">
                <thead><tr>
                    <th data-col="date"><?= e($L('date')) ?></th>
                    <th data-col="title"><?= e($L('title_col')) ?></th>
                    <th data-col="length" class="num"><?= e($L('length')) ?></th>
                    <th data-col="avg"><?= e($L('avg_viewers')) ?></th>
                    <th data-col="peak" class="num"><?= e($L('peak')) ?></th>
                    <th data-col="watched" class="num"><?= e($L('viewer_hours')) ?></th>
                    <th data-col="people" class="num"><?= e($L('chatters')) ?></th>
                    <th data-col="talkers" class="num"><?= e($L('talkers_count')) ?></th>
                    <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                    <th data-col="rate" class="num"><?= e($L('per_hour_short')) ?></th>
                    <th data-col="follows" class="num"><?= e($L('follows')) ?></th>
                    <th data-col="raids" class="num"><?= e($L('raids')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($broadcasts as $b): ?>
                    <tr>
                        <td data-col="date" class="nowrap" data-sort="<?= e(sort_key($b['started_at'])) ?>">
                            <a href="<?= e($links->stream($b['id'])) ?>"><?= e(fmt_datetime($b['started_at'])) ?></a>
                            <?php if ($b['ended_at'] === null): ?><span class="badge danger live-dot"><?= e($L('live_now')) ?></span><?php endif; ?>
                        </td>
                        <td data-col="title" data-card-title class="stats-title">
                            <a href="<?= e($links->stream($b['id'])) ?>" title="<?= e($b['title']) ?>"><?= e(mb_strimwidth($b['title'] !== '' ? $b['title'] : __('ui.stream_stats.title'), 0, 70, '…')) ?></a>
                            <?php if ($b['categories'] !== ''): ?><small class="muted block"><?= e($b['categories']) ?></small><?php endif; ?>
                        </td>
                        <td data-col="length" class="num nowrap" data-sort="<?= (int) $b['seconds'] ?>"><?= e(StatsView::duration($b['seconds'])) ?></td>
                        <td data-col="avg" data-sort="<?= e((string) $b['avg_viewers']) ?>"><?= StatsView::bar($b['avg_viewers'], $maxAvg, StatsView::num($b['avg_viewers'], 'dec')) ?></td>
                        <td data-col="peak" class="num"><?= e(StatsView::num($b['peak'])) ?></td>
                        <td data-col="watched" class="num" data-sort="<?= e((string) $b['viewer_hours']) ?>"><?= e(StatsView::num($b['viewer_hours'], 'hours')) ?></td>
                        <td data-col="people" class="num"><?= e(StatsView::num($b['chatters'])) ?></td>
                        <td data-col="talkers" class="num"><?= e(StatsView::num($b['talkers'])) ?></td>
                        <td data-col="messages" class="num"><?= e(StatsView::num($b['messages'])) ?></td>
                        <td data-col="rate" class="num" data-sort="<?= e((string) $b['per_hour']) ?>"><?= e(StatsView::num($b['per_hour'], 'dec')) ?></td>
                        <td data-col="follows" class="num"><?= e(StatsView::num($b['follows'])) ?></td>
                        <td data-col="raids" class="num cell-last"><?= e(StatsView::num($b['raids'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('top_viewers')) ?></h2><small class="muted"><?= e($L('top_viewers_hint')) ?></small>
            <?php if ($links !== null): ?><a class="small" href="<?= e($links->audience($c['user_id'], $days)) ?>"><?= e(__('ui.audience.whole_audience')) ?> →</a><?php endif; ?></div>
        <?php if ($audience['top'] === []): ?>
            <p class="empty"><?= e($L('no_chat_data')) ?></p>
        <?php else: ?>
            <div class="table-wrap stats-scroll">
                <table class="stats-table" data-sortable data-table="channel_stats_viewers">
                    <thead><tr>
                        <th data-col="rank" class="num">#</th>
                        <th data-col="name"><?= e($L('viewer')) ?></th>
                        <th data-col="watched"><?= e($L('watched')) ?></th>
                        <th data-col="lives" class="num"><?= e($L('lives')) ?></th>
                        <th data-col="messages" class="num"><?= e($L('messages')) ?></th>
                        <th data-col="first"><?= e($L('first_seen')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($audience['top'] as $n => $v): ?>
                        <tr>
                            <td data-col="rank" class="num muted"><?= $n + 1 ?></td>
                            <td data-col="name" data-card-title><?= $who($v) ?></td>
                            <td data-col="watched" data-sort="<?= e((string) $v['watch_hours']) ?>"><?= StatsView::bar($v['watch_hours'], $maxTopW, StatsView::num($v['watch_hours'], 'hours')) ?></td>
                            <td data-col="lives" class="num"><?= e(StatsView::num($v['lives'])) ?></td>
                            <td data-col="messages" class="num"><?= e(StatsView::num($v['messages'])) ?></td>
                            <td data-col="first" class="nowrap cell-last" data-sort="<?= e(sort_key($v['first_seen'])) ?>"><?= e(fmt_datetime($v['first_seen'], 'd/m/y')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('support')) ?></h2></div>
        <ul class="stat-chips">
            <li><b><?= e(StatsView::num($t('follow'))) ?></b><span><?= e($L('ev_follow')) ?></span></li>
            <li><b><?= e(StatsView::num($t('sub'))) ?></b><span><?= e($L('ev_sub')) ?></span></li>
            <li><b><?= e(StatsView::num($t('resub'))) ?></b><span><?= e($L('ev_resub')) ?></span></li>
            <li><b><?= e(StatsView::num($t('gift_sub') + $a('community_gift'))) ?></b><span><?= e($L('ev_gifted')) ?></span></li>
            <li><b><?= e(StatsView::num($a('cheer'))) ?></b><span><?= e($L('ev_bits')) ?></span></li>
            <li><b><?= e(StatsView::num($t('raid'))) ?></b><span><?= e(sprintf($L('ev_raids'), StatsView::num($a('raid')))) ?></span></li>
            <li><b><?= e(StatsView::num($t('watch_streak'))) ?></b><span><?= e($L('ev_streaks')) ?></span></li>
        </ul>

        <h3 class="stats-sub"><?= e($L('supporters')) ?></h3>
        <?php if ($events['supporters'] === []): ?>
            <p class="empty small"><?= e($L('no_supporters')) ?></p>
        <?php else: ?>
            <div class="table-wrap stats-scroll is-short">
                <table class="stats-table" data-sortable data-table="channel_stats_supporters">
                    <thead><tr>
                        <th data-col="name"><?= e($L('viewer')) ?></th>
                        <th data-col="subs" class="num"><?= e($L('subs_own')) ?></th>
                        <th data-col="months" class="num"><?= e($L('months')) ?></th>
                        <th data-col="gifted" class="num"><?= e($L('gifted')) ?></th>
                        <th data-col="bits" class="num"><?= e($L('bits')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($events['supporters'] as $sup): ?>
                        <tr>
                            <td data-col="name" data-card-title><?= $who($sup) ?></td>
                            <td data-col="subs" class="num"><?= e(StatsView::num($sup['subs'])) ?></td>
                            <td data-col="months" class="num"><?= $sup['months'] > 0 ? e(StatsView::num($sup['months'])) : '—' ?></td>
                            <td data-col="gifted" class="num"><?= e(StatsView::num($sup['gifted'])) ?></td>
                            <td data-col="bits" class="num cell-last"><?= e(StatsView::num($sup['bits'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($events['raids'] !== []): ?>
            <h3 class="stats-sub"><?= e($L('raids_received')) ?></h3>
            <ul class="bar-list stats-scroll is-short">
                <?php $maxRaid = max(1, ...array_column($events['raids'], 'viewers')); foreach ($events['raids'] as $r): ?>
                    <li><span><?= $who($r) ?> <small class="muted"><?= e(fmt_datetime($r['at'], $days > 180 ? 'd/m/y' : 'd/m')) ?></small></span><?= StatsView::bar($r['viewers'], $maxRaid, StatsView::num($r['viewers'])) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('giveaways')) ?></h2><small class="muted"><?= e(sprintf($L('giveaways_hint'), StatsView::num(count($giveaways)))) ?></small></div>
    <?php if ($giveaways === []): ?>
        <p class="empty"><?= e($L('no_giveaways')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="channel_stats_giveaways">
                <thead><tr>
                    <th data-col="date"><?= e($L('date')) ?></th>
                    <th data-col="title"><?= e($L('title_col')) ?></th>
                    <th data-col="status"><?= e(__('ui.field.status')) ?></th>
                    <th data-col="entries" class="num"><?= e($L('entries')) ?></th>
                    <th data-col="prizes" class="num"><?= e($L('prizes')) ?></th>
                    <th data-col="winners" class="num"><?= e($L('winners')) ?></th>
                    <th data-col="claimed"><?= e($L('claimed')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($giveaways as $g): ?>
                    <tr>
                        <td data-col="date" class="nowrap" data-sort="<?= e(sort_key($g['created_at'])) ?>"><?= e(fmt_date($g['created_at'])) ?></td>
                        <td data-col="title" data-card-title><?= e($g['title']) ?></td>
                        <td data-col="status"><span class="badge giveaway-status-<?= e($g['status']) ?>"><?= e(code_label('giveaway_status', $g['status'])) ?></span></td>
                        <td data-col="entries" class="num"><?= e(StatsView::num($g['entries'])) ?></td>
                        <td data-col="prizes" class="num"><?= e(StatsView::num($g['prizes'])) ?></td>
                        <td data-col="winners" class="num"><?= e(StatsView::num($g['winners'])) ?></td>
                        <td data-col="claimed" class="cell-last" data-sort="<?= e((string) StatsView::share($g['claimed'], $g['winners'])) ?>"><?= $g['winners'] > 0 ? StatsView::bar($g['claimed'], $g['winners'], StatsView::num($g['claimed']) . '/' . StatsView::num($g['winners']), 'ok') : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($account !== null):
    $info = $account['info']; ?>
<h2 class="section-title"><?= e($L('section_account')) ?></h2>
<div class="stats-grid stats-grid-3">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('account')) ?></h2></div>
        <dl class="stats-facts">
            <dt><?= e($L('joined')) ?></dt><dd><?= e(fmt_date($info['created_at'] ?? null)) ?></dd>
            <dt><?= e($L('last_seen')) ?></dt><dd><?= e(!empty($info['last_seen']) ? fmt_datetime($info['last_seen']) : '—') ?></dd>
            <dt><?= e($L('language')) ?></dt><dd><?= e((string) ($info['locale'] ?? '—')) ?></dd>
            <dt><?= e($L('media')) ?></dt><dd><?= e(StatsView::num(((int) ($info['media_bytes'] ?? 0)) / 1048576, 'dec')) ?> MB</dd>
            <dt><?= e($L('direct_gifts')) ?></dt><dd><?= e(StatsView::num((int) ($info['direct_gifts'] ?? 0))) ?></dd>
        </dl>
        <h3 class="stats-sub"><?= e($L('keys')) ?></h3>
        <?php if ($account['keys'] === []): ?>
            <p class="empty small"><?= e($L('none')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php $maxKeys = max($account['keys']); foreach ($account['keys'] as $status => $n): ?>
                    <li><span><?= e(code_label('key_status', $status)) ?></span><?= StatsView::bar($n, $maxKeys, StatsView::num($n)) ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="muted small"><?= e(sprintf($L('keys_new'), StatsView::num($account['keys_new']))) ?></p>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('planning')) ?></h2></div>
        <h3 class="stats-sub"><?= e($L('content_period')) ?></h3>
        <?php if ($account['content'] === []): ?>
            <p class="empty small"><?= e($L('none')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php $maxContent = max($account['content']); foreach ($account['content'] as $status => $n): ?>
                    <li><span><?= e(code_label('stream_status', $status)) ?></span><?= StatsView::bar($n, $maxContent, StatsView::num($n)) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <h3 class="stats-sub"><?= e(__('ui.nav.collabs')) ?></h3>
        <?php if ($account['collabs'] === []): ?>
            <p class="empty small"><?= e($L('none')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php $maxCollabs = max($account['collabs']); foreach ($account['collabs'] as $status => $n): ?>
                    <li><span><?= e(code_label('collab_status', $status)) ?></span><?= StatsView::bar($n, $maxCollabs, StatsView::num($n)) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($L('tools')) ?></h2></div>
        <dl class="stats-facts">
            <dt><?= e(__('ui.nav.chat_bot')) ?></dt>
            <dd>
                <?php if (empty($info['bot_enabled'])): ?><span class="badge off"><?= e($L('bot_off')) ?></span>
                <?php elseif (!empty($info['bot_blocked'])): ?><span class="badge danger"><?= e($L('bot_blocked')) ?></span>
                <?php else: ?><span class="badge ok"><?= e($L('bot_on')) ?></span><?php endif; ?>
                <?php if (!empty($info['bot_joined'])): ?><small class="muted block"><?= e(sprintf($L('bot_since'), fmt_date($info['bot_joined']))) ?></small><?php endif; ?>
            </dd>
            <dt><?= e($L('commands')) ?></dt><dd><?= e(StatsView::num((int) ($info['commands'] ?? 0))) ?></dd>
            <dt><?= e($L('timers')) ?></dt><dd><?= e(StatsView::num((int) ($info['timers'] ?? 0))) ?></dd>
            <?php if (!empty($info['bot_error'])): ?><dt><?= e($L('bot_error')) ?></dt><dd class="small"><?= e(mb_strimwidth((string) $info['bot_error'], 0, 160, '…')) ?></dd><?php endif; ?>
        </dl>
        <h3 class="stats-sub"><?= e(__('ui.nav.overlays')) ?></h3>
        <?php if ($account['overlays'] === []): ?>
            <p class="empty small"><?= e($L('none')) ?></p>
        <?php else: ?>
            <ul class="plain-list small">
                <?php foreach ($account['overlays'] as $o): ?>
                    <li>
                        <strong><?= e((string) $o['name']) ?></strong> <span class="muted"><?= e((string) $o['type']) ?></span>
                        <?php if (!$o['is_enabled']): ?><span class="badge off"><?= e($L('disabled')) ?></span><?php endif; ?>
                        <small class="muted block"><?= e($o['last_seen_at'] ? sprintf($L('overlay_seen'), fmt_datetime($o['last_seen_at'])) : $L('overlay_never')) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($account['bot_log'] !== []): ?>
            <h3 class="stats-sub"><?= e($L('bot_warnings')) ?></h3>
            <ul class="plain-list small">
                <?php foreach ($account['bot_log'] as $log): ?>
                    <li><span class="badge <?= $log['level'] === 'error' ? 'danger' : 'warn' ?>"><?= e((string) $log['level']) ?></span> <?= e(mb_strimwidth((string) $log['message'], 0, 120, '…')) ?> <small class="muted"><?= e(fmt_datetime($log['at'])) ?></small></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>
