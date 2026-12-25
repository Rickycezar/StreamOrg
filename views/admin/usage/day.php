<?php
/**
 * Administration → Usage → one day (or week), opened from a chart: what
 * viewers did in it, and every streamer who did something, with what they
 * did (pages per area, contents, lives, keys, giveaways, game draws, the
 * bot's actions, sign-ins), each opening their account.
 *
 * With from=security it shows the robots', scripts' and scanners'
 * addresses and the sign-in events of that day instead.
 *
 * @var string $date @var int $span @var string $from @var int $days @var bool $admins @var list<array> $rows @var array $viewers @var ?array $security
 */
$T     = UsageView::t(...);
$start = new DateTimeImmutable($date);
$end   = $start->modify('+' . ($span - 1) . ' days');
$step  = '+' . $span . ' days';
$prev  = $start->modify('-' . $span . ' days')->format('Y-m-d');
$next  = $start->modify($step);
$link  = static fn (string $d): string => url('/admin/usage/day?' . http_build_query(['date' => $d, 'span' => $span, 'from' => $from, 'days' => $days]));
$cols  = ['contents', 'done', 'lives', 'keys', 'reveals', 'giveaways', 'winners', 'draws', 'bot', 'logins'];
$max   = [];
foreach ($cols as $c) {
    $max[$c] = max(0, ...array_map('intval', array_column($rows, $c) ?: [0]));
}
$weekday = __('ui.weekday_short.' . ((int) $start->format('N')));
?>
<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e(url(UsageController::TABS[$from] . '?days=' . $days)) ?>">← <?= e($T('title') . ' · ' . $T('tab_' . $from)) ?></a>
        <h1><?= e($span === 7 ? sprintf($T('week_of'), fmt_date($start->format('Y-m-d')), fmt_date($end->format('Y-m-d'))) : $weekday . ' ' . fmt_date($date)) ?></h1>
        <p class="muted small stats-status">
            <?= e($security !== null ? $T('tab_security') : sprintf($T('day_summary'), StatsView::num(count($rows)))) ?>
            <?php if (!$admins): ?> · <span class="badge"><?= e($T('admins_out')) ?></span><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <nav class="segmented">
            <a href="<?= e($link($prev)) ?>">← <?= e($T($span === 7 ? 'prev_week' : 'prev_day')) ?></a>
            <?php if ($next <= new DateTimeImmutable('today')): ?>
                <a href="<?= e($link($next->format('Y-m-d'))) ?>"><?= e($T($span === 7 ? 'next_week' : 'next_day')) ?> →</a>
            <?php endif; ?>
        </nav>
    </div>
</div>

<?php if ($security !== null): ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('attempts_title')) ?></h2><small class="muted"><?= e(sprintf($T('n_events'), StatsView::num(count($security['events'])))) ?></small></div>
    <?php if ($security['events'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_security_events">
                <thead><tr><th data-col="at"><?= e($T('col_when')) ?></th><th data-col="kind"><?= e($T('col_kind')) ?></th><th data-col="who"><?= e($T('col_who')) ?></th><th data-col="ip"><?= e($T('col_address')) ?></th><th data-col="ua"><?= e($T('col_browser')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($security['events'] as $ev): ?>
                    <tr>
                        <td data-col="at" data-card-title data-sort="<?= e((string) $ev['at']) ?>"><?= e(fmt_datetime((string) $ev['at'], 'd/m H:i:s')) ?></td>
                        <td data-col="kind"><span class="badge sec-ev-<?= e((string) $ev['kind']) ?>"><?= e(UsageView::label('event', (string) $ev['kind'])) ?></span> <small class="muted"><?= e(UsageView::label('scope', (string) $ev['scope'])) ?></small></td>
                        <td data-col="who"><?= $ev['id'] !== null ? UsageView::person($ev) : '<small>' . e((string) $ev['subject']) . '</small>' ?></td>
                        <td data-col="ip"><?= UsageView::address($ev['ip'], (string) $ev['country'], (string) $ev['asn']) ?></td>
                        <td data-col="ua"><small class="muted"><?= e(UserInsights::agent((string) $ev['user_agent'])) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('ips_title')) ?></h2><small class="muted"><?= e(sprintf($T('ips_hint'), SecurityLog::KEEP_IPS)) ?></small></div>
    <?php if ($security['ips'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_security_day_ips">
                <thead><tr><th data-col="ip"><?= e($T('col_address')) ?></th><th data-col="class"><?= e($T('col_kind')) ?></th><th data-col="hits" class="num"><?= e($T('col_requests')) ?></th><th data-col="errors" class="num"><?= e($T('col_errors')) ?></th><th data-col="path"><?= e($T('col_last_path')) ?></th><th data-col="ua"><?= e($T('col_agent')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($security['ips'] as $i): ?>
                    <tr>
                        <td data-col="ip" data-card-title data-sort="<?= e((string) $i['ip']) ?>"><?= UsageView::address((string) $i['ip'], (string) $i['country'], (string) $i['asn']) ?></td>
                        <td data-col="class"><span class="badge sec-<?= e((string) $i['class']) ?>"><?= e($T('class_' . $i['class'])) ?></span> <small class="muted"><?= e((string) $i['agent']) ?></small></td>
                        <td data-col="hits" class="num"><?= e(StatsView::num($i['hits'])) ?></td>
                        <td data-col="errors" class="num"><?= e(StatsView::num($i['errors'])) ?></td>
                        <td data-col="path"><code class="sec-path"><?= e((string) $i['last_path']) ?></code></td>
                        <td data-col="ua"><small class="muted sec-ua"><?= e((string) $i['last_ua']) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php else: ?>
<h2 class="section-title"><?= e($T('day_viewers')) ?></h2>
<section class="kpis">
    <?php foreach (['people' => 'viewers_seen', 'views' => 'views', 'new' => 'viewer', 'claims' => 'claimed', 'codes' => 'code_uses_kpi'] as $field => $label): ?>
        <div class="kpi"><span class="kpi-label"><?= e($T('kpi_' . $label)) ?></span><span class="kpi-value"><?= e(StatsView::num($viewers[$field] ?? 0)) ?></span></div>
    <?php endforeach; ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('day_streamers')) ?></h2><small class="muted"><?= e($T('day_streamers_hint')) ?></small></div>
    <?php if ($rows === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table usage-day" data-sortable data-table="usage_day">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="views"><?= e($T('col_pages')) ?></th>
                    <?php foreach ($cols as $c): ?>
                        <th data-col="<?= $c ?>" class="num" title="<?= e($T('d_' . $c . '_long')) ?>"><?= e($T('d_' . $c)) ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="views" data-sort="<?= (int) $r['views'] ?>">
                            <?= (int) $r['views'] === 0 ? '<span class="muted">·</span>' : '<strong>' . e(StatsView::num($r['views'])) . '</strong>' ?>
                            <?php if ($r['areas']): ?>
                                <small class="muted block"><?= e(implode(', ', array_map(static function (string $part): string {
                                    [$area, $hits] = array_pad(explode(' ', $part, 2), 2, '');
                                    return UsageView::label('area', $area) . ' ' . $hits;
                                }, explode(', ', (string) $r['areas'])))) ?></small>
                            <?php endif; ?>
                        </td>
                        <?php foreach ($cols as $c): ?>
                            <td data-col="<?= $c ?>" class="num<?= (int) $r[$c] > 0 && (int) $r[$c] === $max[$c] ? ' usage-peak' : '' ?><?= (int) $r[$c] === 0 ? ' muted' : '' ?>"><?= (int) $r[$c] === 0 ? '·' : e(StatsView::num($r[$c])) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
