<?php
/**
 * Administration → Usage → Giveaways: giveaways created and drawn, winners
 * and claims over the period; how winners end (claimed, waiting, expired,
 * cancelled); how giveaways are run (entry, winner choice, options); and
 * the streamers running the most, each opening their account.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T = UsageView::t(...);
$s = $report['series'];
$k = $report['kpis'];
$w = $report['winners'];
$o = $report['options'];
$maxG = max(1, ...array_map('intval', array_column($report['top'], 'giveaways') ?: [0]));
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<section class="kpis">
    <?= UsageView::kpi('g_created', $k['created'], $s['created']) ?>
    <?= UsageView::kpi('drawn', $k['drawn']) ?>
    <?= UsageView::kpi('winners', $k['winners'], $s['winners'], sprintf($T('people_sub'), StatsView::num($w['people'])), url('/admin/winners')) ?>
    <?= UsageView::kpi('claimed', $k['claimed'], $s['claimed'], (int) $w['total'] > 0 ? UsageView::share((float) $w['claimed'], (float) $w['total']) : '') ?>
    <?= UsageView::kpi('hosts', $k['hosts']) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?= UsageView::chart($stats, $tab, [
        ['name' => $T('view_giveaways'), 'series' => [
            StatsView::series($T('s_giveaways'), $s['created'], ['type' => 'bar', 'color' => 'ink']),
            StatsView::series($T('s_winners'), $s['winners'], ['axis' => 'right', 'color' => 'purple']),
            StatsView::series($T('s_claimed'), $s['claimed'], ['axis' => 'right', 'color' => 'ok']),
        ]],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('winners_end')) ?></h2><small class="muted"><?= e($T('winners_end_hint')) ?></small></div>
        <?= UsageView::split(['claimed' => (int) $w['claimed'], 'waiting' => (int) $w['waiting'], 'expired' => (int) $w['expired'], 'cancelled' => (int) $w['cancelled']], 'win', ['claimed' => 'ok', 'waiting' => 'warn', 'expired' => 'danger', 'cancelled' => 'muted']) ?>
        <ul class="bar-list usage-facts">
            <li><span><?= e($T('claim_time')) ?></span><strong><?= e((float) $w['claim_hours'] > 0 ? StatsView::num((float) $w['claim_hours'], 'hours') : '—') ?></strong></li>
            <li><span><?= e($T('entrants')) ?></span><strong><?= e((float) $w['entrants'] > 0 ? StatsView::num((float) $w['entrants'], 'dec') : '—') ?></strong></li>
        </ul>
    </section>
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('how_run')) ?></h2></div>
        <h3 class="usage-sub"><?= e($T('entry')) ?></h3>
        <?= UsageView::split($report['entry'], 'entry') ?>
        <h3 class="usage-sub"><?= e($T('mode')) ?></h3>
        <?= UsageView::split($report['mode'], 'wmode') ?>
        <h3 class="usage-sub"><?= e($T('g_status')) ?></h3>
        <?= UsageView::split($report['status'], 'gstatus', ['finished' => 'ok', 'open' => 'ink', 'planned' => 'soft', 'closed' => 'purple', 'cancelled' => 'muted']) ?>
        <?php if ((int) $o['total'] > 0): ?>
            <ul class="bar-list usage-facts">
                <?php foreach (['keyword', 'surprise', 'direct', 'badges', 'custom'] as $f): ?>
                    <li><span><?= e($T('opt_' . $f)) ?></span><?= StatsView::bar((float) $o[$f], (float) $o['total'], UsageView::share((float) $o[$f], (float) $o['total']), 'purple') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_giveaways')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_giveaways">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="giveaways"><?= e($T('s_giveaways')) ?></th>
                    <th data-col="winners" class="num"><?= e($T('s_winners')) ?></th>
                    <th data-col="claimed" class="num"><?= e($T('s_claimed')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="giveaways" data-sort="<?= (int) $r['giveaways'] ?>"><?= StatsView::bar((float) $r['giveaways'], $maxG, StatsView::num($r['giveaways'])) ?></td>
                        <td data-col="winners" class="num"><?= e(StatsView::num($r['winners'])) ?></td>
                        <td data-col="claimed" class="num"><?= e(StatsView::num($r['claimed'])) ?><?= (int) $r['winners'] > 0 ? ' <small class="muted">' . e(StatsView::num(StatsView::share((float) $r['claimed'], (float) $r['winners']), 'pct')) . '</small>' : '' ?></td>
                        <td data-col="last" data-sort="<?= e((string) $r['last']) ?>"><?= e(UsageView::when($r['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
