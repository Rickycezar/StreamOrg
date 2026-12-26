<?php
/**
 * StreamOrg's numbers across every channel, beside the streamer's own:
 * what is typical, when channels are live, and the categories several of
 * them stream. Nothing here names or describes another channel
 * (GlobalStats).
 *
 * @var array $global @var int $days @var StatsLinks $links @var list<array> $channels @var int $channel
 */
$G    = static fn (string $key): string => __('ui.global_stats.' . $key);
$own  = $global['own'];
$sign = static fn (?float $v): string => $v === null ? '—' : ($v > 0 ? '+' : '') . StatsView::num(round($v), 'int') . '%';
$tone = static fn (?float $v): string => $v === null || abs($v) < 5 ? '' : ($v > 0 ? ' up' : ' down');
?>
<?= View::partial('stats/_nav', ['active' => 'global', 'days' => $days, 'links' => $links, 'channels' => $channels, 'current' => $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1><?= e($G('title')) ?></h1>
        <p class="muted small stats-status"><?= e(sprintf($G('period'), fmt_date($global['from']->format('Y-m-d')), fmt_date($global['to']->modify('-1 day')->format('Y-m-d')))) ?></p>
    </div>
</div>

<p class="muted"><?= e($G('explain')) ?></p>

<?php if ($global['channels'] === null): ?>
    <section class="card stats-card"><p class="empty"><?= e(sprintf($G('too_few'), GlobalStats::MIN_CHANNELS)) ?></p></section>
<?php else: ?>
    <h2 class="section-title"><?= e(sprintf($G('typical'), $global['channels'])) ?></h2>
    <section class="kpis">
        <?php foreach (GlobalStats::NUMBERS as $key => [$format]): if ($global['numbers'][$key] !== null): ?>
            <?= StatsView::kpi($G($key), $global['numbers'][$key], null, $format, [], $G($key . '_hint'),
                ($own[$key] ?? null) !== null ? sprintf($G('yours'), StatsView::num($own[$key], $format === 'int' ? 'dec' : $format)) : '') ?>
        <?php endif; endforeach; ?>
    </section>
    <?php if ($own === null): ?>
        <p class="muted small stats-note"><?= e(sprintf($G('own_missing'), GlobalStats::MIN_STREAMS)) ?></p>
    <?php endif; ?>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($G('heat')) ?></h2><small class="muted"><?= e($G('heat_hint')) ?></small></div>
        <?= StatsView::heatmap($global['heat'], 'ui.global_stats.heat_cell', 'ui.global_stats.heat_none', 'pct', 'ui.global_stats.heat_few') ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($G('categories')) ?></h2><small class="muted"><?= e($G('categories_hint')) ?></small></div>
        <?php if ($global['categories'] === []): ?>
            <p class="empty"><?= e(sprintf($G('no_categories'), GlobalStats::MIN_CHANNELS)) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="stats-table" data-sortable data-table="global_stats_categories">
                    <thead><tr>
                        <th data-col="category"><?= e($G('category')) ?></th>
                        <th data-col="channels" class="num"><?= e($G('channels')) ?></th>
                        <th data-col="lift" class="num"><?= e($G('lift')) ?></th>
                        <th data-col="own" class="num"><?= e($G('own')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($global['categories'] as $c): ?>
                        <tr>
                            <td data-col="category" data-card-title><?= game_name($c['category']) ?></td>
                            <td data-col="channels" class="num"><?= e($c['channels']) ?></td>
                            <td data-col="lift" class="num" data-sort="<?= e((string) ($c['lift'] ?? -1000)) ?>"><span class="delta<?= $tone($c['lift']) ?>"><?= e($sign($c['lift'])) ?></span></td>
                            <td data-col="own" class="num cell-last" data-sort="<?= e((string) ($c['own'] ?? -1000)) ?>"><?= e($sign($c['own'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted small"><?= e(sprintf($G('categories_note'), GlobalStats::MIN_CHANNELS)) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>
