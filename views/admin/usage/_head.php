<?php
/**
 * The top of every Administration → Usage screen: the title and period,
 * the "include administrators" switch, the period choice and the tabs.
 *
 * @var string $tab @var UsageStats $stats @var string $path the screen's own address
 */
$T    = UsageView::t(...);
$here = UsageController::TABS[$tab] ?? '/admin/usage';
?>
<div class="stats-head usage-head">
    <div class="stats-title-block">
        <h1><?= e($T('title')) ?></h1>
        <p class="muted small stats-status">
            <?= e(sprintf($T('period_line'), fmt_date($stats->from()), $stats->days)) ?>
            · <?= e($T($stats->unit === 'week' ? 'per_week' : 'per_day')) ?>
            <?php if (!$stats->admins): ?> · <span class="badge"><?= e($T('admins_out')) ?></span><?php endif; ?>
        </p>
    </div>
    <div class="stats-controls">
        <a class="switch<?= $stats->admins ? ' on' : '' ?>" role="switch" aria-checked="<?= $stats->admins ? 'true' : 'false' ?>"
           href="<?= e(UsageView::url($here, $stats, ['admins' => $stats->admins ? '0' : '1'])) ?>" title="<?= e($T('admins_hint')) ?>">
            <span class="switch-track"><span class="switch-thumb"></span></span><?= e($T('admins_in')) ?>
        </a>
        <?= View::partial('partials/stats_periods', ['days' => $stats->days, 'periods' => UsageStats::PERIODS, 'link' => static fn (int $d): string => url($here . '?days=' . $d)]) ?>
    </div>
</div>

<nav class="page-tabs stats-nav usage-tabs" aria-label="<?= e($T('tabs')) ?>">
    <?php foreach (UsageController::TABS as $key => $path): ?>
        <a href="<?= e(UsageView::url($path, $stats)) ?>" class="<?= $tab === $key ? 'active' : '' ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= e($T('tab_' . $key)) ?></a>
    <?php endforeach; ?>
</nav>
