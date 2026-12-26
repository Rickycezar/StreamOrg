<?php
/**
 * Administration → Categories: the Twitch categories played in the period
 * on every channel or one. What grew: each category's audience, discovery
 * and follows per hour against each channel's own level, the growth map
 * (category × channel), and the table of categories; a category opens its
 * detail.
 *
 * In the channel's own area ($links) only that channel's categories
 * against its own level: no growth map, channel choice or counts of
 * channels.
 *
 * @var int $days @var ?int $channel @var string $q @var list<array> $pairs @var list<array> $summary @var ?list<array> $switcher
 * @var StatsLinks $links @var ?int $modChannel @var array $twitch each category's TwitchLevel::period(), and whether to show Portuguese
 */
$C     = static fn (string $key): string => __('ui.categories.' . $key);
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$admin = $links->isAdmin();
$here  = static function (array $change) use ($days, $channel, $q, $links): string {
    $all = array_merge(['days' => $days, 'channel' => $channel, 'q' => $q], $change);
    $d   = (int) $all['days'];
    unset($all['days']);

    return $links->categories($d, $all);
};
$open  = static fn (string $id): string => $links->category($id, $days, ['channel' => $channel]);
$lift  = static fn (?float $v): string => $v === null ? '<span class="muted" title="' . e(__('ui.categories.no_lift_hint')) . '">—</span>'
    : '<span class="delta ' . ($v > CategoryStats::GROWTH ? 'up' : ($v < -CategoryStats::GROWTH ? 'down' : 'flat')) . '">' . ($v > 0 ? '+' : '') . e(StatsView::num($v, 'dec')) . '%</span>';
$top   = array_slice($summary, 0, 14);
$grew  = array_values(array_filter($summary, static fn (array $c): bool => $c['rated'] >= 1 && $c['lift'] !== null && $c['lift'] > CategoryStats::GROWTH));
usort($grew, static fn (array $a, array $b): int => [$b['grew'], $b['lift']] <=> [$a['grew'], $a['lift']]);
$fell  = array_values(array_filter($summary, static fn (array $c): bool => $c['lift'] !== null && $c['lift'] < -CategoryStats::GROWTH));
usort($fell, static fn (array $a, array $b): int => $a['lift'] <=> $b['lift']);
$disc  = array_values(array_filter($summary, static fn (array $c): bool => $c['hours'] >= 2));
usort($disc, static fn (array $a, array $b): int => $b['new_per_h'] <=> $a['new_per_h']);
$chans = [];
$cell  = [];

foreach ($pairs as $p) {
    $chans[$p['user_id']] ??= ['name' => $p['channel'], 'hours' => 0.0];
    $chans[$p['user_id']]['hours'] += $p['hours'];
    $cell[$p['category_id']][$p['user_id']] = $p;
}

uasort($chans, static fn (array $a, array $b): int => $b['hours'] <=> $a['hours']);
$maxH = max([1, ...array_column($summary, 'hours')]);
?>
<?= $admin ? View::partial('partials/stats_nav', ['active' => 'categories', 'days' => $days]) : View::partial('stats/_nav', ['active' => 'categories', 'days' => $days, 'links' => $links, 'channels' => $channels ?? [], 'current' => (int) $channel]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1><?= e($C('title')) ?></h1>
        <p class="muted small stats-status"><?= e($admin ? sprintf($C('summary'), StatsView::num(count($summary)), StatsView::num(count($chans))) : sprintf($C('summary_own'), StatsView::num(count($summary)))) ?></p>
    </div>
    <div class="stats-controls">
        <?php if ($admin): ?><?= View::partial('partials/category_channel_select', ['switcher' => $switcher, 'channel' => $channel, 'link' => static fn (?int $c): string => $here(['channel' => $c])]) ?><?php endif; ?>
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $here(['days' => $d])]) ?>
    </div>
</div>

<p class="muted small stats-note"><?= e($C($admin ? 'method' : 'method_own')) ?></p>

<?php if ($summary !== []): ?>
<section class="insights">
    <?php foreach (array_slice($grew, 0, 3) as $g): ?>
        <p class="insight tone-ok"><?= e($channel === null && $g['rated'] > 1
            ? sprintf($C('insight_grew_many'), $g['category'], $g['grew'], $g['rated'], ($g['lift'] > 0 ? '+' : '') . StatsView::num($g['lift'], 'dec'))
            : sprintf($C('insight_grew'), $g['category'], ($g['lift'] > 0 ? '+' : '') . StatsView::num($g['lift'], 'dec'))) ?></p>
    <?php endforeach; ?>
    <?php if ($disc !== []): ?>
        <p class="insight tone-accent"><?= e(sprintf($C('insight_discovery'), $disc[0]['category'], StatsView::num($disc[0]['new_per_h'], 'dec'), $disc[0]['came_back'] === null ? '—' : StatsView::num($disc[0]['came_back'], 'pct'))) ?></p>
    <?php endif; ?>
    <?php foreach (array_slice($fell, 0, 2) as $f): ?>
        <p class="insight tone-warn"><?= e(sprintf($C('insight_fell'), $f['category'], StatsView::num($f['lift'], 'dec'))) ?></p>
    <?php endforeach; ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($C('compare')) ?></h2><small class="muted"><?= e($C('compare_hint')) ?></small></div>
    <?= StatsView::chart([
        'kind' => 'category', 'height' => 260,
        'labels' => array_map(static fn (array $c): string => mb_strimwidth($c['category'] ?: '—', 0, 22, '…'), $top),
        'tips' => array_map(static fn (array $c): string => $c['category'] . ' · ' . sprintf(__('ui.categories.tip'), StatsView::num($c['channels']), StatsView::num($c['lives'])), $top),
        'views' => [
            ['name' => $C('view_audience'), 'series' => [
                StatsView::series($C('in_chat'), array_column($top, 'in_chat'), ['type' => 'bar', 'color' => 'ink', 'format' => 'dec', 'total' => 'avg']),
                StatsView::series($C('hours'), array_column($top, 'hours'), ['axis' => 'right', 'color' => 'soft', 'format' => 'hours']),
            ]],
            ['name' => $C('view_discovery'), 'series' => [
                StatsView::series($C('new_per_h'), array_column($top, 'new_per_h'), ['type' => 'bar', 'color' => 'ok', 'format' => 'dec', 'total' => 'avg']),
                StatsView::series($C('came_back'), array_map(static fn (array $c): float => (float) ($c['came_back'] ?? 0), $top), ['axis' => 'right', 'color' => 'purple', 'format' => 'dec', 'total' => 'avg']),
            ]],
            ['name' => $C('view_follows'), 'series' => [
                StatsView::series($C('follows_h'), array_column($top, 'follows_h'), ['type' => 'bar', 'color' => 'warn', 'format' => 'dec', 'total' => 'avg']),
            ]],
        ],
    ]) ?>
</section>

<?php if ($admin && $channel === null && count($chans) > 1): ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($C('growth_map')) ?></h2><small class="muted"><?= e($C('growth_map_hint')) ?></small></div>
    <div class="table-wrap">
        <table class="stats-table growth-map">
            <thead><tr>
                <th><?= e($C('category')) ?></th>
                <?php foreach ($chans as $uid => $ch): ?>
                    <th class="num"><a href="<?= e($here(['channel' => $uid])) ?>"><?= e(mb_strimwidth($ch['name'], 0, 16, '…')) ?></a></th>
                <?php endforeach; ?>
                <th class="num"><?= e($C('median')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($top as $c): ?>
                <tr>
                    <td data-card-title><a href="<?= e($open($c['category_id'])) ?>"><?= e($c['category'] ?: '—') ?></a></td>
                    <?php foreach ($chans as $uid => $ch): $p = $cell[$c['category_id']][$uid] ?? null; ?>
                        <?php if ($p === null): ?>
                            <td class="num growth-cell"></td>
                        <?php else:
                            $v = $p['lift'];
                            $tone = $v === null ? 0 : max(-1, min(1, $v / 60));
                            $title = $p['channel'] . ' · ' . $c['category'] . ': ' . sprintf(__('ui.categories.cell_tip'), StatsView::num($p['hours'], 'hours'), StatsView::num($p['in_chat'], 'dec'), StatsView::num($p['base_in_chat'], 'dec'), StatsView::num($p['new_per_h'], 'dec'), StatsView::num($p['base_new_h'], 'dec')); ?>
                            <td class="num growth-cell<?= $v === null ? ' unrated' : ($tone >= 0 ? ' pos' : ' neg') ?>" style="--g:<?= round(abs($tone), 2) ?>" title="<?= e($title) ?>">
                                <?= $v === null ? '<small>' . e(StatsView::num($p['hours'], 'hours')) . '</small>' : e(($v > 0 ? '+' : '') . StatsView::num($v, 'int') . '%') ?>
                            </td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <td class="num cell-last"><?= $lift($c['lift']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
<?php endif; ?>

<form class="card filters" method="get" action="<?= e(strtok($links->categories($days), '?')) ?>" data-filters>
    <input type="hidden" name="days" value="<?= (int) $days ?>">
    <?php if ($admin ? $channel !== null : ($modChannel ?? null) !== null): ?><input type="hidden" name="channel" value="<?= (int) ($admin ? $channel : $modChannel) ?>"><?php endif; ?>
    <?= View::partial('partials/filter_search', ['value' => $q, 'placeholder' => $C('search_hint')]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '', 'clearUrl' => $here(['q' => null]), 'active' => $q !== '']) ?>
</form>

<section class="card stats-card">
    <?php if ($summary === []): ?>
        <p class="empty"><?= e($C('none')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="categories">
                <thead><tr>
                    <th data-col="category"><?= e($C('category')) ?></th>
                    <?php if ($admin && $channel === null): ?><th data-col="channels" class="num"><?= e($C('channels')) ?></th><?php endif; ?>
                    <th data-col="lives" class="num"><?= e($L('lives')) ?></th>
                    <th data-col="hours"><?= e($C('hours')) ?></th>
                    <th data-col="people" class="num"><?= e($C('people')) ?></th>
                    <th data-col="in_chat" class="num" title="<?= e($C('in_chat_hint')) ?>"><?= e($C('in_chat')) ?></th>
                    <th data-col="new" class="num" title="<?= e($C('new_per_h_hint')) ?>"><?= e($C('new_per_h')) ?></th>
                    <th data-col="back" class="num" title="<?= e($C('came_back_hint')) ?>"><?= e($C('came_back')) ?></th>
                    <th data-col="follows" class="num"><?= e($C('follows_h')) ?></th>
                    <th data-col="lift" class="num" title="<?= e($C('lift_hint')) ?>"><?= e($C('lift')) ?></th>
                    <?php if ($admin && $channel === null): ?><th data-col="grew" class="num" title="<?= e($C('grew_hint')) ?>"><?= e($C('grew')) ?></th><?php endif; ?>
                    <?php if ($twitch['collected'] !== null): ?>
                        <th data-col="twitch" class="num"><?= e(__('ui.twitch_level.all')) ?></th>
                        <?php if ($twitch['portuguese']): ?><th data-col="twitch_pt" class="num"><?= e(__('ui.twitch_level.pt')) ?></th><?php endif; ?>
                    <?php endif; ?>
                    <th data-col="last"><?= e($C('last_played')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($summary as $c): ?>
                    <tr>
                        <td data-col="category" data-card-title><a href="<?= e($open($c['category_id'])) ?>"><strong><?= e($c['category'] ?: '—') ?></strong></a></td>
                        <?php if ($admin && $channel === null): ?><td data-col="channels" class="num"><?= e(StatsView::num($c['channels'])) ?></td><?php endif; ?>
                        <td data-col="lives" class="num"><?= e(StatsView::num($c['lives'])) ?></td>
                        <td data-col="hours" data-sort="<?= e((string) $c['hours']) ?>"><?= StatsView::bar($c['hours'], $maxH, StatsView::num($c['hours'], 'hours')) ?></td>
                        <td data-col="people" class="num"><?= e(StatsView::num($c['people'])) ?></td>
                        <td data-col="in_chat" class="num"><?= e(StatsView::num($c['in_chat'], 'dec')) ?></td>
                        <td data-col="new" class="num"><?= e(StatsView::num($c['new_per_h'], 'dec')) ?></td>
                        <td data-col="back" class="num" data-sort="<?= e((string) ($c['came_back'] ?? -1)) ?>"><?= $c['came_back'] === null ? '—' : e(StatsView::num($c['came_back'], 'pct')) ?></td>
                        <td data-col="follows" class="num"><?= e(StatsView::num($c['follows_h'], 'dec')) ?></td>
                        <td data-col="lift" class="num" data-sort="<?= e((string) ($c['lift'] ?? -9999)) ?>"><?= $lift($c['lift']) ?></td>
                        <?php if ($admin && $channel === null): ?><td data-col="grew" class="num" data-sort="<?= $c['grew'] ?>"><?= $c['rated'] > 0 ? e(sprintf($C('grew_of'), $c['grew'], $c['rated'])) : '—' ?></td><?php endif; ?>
                        <?php if ($twitch['collected'] !== null): $level = $twitch['levels'][$c['category_id']] ?? ['all' => null, 'pt' => null]; ?>
                            <td data-col="twitch" class="num" data-sort="<?= e((string) ($level['all']['average'] ?? -1)) ?>"><?= StatsView::twitch($level['all']) ?></td>
                            <?php if ($twitch['portuguese']): ?><td data-col="twitch_pt" class="num" data-sort="<?= e((string) ($level['pt']['average'] ?? -1)) ?>"><?= StatsView::twitch($level['pt']) ?></td><?php endif; ?>
                        <?php endif; ?>
                        <td data-col="last" class="nowrap cell-last" data-sort="<?= e(sort_key($c['last_at'])) ?>"><?= e(fmt_datetime($c['last_at'], 'd/m/y')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($twitch['collected'] !== null): ?><p class="muted small stats-note-inline"><?= e(StatsView::twitchNote($twitch['collected'])) ?></p><?php endif; ?>
    <?php endif; ?>
</section>
