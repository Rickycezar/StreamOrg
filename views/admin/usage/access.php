<?php
/**
 * Administration → Usage → Access: page views of streamers and viewers,
 * the people behind them, sign-ins and failed ones, the areas used, the
 * devices of the open sessions, when people are active, and the accounts
 * using StreamOrg the most.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T = UsageView::t(...);
$s = $report['series'];
$k = $report['kpis'];
$since  = $report['since'];
$logged = $since !== null && $since <= $stats->before();
$maxHits = max(1, ...array_map('intval', array_column($report['areas'], 'hits') ?: [0]));
$maxTop  = max(1, ...array_map('intval', array_column($report['top'], 'hits') ?: [0]));
$byArea  = array_filter($s['area'], static fn (array $v): bool => array_sum($v) > 0);
uasort($byArea, static fn (array $x, array $y): int => array_sum($y) <=> array_sum($x));
$shown   = array_slice($byArea, 0, 6, true);
$rest    = array_slice($byArea, 6, null, true);
$areaColors = ['ink', 'purple', 'ok', 'warn', 'soft', 'danger'];
$areaSeries = [];
$i = 0;
foreach ($shown as $area => $values) {
    $areaSeries[] = StatsView::series(UsageView::label('area', $area), $values, ['type' => 'bar', 'color' => $areaColors[$i++], 'stack' => 'area']);
}
if ($rest !== []) {
    $areaSeries[] = StatsView::series($T('area_rest'), array_map(static fn (...$v) => array_sum($v), ...array_values($rest)), ['type' => 'bar', 'color' => 'muted', 'stack' => 'area']);
}
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<p class="muted small stats-note">
    <?= e($since === null ? $T('log_starts_long') : sprintf($T('log_since'), fmt_date((string) $since))) ?>
    · <?= e(sprintf($T('online_now'), StatsView::num($report['online']))) ?>
</p>

<section class="kpis">
    <?= UsageView::kpi('views', $k['views'], array_map(static fn ($a, $b) => $a + $b, $s['streamer_views'], $s['viewer_views']), '', null, $logged) ?>
    <?= UsageView::kpi('streamers_seen', $k['streamers'], $s['streamers'], '', url('/admin/users'), $logged) ?>
    <?= UsageView::kpi('viewers_seen', $k['viewers'], $s['viewers'], '', null, $logged) ?>
    <?= UsageView::kpi('logins', $k['logins'], $s['logins']) ?>
    <?= UsageView::kpi('failed', $k['failed'], $s['failed'], '', null, false) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?= UsageView::chart($stats, $tab, array_values(array_filter([
        ['name' => $T('view_views'), 'series' => [
            StatsView::series($T('s_streamer_views'), $s['streamer_views'], ['type' => 'bar', 'color' => 'ink', 'stack' => 'v']),
            StatsView::series($T('s_viewer_views'), $s['viewer_views'], ['type' => 'bar', 'color' => 'purple', 'stack' => 'v']),
        ]],
        ['name' => $T('view_people'), 'series' => [
            StatsView::series($T('s_streamers'), $s['streamers'], ['type' => 'bar', 'color' => 'ink', 'total' => 'max']),
            StatsView::series($T('s_viewer_people'), $s['viewers'], ['axis' => 'right', 'color' => 'purple', 'total' => 'max']),
        ]],
        $areaSeries === [] ? null : ['name' => $T('view_areas'), 'series' => $areaSeries],
        ['name' => $T('view_logins'), 'series' => [
            StatsView::series($T('s_logins'), $s['logins'], ['type' => 'bar', 'color' => 'ok']),
            StatsView::series($T('s_viewer_logins'), $s['viewer_logins'], ['color' => 'purple']),
            StatsView::series($T('s_failed'), $s['failed'], ['color' => 'danger']),
        ]],
    ]))) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('areas')) ?></h2><small class="muted"><?= e($T('areas_hint')) ?></small></div>
        <?php if ($report['areas'] === []): ?>
            <p class="empty"><?= e($T('log_starts_long')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach ($report['areas'] as $a): ?>
                    <li><span><?= e(UsageView::label('area', (string) $a['key'])) ?></span><?= StatsView::bar((float) $a['hits'], $maxHits, sprintf($T('area_line'), StatsView::num($a['hits']), StatsView::num($a['people']))) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('devices')) ?></h2><small class="muted"><?= e($T('devices_hint')) ?></small></div>
        <?php if ($report['devices'] === []): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <?php $maxDev = max($report['devices']); ?>
            <ul class="bar-list">
                <?php foreach ($report['devices'] as $agent => $n): ?>
                    <li><span><?= e((string) $agent) ?></span><?= StatsView::bar((float) $n, (float) $maxDev, StatsView::num($n), 'purple') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('heat_access')) ?></h2><small class="muted"><?= e($T('heat_access_hint')) ?></small></div>
    <?= StatsView::heatmap($report['heat'], 'ui.usage.heat_actions', 'ui.usage.nothing', 'int') ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_access')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($since === null ? $T('log_starts_long') : $T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_access">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="hits"><?= e($T('kpi_views')) ?></th>
                    <th data-col="days" class="num"><?= e($T('col_days')) ?></th>
                    <th data-col="area"><?= e($T('col_area')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="hits" data-sort="<?= (int) $r['hits'] ?>"><?= StatsView::bar((float) $r['hits'], $maxTop, StatsView::num($r['hits'])) ?></td>
                        <td data-col="days" class="num"><?= e(StatsView::num($r['days'])) ?></td>
                        <td data-col="area"><?= e(UsageView::label('area', (string) $r['area'])) ?></td>
                        <td data-col="last" data-sort="<?= e((string) $r['last']) ?>"><?= e(UsageView::when($r['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
