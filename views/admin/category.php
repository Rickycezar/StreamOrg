<?php
/**
 * Administration → Categories → one category: on every channel or one, how
 * it did against each channel's own level (audience, new people, follows),
 * day by day, where its audience also goes, its top viewers and the lives
 * it was played in.
 *
 * @var int $days @var string $id @var ?int $channel @var list<array> $pairs @var array $info @var array $daily
 * @var list<array> $overlap @var list<array> $lives @var list<array> $viewers @var ?list<array> $switcher @var StatsLinks $links
 *
 * In the channel's own area ($links) the pairs, overlap, viewers and lives
 * are that channel's only, with no channel choice or names.
 */
$C     = static fn (string $key): string => __('ui.categories.' . $key);
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$A     = static fn (string $key): string => __('ui.audience.' . $key);
$admin = $links->isAdmin();
$here  = static function (array $change) use ($id, $days, $channel, $links): string {
    $all = array_merge(['id' => $id, 'days' => $days, 'channel' => $channel], $change);
    $cat = (string) $all['id'];
    $d   = (int) $all['days'];
    unset($all['id'], $all['days']);

    return $links->category($cat, $d, $all);
};
$chan  = static fn (int $uid): string => $links->overview($uid, $days);
$pct   = static fn (?float $v): string => $v === null ? '—' : ($v > 0 ? '+' : '') . StatsView::num($v, 'dec') . '%';
$lift  = static fn (?float $v): string => $v === null ? '<span class="muted" title="' . e(__('ui.categories.no_lift_hint')) . '">—</span>'
    : '<span class="delta ' . ($v > CategoryStats::GROWTH ? 'up' : ($v < -CategoryStats::GROWTH ? 'down' : 'flat')) . '">' . e(($v > 0 ? '+' : '') . StatsView::num($v, 'dec')) . '%</span>';
$shown = $channel === null ? $pairs : array_values(array_filter($pairs, static fn (array $p): bool => $p['user_id'] === $channel));
$maxO  = max([1, ...array_column($overlap, 'shared')]);
$maxV  = max([1, ...array_column($viewers, 'watch_hours')]);
?>
<?= $admin ? View::partial('partials/stats_nav', ['active' => 'categories', 'days' => $days]) : View::partial('stats/_nav', ['active' => 'categories', 'days' => $days, 'links' => $links, 'channels' => $channels ?? [], 'current' => (int) $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e($links->categories($days, ['channel' => $channel])) ?>">← <?= e($C('title')) ?></a>
        <h1><?= e($info['category'] ?: '—') ?></h1>
        <p class="muted small stats-status"><?= e($admin ? sprintf($C('cat_summary'), StatsView::num(count($pairs)), StatsView::num($info['lives']), fmt_datetime($info['last_at'])) : sprintf($C('cat_summary_own'), StatsView::num($info['lives']), fmt_datetime($info['last_at']))) ?></p>
    </div>
    <div class="stats-controls">
        <?php if ($admin): ?><?= View::partial('partials/category_channel_select', ['switcher' => array_values(array_filter($switcher, static fn (array $s): bool => in_array($s['user_id'], array_column($pairs, 'user_id'), true))), 'channel' => $channel, 'link' => static fn (?int $c): string => $here(['channel' => $c])]) ?><?php endif; ?>
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $here(['days' => $d])]) ?>
    </div>
</div>

<section class="insights">
    <?php if ($info['rated'] > 0): ?>
        <p class="insight tone-<?= $info['lift'] > CategoryStats::GROWTH ? 'ok' : ($info['lift'] < -CategoryStats::GROWTH ? 'warn' : 'muted') ?>">
            <?= e($info['rated'] > 1
                ? sprintf($C('verdict_many'), $info['grew'], $info['rated'], $pct($info['lift']), $pct($info['new_lift']))
                : sprintf($C('verdict_one'), $pct($info['lift']), $pct($info['new_lift']))) ?>
        </p>
    <?php else: ?>
        <p class="insight tone-muted"><?= e($C('verdict_none')) ?></p>
    <?php endif; ?>
    <?php if ($info['new_people'] > 0): ?>
        <p class="insight tone-accent"><?= e(sprintf($C('insight_found'), StatsView::num($info['new_people']), $info['came_back'] === null ? '—' : StatsView::num($info['came_back'], 'pct'))) ?></p>
    <?php endif; ?>
    <?php if ($overlap !== []): ?>
        <p class="insight tone-muted"><?= e(sprintf($C('insight_overlap'), $overlap[0]['category'], StatsView::num($overlap[0]['share'], 'pct'))) ?></p>
    <?php endif; ?>
</section>

<section class="kpis">
    <?= StatsView::kpi($C('hours'), $info['hours'], null, 'hours', $daily['hours'], '', sprintf($L('lives_count'), StatsView::num($info['lives']))) ?>
    <?= StatsView::kpi($C('people'), $info['people'], null, 'int', $daily['people']) ?>
    <?= StatsView::kpi($C('in_chat'), $info['in_chat'], null, 'dec', $daily['in_chat'], $C('in_chat_hint')) ?>
    <?= StatsView::kpi($C('new_people'), $info['new_people'], null, 'int', [], $C('new_per_h_hint'), sprintf($C('per_hour_n'), StatsView::num($info['new_per_h'], 'dec'))) ?>
    <?= StatsView::kpi($C('came_back'), (float) ($info['came_back'] ?? 0), null, 'pct', [], $C('came_back_hint')) ?>
    <?= StatsView::kpi($L('follows'), $info['follows'], null, 'int', [], '', sprintf($C('per_hour_n'), StatsView::num($info['follows_h'], 'dec'))) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($C('per_channel')) ?></h2><small class="muted"><?= e($C('per_channel_hint')) ?></small></div>
    <div class="table-wrap">
        <table class="stats-table" data-sortable data-table="category_channels">
            <thead><tr>
                <th data-col="channel"><?= e($A('channel')) ?></th>
                <th data-col="hours" class="num"><?= e($C('hours')) ?></th>
                <th data-col="share" class="num" title="<?= e($C('share_hint')) ?>"><?= e($C('share')) ?></th>
                <th data-col="in_chat" class="num"><?= e($C('in_chat')) ?></th>
                <th data-col="lift" class="num"><?= e($C('vs_normal')) ?></th>
                <th data-col="new" class="num"><?= e($C('new_per_h')) ?></th>
                <th data-col="new_lift" class="num"><?= e($C('vs_normal')) ?></th>
                <th data-col="back" class="num"><?= e($C('came_back')) ?></th>
                <th data-col="follows" class="num"><?= e($C('follows_h')) ?></th>
                <th data-col="msgs" class="num"><?= e($L('per_hour_short')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($pairs as $p): ?>
                <tr class="<?= $channel !== null && $p['user_id'] !== $channel ? 'row-idle' : '' ?>">
                    <td data-col="channel" data-card-title><?php if ($admin): ?><a href="<?= e($here(['channel' => $p['user_id']])) ?>"><strong><?= e($p['channel']) ?></strong></a> <a class="muted small" href="<?= e($chan($p['user_id'])) ?>" title="<?= e($C('open_channel')) ?>">↗</a><?php else: ?><strong><?= e($p['channel']) ?></strong><?php endif; ?></td>
                    <td data-col="hours" class="num" data-sort="<?= e((string) $p['hours']) ?>"><?= e(StatsView::num($p['hours'], 'hours')) ?> <small class="muted">· <?= e(StatsView::num($p['lives'])) ?></small></td>
                    <td data-col="share" class="num"><?= e(StatsView::num($p['share'], 'pct')) ?></td>
                    <td data-col="in_chat" class="num"><?= e(StatsView::num($p['in_chat'], 'dec')) ?> <small class="muted">/ <?= e(StatsView::num($p['base_in_chat'], 'dec')) ?></small></td>
                    <td data-col="lift" class="num" data-sort="<?= e((string) ($p['lift'] ?? -9999)) ?>"><?= $lift($p['lift']) ?></td>
                    <td data-col="new" class="num"><?= e(StatsView::num($p['new_per_h'], 'dec')) ?> <small class="muted">/ <?= e(StatsView::num($p['base_new_h'], 'dec')) ?></small></td>
                    <td data-col="new_lift" class="num" data-sort="<?= e((string) ($p['new_lift'] ?? -9999)) ?>"><?= $lift($p['new_lift']) ?></td>
                    <td data-col="back" class="num"><?= $p['new_people'] > 0 ? e(StatsView::num(StatsView::share($p['came_back'], $p['new_people']), 'pct')) : '—' ?></td>
                    <td data-col="follows" class="num"><?= e(StatsView::num($p['follows_h'], 'dec')) ?></td>
                    <td data-col="msgs" class="num cell-last"><?= e(StatsView::num($p['per_hour'], 'dec')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($L('over_time')) ?></h2></div>
    <?= StatsView::chart([
        'kind' => 'date', 'labels' => $daily['days'], 'height' => 240,
        'views' => [
            ['name' => $C('view_audience'), 'series' => [
                StatsView::series($C('hours'), $daily['hours'], ['type' => 'bar', 'axis' => 'right', 'color' => 'soft', 'format' => 'hours', 'faint' => true]),
                StatsView::series($C('in_chat'), $daily['in_chat'], ['color' => 'ink', 'format' => 'dec', 'total' => 'avg', 'area' => true]),
            ]],
            ['name' => $C('people'), 'series' => [
                StatsView::series($C('people'), $daily['people'], ['type' => 'bar', 'color' => 'ink', 'total' => 'max']),
            ]],
        ],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($C('overlap')) ?></h2><small class="muted"><?= e($C('overlap_hint')) ?></small></div>
        <?php if ($overlap === []): ?>
            <p class="empty small"><?= e($C('no_overlap')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach ($overlap as $o): ?>
                    <li><span><a href="<?= e($here(['id' => $o['category_id']])) ?>"><?= e($o['category'] ?: '—') ?></a></span><?= StatsView::bar($o['shared'], $maxO, StatsView::num($o['shared']) . ' · ' . StatsView::num($o['share'], 'pct')) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($C('top_viewers')) ?></h2><a class="small" href="<?= e($admin ? url('/admin/viewers?' . http_build_query(array_filter(['days' => $days, 'cat' => $id, 'channel' => $channel]))) : $links->audience((int) $channel, $days, ['cat' => $id])) ?>"><?= e($C('all_viewers')) ?> →</a></div>
        <?php if ($viewers === []): ?>
            <p class="empty small"><?= e($A('nobody')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach (array_slice($viewers, 0, 15) as $v): ?>
                    <li><span><a href="<?= e($links->viewer($v['id'], $days)) ?>"><?= e($v['name']) ?></a></span><?= StatsView::bar($v['watch_hours'], $maxV, StatsView::num($v['watch_hours'], 'hours') . ' · ' . sprintf(__('ui.channel_stats.lives_count'), StatsView::num($v['lives']))) ?></li>
                <?php endforeach; ?>
            </ul>
            <p class="muted small"><?= e($C('top_viewers_note')) ?></p>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($C('lives')) ?></h2><small class="muted"><?= e(sprintf($L('lives_count'), StatsView::num(count($lives)))) ?></small></div>
    <div class="table-wrap stats-scroll">
        <table class="stats-table" data-sortable data-table="category_lives">
            <thead><tr>
                <th data-col="when"><?= e($L('date')) ?></th>
                <?php if ($admin): ?><th data-col="channel"><?= e($A('channel')) ?></th><?php endif; ?>
                <th data-col="title"><?= e($L('title_col')) ?></th>
                <th data-col="hours" class="num"><?= e($C('hours')) ?></th>
                <th data-col="in_chat" class="num"><?= e($C('in_chat')) ?></th>
                <th data-col="avg" class="num" title="<?= e($C('live_avg_hint')) ?>"><?= e($C('live_avg')) ?></th>
                <th data-col="people" class="num"><?= e($C('people')) ?></th>
                <th data-col="msgs" class="num"><?= e($L('messages')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($lives as $lv): ?>
                <tr>
                    <td data-col="when" class="nowrap" data-sort="<?= e(sort_key($lv['started_at'])) ?>"><?= e(fmt_datetime($lv['started_at'])) ?></td>
                    <?php if ($admin): ?><td data-col="channel"><a href="<?= e($chan($lv['user_id'])) ?>"><?= e($lv['channel']) ?></a></td><?php endif; ?>
                    <td data-col="title" data-card-title><?= e(mb_strimwidth($lv['title'], 0, 70, '…')) ?></td>
                    <td data-col="hours" class="num"><?= e(StatsView::num($lv['hours'], 'hours')) ?></td>
                    <td data-col="in_chat" class="num"><?= e(StatsView::num($lv['in_chat'], 'dec')) ?></td>
                    <td data-col="avg" class="num"><?= e(StatsView::num($lv['live_avg'], 'dec')) ?></td>
                    <td data-col="people" class="num"><?= e(StatsView::num($lv['people'])) ?></td>
                    <td data-col="msgs" class="num cell-last"><?= e(StatsView::num($lv['messages'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
