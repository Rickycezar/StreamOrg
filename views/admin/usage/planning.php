<?php
/**
 * Administration → Usage → Planning: contents and lives created, streamed,
 * cancelled and sent to Twitch; how close streams start and last to the
 * plan; what lives carry; when contents are scheduled; and the streamers
 * who plan the most, each opening their account or their contents.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T  = UsageView::t(...);
$s  = $report['series'];
$k  = $report['kpis'];
$tm = $report['timing'];
$lv = $report['lives'];
$tracked = (int) $tm['on_time'] + (int) $tm['late'] + (int) $tm['early'];
$lengths = (int) $tm['length_ok'] + (int) $tm['length_over'] + (int) $tm['length_under'];
$allLives = (int) $lv['saved'] + (int) $lv['auto'];
$maxCreated = max(1, ...array_map('intval', array_column($report['top'], 'created') ?: [0]));
$doneRate = $k['done'][0] + $k['cancelled'][0] > 0 ? sprintf($T('cancel_rate'), StatsView::num(StatsView::share($k['cancelled'][0], $k['done'][0] + $k['cancelled'][0]), 'pct')) : '';
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<section class="kpis">
    <?= UsageView::kpi('created', $k['created'], $s['created'], sprintf($T('undated_sub'), StatsView::num($report['undated'])), url('/admin/data/content')) ?>
    <?= UsageView::kpi('done', $k['done'], $s['status']['done'], $doneRate, url('/admin/data/content?status=done')) ?>
    <?= UsageView::kpi('cancelled', $k['cancelled'], $s['status']['cancelled'] ?? [], '', url('/admin/data/content?status=cancelled')) ?>
    <?= UsageView::kpi('lives', $k['lives'], $s['lives']) ?>
    <?= UsageView::kpi('pushed', $k['pushed'], $s['pushed'], $k['done'][0] > 0 ? UsageView::share($k['pushed'][0], $k['done'][0]) : '') ?>
    <?= UsageView::kpi('planners', $k['planners']) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?= UsageView::chart($stats, $tab, [
        ['name' => $T('view_scheduled'), 'series' => [
            StatsView::series($T('status_done'), $s['status']['done'], ['type' => 'bar', 'color' => 'ok', 'stack' => 'st']),
            StatsView::series($T('status_planned'), $s['status']['planned'], ['type' => 'bar', 'color' => 'soft', 'stack' => 'st']),
            StatsView::series($T('status_cancelled'), $s['status']['cancelled'], ['type' => 'bar', 'color' => 'danger', 'stack' => 'st']),
            StatsView::series($T('s_pushed'), $s['pushed'], ['axis' => 'right', 'color' => 'purple']),
        ]],
        ['name' => $T('view_created'), 'series' => [
            StatsView::series($T('s_created'), $s['created'], ['type' => 'bar', 'color' => 'ink']),
            StatsView::series($T('s_lives'), $s['lives'], ['axis' => 'right', 'color' => 'warn']),
        ]],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('timing')) ?></h2><small class="muted"><?= e($T('timing_hint')) ?></small></div>
        <h3 class="usage-sub"><?= e($T('timing_start')) ?></h3>
        <?= UsageView::split(['on_time' => (int) $tm['on_time'], 'late' => (int) $tm['late'], 'early' => (int) $tm['early'], 'untracked' => (int) $tm['untracked']], 'timing', ['on_time' => 'ok', 'late' => 'warn', 'early' => 'purple', 'untracked' => 'muted']) ?>
        <?php if ($tracked > 0): ?>
            <p class="small muted usage-note"><?= e(sprintf($T('avg_delay'), StatsView::num(abs((float) $tm['avg_delay']), 'dec'), $T((float) $tm['avg_delay'] >= 0 ? 'later' : 'earlier'))) ?></p>
        <?php endif; ?>
        <h3 class="usage-sub"><?= e($T('timing_length')) ?></h3>
        <?php if ($lengths === 0): ?>
            <p class="empty small"><?= e($T('no_lengths')) ?></p>
        <?php else: ?>
            <?= UsageView::split(['length_ok' => (int) $tm['length_ok'], 'length_over' => (int) $tm['length_over'], 'length_under' => (int) $tm['length_under']], 'timing', ['length_ok' => 'ok', 'length_over' => 'warn', 'length_under' => 'purple']) ?>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('lives_card')) ?></h2><small class="muted"><?= e($T('lives_card_hint')) ?></small></div>
        <?php if ($allLives === 0): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <?= UsageView::split(['saved' => (int) $lv['saved'], 'auto' => (int) $lv['auto']], 'lives', ['saved' => 'ink', 'auto' => 'soft']) ?>
            <ul class="bar-list usage-facts">
                <?php foreach (['titled', 'category', 'tags', 'pinned'] as $f): ?>
                    <li><span><?= e($T('lives_' . $f)) ?></span><?= StatsView::bar((float) $lv[$f], $allLives, UsageView::share((float) $lv[$f], $allLives), 'purple') ?></li>
                <?php endforeach; ?>
                <li><span><?= e($T('lives_per')) ?></span><strong><?= e(StatsView::num((int) $lv['contents'] / $allLives, 'dec')) ?></strong></li>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('heat_planning')) ?></h2><small class="muted"><?= e($T('heat_planning_hint')) ?></small></div>
    <?= StatsView::heatmap($report['heat'], 'ui.usage.heat_contents', 'ui.usage.nothing', 'int') ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_planners')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_planning">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="created"><?= e($T('s_created')) ?></th>
                    <th data-col="done" class="num"><?= e($T('status_done')) ?></th>
                    <th data-col="lives" class="num"><?= e($T('s_lives')) ?></th>
                    <th data-col="pushed" class="num"><?= e($T('s_pushed')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                    <th data-col="open"></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="created" data-sort="<?= (int) $r['created'] ?>"><?= StatsView::bar((float) $r['created'], $maxCreated, StatsView::num($r['created'])) ?></td>
                        <td data-col="done" class="num"><?= e(StatsView::num($r['done'])) ?></td>
                        <td data-col="lives" class="num"><?= e(StatsView::num($r['lives'])) ?></td>
                        <td data-col="pushed" class="num"><?= e(StatsView::num($r['pushed'])) ?></td>
                        <td data-col="last" data-sort="<?= e((string) $r['last']) ?>"><?= e(UsageView::when($r['last'])) ?></td>
                        <td data-col="open"><a class="btn small" href="<?= e(url('/admin/data/content?user=' . (int) $r['id'])) ?>"><?= e($T('open_contents')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
