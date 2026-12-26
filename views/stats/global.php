<?php
/**
 * StreamOrg's numbers across every channel, beside the streamer's own:
 * averages, when channels are live, and the categories they stream. No
 * other channel is named (GlobalStats).
 *
 * @var array $global @var array $twitch how Twitch does in the same categories (TwitchLevel::page())
 * @var int $days @var StatsLinks $links @var list<array> $channels @var int $channel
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

<?php if (!$global['any']): ?>
    <section class="card stats-card"><p class="empty"><?= e($G('none')) ?></p></section>
<?php else: ?>
    <h2 class="section-title"><?= e($G('average')) ?></h2>
    <section class="kpis">
        <?php foreach (GlobalStats::NUMBERS as $key => $format): if ($global['numbers'][$key] !== null): ?>
            <?= StatsView::kpi($G($key), $global['numbers'][$key]['average'], null, $format, [], $G($key . '_hint'),
                sprintf($G('median'), StatsView::num($global['numbers'][$key]['median'], $format))
                . (($own[$key] ?? null) !== null ? ' · ' . sprintf($G('yours'), StatsView::num($own[$key], $format)) : '')) ?>
        <?php endif; endforeach; ?>
    </section>
    <?php if ($own === null): ?>
        <p class="muted small stats-note"><?= e($G('own_missing')) ?></p>
    <?php endif; ?>

    <?php $W = static fn (string $key): string => __('ui.twitch_level.' . $key); $levels = $twitch['levels'][TwitchLevel::ALL_CATEGORIES] ?? []; ?>
    <?php if (($levels['all'] ?? null) !== null): ?>
        <h2 class="section-title"><?= e($W('global_title')) ?></h2>
        <section class="kpis">
            <?php foreach (['all'] + ($twitch['portuguese'] ? [1 => 'pt'] : []) as $which): if (($level = $levels[$which]) !== null): ?>
                <?= StatsView::kpi($W('viewers_' . $which), $level['average'], null, 'dec', [], $W('viewers_hint'), sprintf($G('median'), StatsView::num($level['median'], 'dec'))) ?>
                <?= StatsView::kpi($W('streams_' . $which), $level['streams'], null, 'int', [], $W('streams_hint'), sprintf($W('watching'), StatsView::num($level['viewers']))) ?>
            <?php endif; endforeach; ?>
        </section>
        <p class="muted small stats-note"><?= e(StatsView::twitchNote($twitch['collected'])) ?></p>
    <?php endif; ?>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($G('heat')) ?></h2><small class="muted"><?= e($G('heat_hint')) ?></small></div>
        <?= StatsView::heatmap($global['heat'], 'ui.global_stats.heat_cell', 'ui.global_stats.heat_none', 'pct', 'ui.global_stats.heat_few') ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($G('categories')) ?></h2><small class="muted"><?= e($G('categories_hint')) ?></small></div>
        <?php if ($global['categories'] === []): ?>
            <p class="empty"><?= e($G('no_categories')) ?></p>
        <?php else: ?>
            <div class="table-wrap stats-scroll">
                <table class="stats-table" data-sortable data-table="global_stats_categories">
                    <thead><tr>
                        <th data-col="category"><?= e($G('category')) ?></th>
                        <th data-col="lift" class="num"><?= e($G('lift')) ?></th>
                        <th data-col="own" class="num"><?= e($G('own')) ?></th>
                        <?php if ($twitch['collected'] !== null): ?>
                            <th data-col="twitch" class="num"><?= e($W('all')) ?></th>
                            <?php if ($twitch['portuguese']): ?><th data-col="twitch_pt" class="num"><?= e($W('pt')) ?></th><?php endif; ?>
                        <?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($global['categories'] as $c): ?>
                        <tr>
                            <td data-col="category" data-card-title><?= game_name($c['category']) ?></td>
                            <td data-col="lift" class="num" data-sort="<?= e((string) ($c['lift'] ?? -1000)) ?>"><span class="delta<?= $tone($c['lift']) ?>"><?= e($sign($c['lift'])) ?></span></td>
                            <td data-col="own" class="num" data-sort="<?= e((string) ($c['own'] ?? -1000)) ?>"><?= e($sign($c['own'])) ?></td>
                            <?php if ($twitch['collected'] !== null): $level = $twitch['levels'][$c['category_id']] ?? ['all' => null, 'pt' => null]; ?>
                                <td data-col="twitch" class="num" data-sort="<?= e((string) ($level['all']['average'] ?? -1)) ?>"><?= StatsView::twitch($level['all']) ?></td>
                                <?php if ($twitch['portuguese']): ?><td data-col="twitch_pt" class="num" data-sort="<?= e((string) ($level['pt']['average'] ?? -1)) ?>"><?= StatsView::twitch($level['pt']) ?></td><?php endif; ?>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted small stats-note-inline"><?= e($G('categories_note')) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>
