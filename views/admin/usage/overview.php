<?php
/**
 * Administration → Usage → Overview: streamers active, sign-ups and page
 * views over the period, which parts of StreamOrg streamers use (each
 * opening its own tab), and the most active accounts.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T   = UsageView::t(...);
$s   = $report['series'];
$k   = $report['kpis'];
$tot = $report['totals'];
$logged = $tot['log_since'] !== null;
$maxAdoption = max(1, ...array_column($report['adoption'], 'ever'));
$tabOf = ['planning' => 'planning', 'lives' => 'planning', 'vault' => 'vault', 'giveaways' => 'giveaways', 'bot' => 'bot', 'overlays' => 'bot', 'collabs' => 'planning', 'game' => 'game'];
$maxDays = max(1, ...array_map('intval', array_column($report['top'], 'days') ?: [0]));
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<section class="kpis">
    <?= UsageView::kpi('active', $k['active'], $s['active'], sprintf($T('active_sub'), StatsView::num($tot['active_today']), StatsView::num($tot['active_week']))) ?>
    <?= UsageView::kpi('people', $k['people'], $s['people'], sprintf($T('accounts_sub'), StatsView::num($tot['accounts'])), url('/admin/users')) ?>
    <?= UsageView::kpi('viewer', $k['viewer'], $s['viewers'], sprintf($T('viewers_sub'), StatsView::num($tot['viewers']))) ?>
    <?= UsageView::kpi('views', $k['views'], $s['views'], $logged ? '' : $T('log_starts'), UsageView::url('/admin/usage/access', $stats), $logged && $tot['log_since'] <= $stats->before()) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?= UsageView::chart($stats, $tab, [
        ['name' => $T('view_activity'), 'series' => [
            StatsView::series($T('s_active'), $s['active'], ['type' => 'bar', 'color' => 'ink', 'total' => 'max']),
            StatsView::series($T('s_views'), $s['views'], ['axis' => 'right', 'color' => 'purple']),
        ]],
        ['name' => $T('view_signups'), 'series' => [
            StatsView::series($T('s_people'), $s['people'], ['type' => 'bar', 'color' => 'ok', 'stack' => 'new']),
            StatsView::series($T('s_viewers'), $s['viewers'], ['type' => 'bar', 'color' => 'purple', 'stack' => 'new']),
        ]],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('adoption')) ?></h2><small class="muted"><?= e($T('adoption_hint')) ?></small></div>
        <ul class="bar-list usage-adoption">
            <?php foreach ($report['adoption'] as $a): ?>
                <li>
                    <a href="<?= e(UsageView::url(UsageController::TABS[$tabOf[$a['key']]], $stats)) ?>"><?= e($T('part_' . $a['key'])) ?></a>
                    <span class="usage-double">
                        <?= StatsView::bar($a['period'], $maxAdoption, sprintf($T('adoption_period'), StatsView::num($a['period']))) ?>
                        <small class="muted"><?= e(sprintf($T('adoption_ever'), StatsView::num($a['ever']))) ?></small>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('top_active')) ?></h2><small class="muted"><?= e($T('top_active_hint')) ?></small></div>
        <?php if ($report['top'] === []): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <ul class="bar-list rank">
                <?php foreach ($report['top'] as $r): ?>
                    <li><span><?= UsageView::person($r) ?></span><?= StatsView::bar((float) $r['days'], $maxDays, sprintf($T('days_active'), StatsView::num($r['days'])) . ' · ' . UsageView::when($r['last']), 'ok') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
