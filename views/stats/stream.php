<?php
/**
 * One live in detail, in its channel's statistics or in Administration
 * ($links): what stands out (StreamInsights), the summary against the channel's lives before it, the chat
 * over the live's time with its events, the categories and content
 * played, the events, the giveaways and everyone who was in the chat.
 *
 * @var array $live @var ?array $before @var array $around @var array $detail @var array $twitch @var list<array> $insights @var StatsLinks $links @var ?array $info
 * @var ?list<array> $channels @var ?int $channel
 */
$S      = static fn (string $key): string => __('ui.stream_stats.' . $key);
$L      = static fn (string $key): string => __('ui.channel_stats.' . $key);
$days   = ChannelStats::DEFAULT_PERIOD;
$userId = (int) $live['user_id'];
$t      = $detail['totals'];
$tl     = $detail['timeline'];
$mm     = $detail['minutes'];
$b      = static fn (string $key): ?float => $before === null ? null : (float) $before[$key];
$maxH   = max([1, ...array_column($detail['viewers'], 'hours')]);
$maxCat = max([1, ...array_column($detail['categories'], 'hours')]);
$start  = (new DateTimeImmutable($live['started_at']))->getTimestamp();
$clock  = static fn (string $at): string => fmt_datetime($at, 'H:i');
$into   = static fn (int $seconds): string => '+' . StatsView::duration($seconds);
?>
<?= $links->isAdmin()
    ? View::partial('partials/stats_nav', ['active' => 'channels', 'days' => $days])
    : View::partial('stats/_nav', ['active' => 'overview', 'days' => $days, 'links' => $links, 'channels' => $channels ?? [], 'current' => $userId]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e($links->overview($userId, $days)) ?>">← <?= e($info['name'] ?? __('ui.stats.title')) ?></a>
        <h1>
            <?= e($live['title'] !== '' ? $live['title'] : $S('title')) ?>
            <?php if ($live['ended_at'] === null): ?><span class="badge danger live-dot"><?= e($L('live_now')) ?></span><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <?= e(fmt_datetime($live['started_at'])) ?> – <?= e($live['ended_at'] !== null ? $clock($live['ended_at']) : $L('live_now')) ?>
            · <?= e(StatsView::duration($live['seconds'])) ?>
            <?php if ($live['categories'] !== ''): ?> · <?= e($live['categories']) ?><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <nav class="segmented stream-nav" aria-label="<?= e($S('other_streams')) ?>">
            <?php if ($around['prev'] !== null): ?>
                <a href="<?= e($links->stream($around['prev']['id'])) ?>" title="<?= e($around['prev']['title']) ?>">← <?= e(fmt_datetime($around['prev']['started_at'], 'd/m')) ?></a>
            <?php endif; ?>
            <?php if ($around['next'] !== null): ?>
                <a href="<?= e($links->stream($around['next']['id'])) ?>" title="<?= e($around['next']['title']) ?>"><?= e(fmt_datetime($around['next']['started_at'], 'd/m')) ?> →</a>
            <?php endif; ?>
        </nav>
    </div>
</div>

<p class="muted small stats-note">
    <?= e($before === null ? $S('no_before') : sprintf($S('compared'), $before['lives'])) ?>
</p>

<?php if ($insights !== []): ?>
<section class="insights" aria-label="<?= e($L('insights')) ?>">
    <?php foreach ($insights as $i): ?>
        <p class="insight tone-<?= e($i['tone']) ?>"><?= e($i['text']) ?></p>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="kpis">
    <?= StatsView::kpi($L('length'), round($live['seconds'] / 3600, 2), $before === null ? null : round($before['seconds'] / 3600, 2), 'hours') ?>
    <?= StatsView::kpi($L('avg_viewers'), $live['avg_viewers'], $b('avg_viewers'), 'dec', [], $L('avg_viewers_hint')) ?>
    <?= StatsView::kpi($L('peak'), $live['peak'], $b('peak'), 'int', [], $L('peak_hint')) ?>
    <?= StatsView::kpi($L('viewer_hours'), $live['viewer_hours'], $b('viewer_hours'), 'hours', [], $L('viewer_hours_hint')) ?>
    <?= StatsView::kpi($L('chatters'), $live['chatters'], $b('chatters'), 'int', [], $L('chatters_hint'), sprintf($S('new_returning'), StatsView::num($t['new']), StatsView::num($t['returning']))) ?>
    <?= StatsView::kpi($L('talkers'), StatsView::share($live['talkers'], $live['chatters']), $before === null ? null : StatsView::share($before['talkers'], $before['chatters']), 'pct', [], $L('talkers_hint'), sprintf($L('of_people'), StatsView::num($live['talkers']))) ?>
    <?= StatsView::kpi($L('messages'), $live['messages'], $b('messages'), 'int', [], '', sprintf($L('per_hour'), StatsView::num($live['per_hour'], 'dec'))) ?>
    <?= StatsView::kpi($L('follows'), $live['follows'], $b('follows'), 'int', [], $L('follows_hint')) ?>
    <?= StatsView::kpi($L('subs'), $t['subs'] + $t['gifted'], null, 'int', [], $L('subs_hint'), sprintf($L('subs_split'), StatsView::num($t['subs']), StatsView::num($t['gifted']))) ?>
    <?= StatsView::kpi($L('bits'), $t['bits'], null, 'int', [], '', sprintf($S('supporters'), StatsView::num($t['supporters']))) ?>
    <?= StatsView::kpi($L('raids'), $live['raids'], $b('raids'), 'int', [], '', sprintf($S('raid_viewers'), StatsView::num($t['raid_viewers']))) ?>
</section>

<?php if (array_filter($twitch['rows'], static fn (array $r): bool => $r['all'] !== null) !== []): $W = static fn (string $key): string => __('ui.twitch_level.' . $key); ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($W('stream_title')) ?></h2><small class="muted"><?= e($W('stream_hint')) ?></small></div>
    <div class="table-wrap">
        <table class="stats-table">
            <thead><tr>
                <th><?= e($S('category')) ?></th>
                <th class="num"><?= e($W('own')) ?></th>
                <th class="num"><?= e($W('all')) ?></th>
                <?php if ($twitch['portuguese']): ?><th class="num"><?= e($W('pt')) ?></th><?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach ($twitch['rows'] as $r): ?>
                <tr>
                    <td data-card-title><a href="<?= e($links->category($r['category_id'], $days)) ?>"><?= e($r['category']) ?></a></td>
                    <td class="num"><strong><?= e(StatsView::num($r['own'], 'dec')) ?></strong></td>
                    <td class="num"><?= StatsView::twitch($r['all']) ?></td>
                    <?php if ($twitch['portuguese']): ?><td class="num"><?= StatsView::twitch($r['pt']) ?></td><?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted small stats-note-inline"><?= e($W('stream_note')) ?><?php if (!$twitch['rows'][0]['exact']): ?> <?= e($W('not_exact')) ?><?php endif; ?></p>
</section>
<?php endif; ?>

<?php if ($mm !== null): ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($S('over_time')) ?></h2><small class="muted"><?= e(sprintf($S($mm['step'] === 1 ? 'step_minute' : 'step'), $mm['step'])) ?></small></div>
    <?= StatsView::chart([
        'kind' => 'category', 'height' => 300, 'labels' => $mm['labels'], 'tips' => $mm['tips'],
        'views' => [
            ['name' => $S('view_chat'), 'series' => [
                StatsView::series($S('present'), array_map(static fn ($v) => $v ?? 0, $mm['chatters']), ['color' => 'ink', 'format' => 'dec', 'total' => 'max', 'area' => true, 'skip_empty' => true]),
            ]],
            ['name' => $S('view_messages'), 'series' => [
                StatsView::series($L('messages'), $mm['messages'], ['type' => 'bar', 'color' => 'soft', 'total' => 'sum']),
                StatsView::series($S('talkers_now'), $mm['talkers'], ['axis' => 'right', 'color' => 'ink', 'total' => 'max']),
            ]],
            ['name' => $S('view_support'), 'series' => [
                StatsView::series($L('follows'), $mm['follows'], ['type' => 'bar', 'color' => 'ink', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($S('support'), $mm['support'], ['type' => 'bar', 'color' => 'purple', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($S('raided_in'), $mm['raids'], ['type' => 'bar', 'color' => 'soft', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($L('bits'), $mm['bits'], ['axis' => 'right', 'color' => 'warn', 'total' => 'sum', 'dashed' => true]),
            ]],
        ],
    ]) ?>
</section>

<?php if ($detail['runs'] !== []): $maxAvg = max([1, ...array_map(static fn (array $r): float => (float) ($r['avg'] ?? 0), $detail['runs'])]); ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($S('runs')) ?></h2></div>
    <p class="muted small"><?= e($S('runs_hint')) ?></p>
    <div class="table-wrap stats-scroll">
        <table class="stats-table">
            <thead><tr>
                <th><?= e($S('category')) ?></th>
                <th><?= e($S('when')) ?></th>
                <th><?= e($S('present_avg')) ?></th>
                <th class="num"><?= e($S('start_end')) ?></th>
                <th class="num"><?= e($S('present_peak')) ?></th>
                <th class="num"><?= e($S('per_minute')) ?></th>
                <th class="num"><?= e($S('talkers_peak')) ?></th>
                <th class="num"><?= e($L('follows')) ?></th>
                <th class="num"><?= e($S('support')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($detail['runs'] as $r): $change = $r['start'] !== null && $r['end'] !== null ? $r['end'] - $r['start'] : null; ?>
                <tr>
                    <td data-card-title><?php if ($r['category_id'] !== '' && $r['category'] !== '—'): ?><a href="<?= e($links->category($r['category_id'], $days)) ?>"><?= e($r['category']) ?></a><?php else: ?><?= e($r['category']) ?><?php endif; ?></td>
                    <td class="nowrap small"><?= e($clock($r['from'])) ?>–<?= e($clock($r['to'])) ?> <small class="muted block"><?= e(StatsView::duration($r['minutes'] * 60)) ?></small></td>
                    <td><?= $r['avg'] === null ? '—' : StatsView::bar($r['avg'], $maxAvg, StatsView::num($r['avg'], 'dec')) ?></td>
                    <td class="num nowrap"><?php if ($change === null): ?>—<?php else: ?><?= e(StatsView::num($r['start'])) ?> → <?= e(StatsView::num($r['end'])) ?> <span class="<?= $change > 0 ? 'ok-text' : ($change < 0 ? 'danger-text' : 'muted') ?>">(<?= $change > 0 ? '+' : '' ?><?= e(StatsView::num($change)) ?>)</span><?php endif; ?></td>
                    <td class="num"><?= $r['peak'] === null ? '—' : e(StatsView::num($r['peak'])) ?></td>
                    <td class="num"><?= e(StatsView::num($r['per_minute'], 'dec')) ?></td>
                    <td class="num"><?= e(StatsView::num($r['talkers'])) ?></td>
                    <td class="num"><?= e(StatsView::num($r['follows'])) ?></td>
                    <td class="num"><?= e(StatsView::num($r['support'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php else: ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($S('over_time')) ?></h2><small class="muted"><?= e(sprintf($S('step'), intdiv($tl['step'], 60))) ?></small></div>
    <p class="muted small"><?= e($S('over_time_hint')) ?></p>
    <?= StatsView::chart([
        'kind' => 'category', 'height' => 280, 'labels' => $tl['labels'], 'tips' => $tl['tips'],
        'views' => [
            ['name' => $S('view_chat'), 'series' => [
                StatsView::series($S('present'), $tl['present'], ['color' => 'ink', 'total' => 'max', 'area' => true]),
                StatsView::series($S('arrived'), $tl['arrived'], ['type' => 'bar', 'color' => 'soft', 'total' => 'sum', 'faint' => true]),
            ]],
            ['name' => $S('view_events'), 'series' => [
                StatsView::series($L('follows'), $tl['follows'], ['type' => 'bar', 'color' => 'ink', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($S('support'), $tl['support'], ['type' => 'bar', 'color' => 'purple', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($S('raided_in'), $tl['raids'], ['type' => 'bar', 'color' => 'soft', 'total' => 'sum', 'stack' => 'ev']),
                StatsView::series($L('bits'), $tl['bits'], ['axis' => 'right', 'color' => 'purple', 'total' => 'sum', 'dashed' => true]),
            ]],
        ],
    ]) ?>
</section>
<p class="muted small stats-note"><?= e($S('no_minutes')) ?></p>
<?php endif; ?>

<section class="card stats-card">
        <div class="card-head"><h2><?= e($S('categories')) ?></h2></div>
        <?php if ($detail['categories'] === []): ?>
            <p class="empty"><?= e($S('no_chat')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="stats-table">
                    <thead><tr>
                        <th><?= e($S('category')) ?></th>
                        <th><?= e($S('when')) ?></th>
                        <th><?= e($S('chat_time')) ?></th>
                        <th class="num"><?= e($L('chatters')) ?></th>
                        <th class="num"><?= e($L('messages')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($detail['categories'] as $c): ?>
                        <tr>
                            <td data-card-title>
                                <?php if ($c['id'] !== '' && $c['name'] !== '—'): ?><a href="<?= e($links->category($c['id'], $days)) ?>"><?= e($c['name']) ?></a><?php else: ?><?= e($c['name']) ?><?php endif; ?>
                            </td>
                            <td class="nowrap small"><?= e($clock($c['from'])) ?>–<?= e($clock($c['to'])) ?></td>
                            <td><?= StatsView::bar($c['hours'], $maxCat, StatsView::num($c['hours'], 'hours')) ?></td>
                            <td class="num"><?= e(StatsView::num($c['people'])) ?> <small class="muted">(<?= e(StatsView::num($c['talkers'])) ?>)</small></td>
                            <td class="num"><?= e(StatsView::num($c['messages'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted small"><?= e($S('talkers_in_brackets')) ?></p>
        <?php endif; ?>
</section>

<?php $side = $detail['contents'] !== [] || $detail['giveaways'] !== []; ?>
<div class="<?= $side ? 'stats-grid' : 'stream-single' ?>">
    <?php if ($side): ?>
    <section class="card stats-card">
        <?php if ($detail['contents'] !== []): ?>
            <div class="card-head"><h2><?= e($S('contents')) ?></h2></div>
            <div class="table-wrap">
                <table class="stats-table">
                    <thead><tr>
                        <th><?= e($S('content')) ?></th>
                        <th class="num"><?= e($S('chat_time')) ?></th>
                        <th class="num"><?= e($L('chatters')) ?></th>
                        <th class="num"><?= e($L('messages')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($detail['contents'] as $c): ?>
                        <tr>
                            <td data-card-title title="<?= e($c['name']) ?>"><?= e(mb_strimwidth($c['name'], 0, 48, '…')) ?> <small class="muted block"><?= e($clock($c['from'])) ?>–<?= e($clock($c['to'])) ?></small></td>
                            <td class="num"><?= e(StatsView::num($c['hours'], 'hours')) ?></td>
                            <td class="num"><?= e(StatsView::num($c['people'])) ?></td>
                            <td class="num"><?= e(StatsView::num($c['messages'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($detail['giveaways'] !== []): ?>
            <h3 class="stats-sub"><?= e($L('giveaways')) ?></h3>
            <ul class="plain-list small">
                <?php foreach ($detail['giveaways'] as $g): ?>
                    <li>
                        <strong><?= e($g['title']) ?></strong>
                        <span class="badge"><?= e(code_label('giveaway_status', $g['status'])) ?></span>
                        <span class="muted"><?= e(sprintf($S('giveaway_line'), StatsView::num($g['entries']), StatsView::num($g['winners']))) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($S('events')) ?></h2><small class="muted"><?= e(StatsView::num(count($detail['events']))) ?></small></div>
        <?php if ($detail['events'] === []): ?>
            <p class="empty"><?= e($S('no_events')) ?></p>
        <?php else: ?>
            <div class="table-wrap stream-events">
                <table class="stats-table">
                    <thead><tr>
                        <th><?= e($S('time')) ?></th>
                        <th><?= e($S('event')) ?></th>
                        <th><?= e($S('who')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($detail['events'] as $ev): $details = ChannelEvents::details($ev); ?>
                        <tr>
                            <td class="nowrap"><?= e($clock($ev['at'])) ?> <small class="muted block"><?= e($into($ev['offset'])) ?></small></td>
                            <td><?= e(__('ui.channel_event.' . $ev['type'])) ?><?php if ($details !== ''): ?> <small class="muted block"><?= e($details) ?></small><?php endif; ?></td>
                            <td>
                                <?php if ($ev['actor_id'] !== '' && preg_match('/^\d+$/', $ev['actor_id']) === 1): ?>
                                    <a href="<?= e($links->viewer($ev['actor_id'], $days)) ?>"><?= e($ev['actor_name']) ?></a>
                                <?php else: ?><?= e($ev['actor_name'] !== '' ? $ev['actor_name'] : '—') ?><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($S('people')) ?></h2><small class="muted"><?= e(StatsView::num(count($detail['viewers']))) ?></small></div>
    <?php if ($detail['viewers'] === []): ?>
        <p class="empty"><?= e($S('no_chat')) ?></p>
    <?php else: ?>
        <div class="table-wrap stats-scroll">
            <table class="stats-table" data-sortable<?php if ($mm !== null && StreamStats::VIEWER_TIMELINES): ?> data-viewer-timelines="<?= e((string) json_encode(['labels' => $mm['labels'], 'step' => $mm['step'], 'count' => $mm['count'], 'present' => $S('minutes_present'), 'messages' => $L('messages')])) ?>"<?php endif; ?>>
                <thead><tr>
                    <th><?= e($L('viewer')) ?></th>
                    <th><?= e($S('chat_time')) ?></th>
                    <th class="num"><?= e($L('messages')) ?></th>
                    <th><?= e($S('arrived_at')) ?></th>
                    <th class="num" title="<?= e($S('lives_before_hint')) ?>"><?= e($S('lives_before')) ?></th>
                    <th><?= e($S('did')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($detail['viewers'] as $v): $arrived = (new DateTimeImmutable($v['first_seen']))->getTimestamp() - $start; ?>
                    <tr>
                        <td data-card-title>
                            <a href="<?= e($links->viewer($v['id'], $days)) ?>"><strong><?= e($v['name']) ?></strong></a>
                            <?php if ($v['is_new']): ?><span class="badge info"><?= e(__('ui.audience.new')) ?></span><?php endif; ?>
                            <?php if ($v['login'] !== '' && strcasecmp($v['login'], $v['name']) !== 0): ?><br><small class="muted"><?= e($v['login']) ?></small><?php endif; ?>
                            <?php if ($mm !== null && StreamStats::VIEWER_TIMELINES && ($v['present'] !== null || $v['said'] !== [])): ?>
                                <button type="button" class="btn small viewer-timeline-btn" data-viewer-timeline data-present="<?= e((string) $v['present']) ?>" data-said="<?= e((string) json_encode($v['said'])) ?>" aria-expanded="false"><?= e($S('show_timeline')) ?></button>
                            <?php endif; ?>
                        </td>
                        <td data-sort="<?= e((string) $v['hours']) ?>"><?= StatsView::bar($v['hours'], $maxH, StatsView::num($v['hours'], 'hours')) ?></td>
                        <td class="num"><?= $v['messages'] > 0 ? e(StatsView::num($v['messages'])) : '<span class="muted">0</span>' ?></td>
                        <td class="nowrap" data-sort="<?= max(0, $arrived) ?>"><?= e($clock($v['first_seen'])) ?> <small class="muted"><?= e($into(max(0, $arrived))) ?></small></td>
                        <td class="num"><?= e(StatsView::num($v['before'])) ?></td>
                        <td class="small">
                            <?php if ($v['followed']): ?><span class="badge ok"><?= e($S('followed')) ?></span><?php endif; ?>
                            <?php if ($v['raid'] !== null): ?><span class="badge info"><?= e(sprintf($S('came_with'), $v['raid'])) ?></span><?php endif; ?>
                            <?php if ($v['subs'] > 0): ?><span class="badge ok"><?= e($S('subscribed')) ?></span><?php endif; ?>
                            <?php if ($v['gifted'] > 0): ?><span class="badge ok"><?= e(sprintf($S('gifted'), $v['gifted'])) ?></span><?php endif; ?>
                            <?php if ($v['bits'] > 0): ?><span class="badge ok"><?= e(sprintf($S('bits'), StatsView::num($v['bits']))) ?></span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
