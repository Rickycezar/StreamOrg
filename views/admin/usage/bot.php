<?php
/**
 * Administration → Usage → Chat bot: what the bot did per day (shoutouts,
 * watch streaks, commands, timed messages, clips) and its problems, which
 * of its features channels set up, overlays by type, and the channels it
 * worked for the most.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T  = UsageView::t(...);
$s  = $report['series'];
$k  = $report['kpis'];
$su = $report['setup'];
$compare = $report['since'] !== null && $report['since'] !== false && (string) $report['since'] <= $stats->before();
$colors  = ['shoutout' => 'ink', 'streak' => 'purple', 'command' => 'ok', 'timer' => 'soft', 'clip' => 'warn', 'other' => 'muted'];
$actions = array_map(static fn (...$v) => array_sum($v), ...array_values(array_intersect_key($s, $colors)));
$maxActions = max(1, ...array_map('intval', array_column($report['top'], 'actions') ?: [0]));
$joined = max(1, (int) $su['joined']);
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<?php if ($report['since']): ?>
    <p class="muted small stats-note"><?= e(sprintf($T('bot_since'), fmt_date((string) $report['since']))) ?></p>
<?php endif; ?>

<section class="kpis">
    <?= UsageView::kpi('actions', $k['actions'], $actions, '', null, $compare) ?>
    <?= UsageView::kpi('bot_channels', $k['channels'], [], sprintf($T('bot_enabled_sub'), StatsView::num($su['enabled'])), url('/admin/bot'), $compare) ?>
    <?= UsageView::kpi('clips', $k['clips'], $s['clip'] ?? [], sprintf($T('clip_users_sub'), StatsView::num($su['clip_users'])), null, $compare) ?>
    <?= UsageView::kpi('problems', $k['problems'], $s['problem'] ?? [], $k['actions'][0] > 0 ? UsageView::share($k['problems'][0], $k['actions'][0] + $k['problems'][0]) : '', url('/admin/bot'), false) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?php
    $series = [];
    foreach ($colors as $kind => $color) {
        $series[] = StatsView::series($T('bot_' . $kind), $s[$kind] ?? [], ['type' => 'bar', 'color' => $color, 'stack' => 'bot']);
    }
    $series[] = StatsView::series($T('bot_problem'), $s['problem'] ?? [], ['axis' => 'right', 'color' => 'danger']);
    ?>
    <?= UsageView::chart($stats, $tab, [['name' => $T('view_bot'), 'series' => $series]]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('bot_mix')) ?></h2></div>
        <?= UsageView::split(array_diff_key($report['perKind'], ['problem' => 0]), 'bot', $colors) ?>
        <h3 class="usage-sub"><?= e($T('bot_setup')) ?></h3>
        <ul class="bar-list usage-facts">
            <li><span><?= e($T('setup_enabled')) ?></span><?= StatsView::bar((float) $su['enabled'], $joined, UsageView::share((float) $su['enabled'], (float) $su['joined']), 'ok') ?></li>
            <li><span><?= e($T('setup_commands')) ?></span><?= StatsView::bar((float) $su['commands_users'], $joined, sprintf($T('setup_count'), StatsView::num($su['commands_users']), StatsView::num($su['commands']))) ?></li>
            <li><span><?= e($T('setup_timers')) ?></span><?= StatsView::bar((float) $su['timers_users'], $joined, sprintf($T('setup_count'), StatsView::num($su['timers_users']), StatsView::num($su['timers']))) ?></li>
            <li><span><?= e($T('setup_auto_so')) ?></span><?= StatsView::bar((float) $su['auto_so'], $joined, StatsView::num($su['auto_so'])) ?></li>
            <li><span><?= e($T('setup_raid_so')) ?></span><?= StatsView::bar((float) $su['raid_so'], $joined, StatsView::num($su['raid_so'])) ?></li>
            <li><span><?= e($T('setup_clips')) ?></span><?= StatsView::bar((float) $su['clip_users'], $joined, StatsView::num($su['clip_users'])) ?></li>
        </ul>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('overlays')) ?></h2><a class="btn small" href="<?= e(url('/admin/overlays')) ?>"><?= e(__('ui.nav.overlays')) ?></a></div>
        <?php if ($report['overlays'] === []): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <?php $maxUsers = max(1, ...array_map('intval', array_column($report['overlays'], 'users'))); ?>
            <table class="stats-table compact">
                <thead><tr><th><?= e($T('col_type')) ?></th><th><?= e($T('col_streamers')) ?></th><th class="num"><?= e($T('col_overlays')) ?></th><th class="num"><?= e($T('col_enabled')) ?></th><th class="num" title="<?= e($T('col_seen_hint')) ?>"><?= e($T('col_seen')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['overlays'] as $o): ?>
                    <tr>
                        <td><?= e(__('ui.overlay_type.' . $o['key']) !== 'ui.overlay_type.' . $o['key'] ? __('ui.overlay_type.' . $o['key']) : $o['key']) ?></td>
                        <td><?= StatsView::bar((float) $o['users'], $maxUsers, StatsView::num($o['users']), 'purple') ?></td>
                        <td class="num"><?= e(StatsView::num($o['overlays'])) ?></td>
                        <td class="num"><?= e(StatsView::num($o['enabled'])) ?></td>
                        <td class="num"><?= e(StatsView::num($o['seen'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_bot')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_bot">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_channel')) ?></th>
                    <th data-col="actions"><?= e($T('kpi_actions')) ?></th>
                    <?php foreach (['shoutout', 'streak', 'command', 'timer', 'problem'] as $kind): ?>
                        <th data-col="<?= $kind ?>" class="num"><?= e($T('bot_' . $kind)) ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="actions" data-sort="<?= (int) $r['actions'] ?>"><?= StatsView::bar((float) $r['actions'], $maxActions, StatsView::num($r['actions'])) ?></td>
                        <?php foreach (['shoutout', 'streak', 'command', 'timer', 'problem'] as $kind): ?>
                            <td data-col="<?= $kind ?>" class="num<?= $kind === 'problem' && (int) $r[$kind] > 0 ? ' warn' : '' ?>"><?= e(StatsView::num($r[$kind])) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
