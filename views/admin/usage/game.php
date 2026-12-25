<?php
/**
 * Administration → Usage → Game: battle draws in giveaways and the players
 * in them, viewers changing their looks, cosmetics granted, how often the
 * games ask for players' looks (per channel), the game versions in use,
 * and the channels drawing with the game the most.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T  = UsageView::t(...);
$s  = $report['series'];
$k  = $report['kpis'];
$to = $report['totals'];
$since = $to['lookups_since'];
$maxDraws = max(1, ...array_map('intval', array_column($report['top'], 'draws') ?: [0]));
$maxItems = max(1, ...array_map('intval', array_column($report['channels'], 'items') ?: [0]));
$grants = [];
foreach ($report['grants'] as $g) {
    $grants[$g['kind']][$g['source']] = (int) $g['n'];
}
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<section class="kpis">
    <?= UsageView::kpi('draws', $k['draws'], $s['draws'], sprintf($T('per_draw_sub'), StatsView::num((float) $to['winners_per_draw'], 'dec'))) ?>
    <?= UsageView::kpi('game_channels', $k['channels']) ?>
    <?= UsageView::kpi('looks', $k['looks'], $s['looks'], sprintf($T('profiles_sub'), StatsView::num($to['profiles']))) ?>
    <?= UsageView::kpi('grants', $k['grants'], [], sprintf($T('owners_sub'), StatsView::num($to['owners'])), url('/admin/cosmetics')) ?>
    <?= UsageView::kpi('lookups', $k['lookups'], $s['lookups'], $since === null ? $T('log_starts') : sprintf($T('since_sub'), fmt_date((string) $since)), null, $since !== null && $since <= $stats->before()) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?= UsageView::chart($stats, $tab, [
        ['name' => $T('view_draws'), 'series' => [
            StatsView::series($T('s_draws'), $s['draws'], ['type' => 'bar', 'color' => 'ink']),
            StatsView::series($T('s_players'), $s['players'], ['axis' => 'right', 'color' => 'purple']),
        ]],
        ['name' => $T('view_players'), 'series' => [
            StatsView::series($T('s_looks'), $s['looks'], ['type' => 'bar', 'color' => 'ok']),
            StatsView::series($T('s_visits'), $s['visits'], ['axis' => 'right', 'color' => 'warn']),
            StatsView::series($T('s_lookups'), $s['lookups'], ['axis' => 'right', 'color' => 'purple']),
        ]],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('cosmetics')) ?></h2><small class="muted"><?= e(sprintf($T('code_uses'), StatsView::num($to['code_uses']))) ?></small></div>
        <?php if ($grants === []): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <?php foreach ($grants as $kind => $bySource): ?>
                <h3 class="usage-sub"><?= e(UsageView::label('cosmetic', (string) $kind)) ?></h3>
                <?= UsageView::split($bySource, 'source', ['code' => 'ok', 'admin' => 'purple']) ?>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if ($report['versions'] !== []): ?>
            <h3 class="usage-sub"><?= e($T('versions')) ?></h3>
            <?= UsageView::split($report['versions'], 'version') ?>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('lookup_channels')) ?></h2><small class="muted"><?= e($T('lookup_channels_hint')) ?></small></div>
        <?php if ($report['channels'] === []): ?>
            <p class="empty"><?= e($since === null ? $T('log_starts') : $T('nothing')) ?></p>
        <?php else: ?>
            <ul class="bar-list rank">
                <?php foreach ($report['channels'] as $c): ?>
                    <li><span><?= e($c['channel'] !== '' ? $c['channel'] : $T('no_channel')) ?></span><?= StatsView::bar((float) $c['items'], $maxItems, sprintf($T('lookup_line'), StatsView::num($c['items']), StatsView::num($c['hits'])), 'purple') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_game')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_game">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="draws"><?= e($T('s_draws')) ?></th>
                    <th data-col="winners" class="num"><?= e($T('s_players')) ?></th>
                    <th data-col="giveaways" class="num"><?= e($T('s_giveaways')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="draws" data-sort="<?= (int) $r['draws'] ?>"><?= StatsView::bar((float) $r['draws'], $maxDraws, StatsView::num($r['draws'])) ?></td>
                        <td data-col="winners" class="num"><?= e(StatsView::num($r['winners'])) ?></td>
                        <td data-col="giveaways" class="num"><?= e(StatsView::num($r['giveaways'])) ?></td>
                        <td data-col="last" data-sort="<?= e((string) $r['last']) ?>"><?= e(UsageView::when($r['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
