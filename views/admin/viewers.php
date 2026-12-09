<?php
/**
 * Administration → Viewers: the people in the channels' chats in the
 * period, across every channel, filtered by words, channel and category,
 * in pages; each opens the viewer across the channels.
 *
 * @var int $days @var ?int $channel @var array $list @var list<array> $switcher @var array<string, string> $categories
 * @var string $q @var string $cat @var string $sort @var int $page
 */
$A     = static fn (string $key): string => __('ui.audience.' . $key);
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$state = ['days' => $days, 'q' => $q, 'channel' => $channel, 'cat' => $cat, 'sort' => $sort, 'page' => $page];
$link  = static fn (array $change): string => url('/admin/viewers?' . http_build_query(array_filter(array_merge($state, $change), static fn ($v) => $v !== null && $v !== '' && $v !== 1)));
$th    = static fn (string $key, string $label, string $class = ''): string => View::partial('partials/sort_th', ['key' => $key, 'label' => $label, 'class' => $class, 'sort' => $sort, 'link' => $link]);
$rows  = $list['rows'];
$maxW  = max([1, ...array_column($rows, 'watch_hours')]);
?>
<?= View::partial('partials/stats_nav', ['active' => 'viewers', 'days' => $days]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <h1><?= e($A('viewers_title')) ?></h1>
        <p class="muted small stats-status"><?= e(sprintf($A('viewers_summary'), StatsView::num($list['total']))) ?></p>
    </div>
    <div class="stats-controls">
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $link(['days' => $d, 'page' => null])]) ?>
    </div>
</div>

<form class="card filters" method="get" action="<?= e(url('/admin/viewers')) ?>" data-filters>
    <input type="hidden" name="days" value="<?= (int) $days ?>">
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <?= View::partial('partials/filter_search', ['value' => $q, 'placeholder' => $A('search_hint')]) ?>
    <?= View::partial('partials/filter_select', ['name' => 'channel', 'label' => $A('seen_in_channel'), 'selected' => (string) $channel, 'multiple' => false,
        'options' => array_column(array_map(static fn (array $c): array => ['k' => (string) $c['user_id'], 'v' => $c['name']], $switcher), 'v', 'k')]) ?>
    <?= View::partial('partials/filter_select', ['name' => 'cat', 'label' => $A('category'), 'selected' => $cat, 'options' => $categories, 'multiple' => false]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '/admin/viewers?days=' . $days, 'active' => $q !== '' || $cat !== '' || $channel !== null]) ?>
</form>

<section class="card stats-card">
    <?php if ($rows === []): ?>
        <p class="empty"><?= e($A('nobody')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table">
                <thead><tr>
                    <th class="num">#</th>
                    <?= $th('name', $L('viewer')) ?>
                    <?= $th('channels', $A('channels'), 'num') ?>
                    <?= $th('lives', $L('lives'), 'num') ?>
                    <?= $th('watch', $A('time_in_chat')) ?>
                    <?= $th('messages', $L('messages'), 'num') ?>
                    <th><?= e($A('main_channel')) ?></th>
                    <?= $th('first', $L('first_seen')) ?>
                    <?= $th('last', $A('last_seen')) ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $n => $v): ?>
                    <tr>
                        <td class="num muted"><?= ($page - 1) * AudienceStats::PAGE_SIZE + $n + 1 ?></td>
                        <td data-card-title>
                            <a href="<?= e(url('/admin/viewers/view?id=' . rawurlencode($v['id']) . '&days=' . $days)) ?>"><strong><?= e($v['name']) ?></strong></a>
                            <?php if ($v['is_streamer']): ?><span class="badge info"><?= e($A('streamer')) ?></span><?php endif; ?>
                            <?php if ($v['has_account']): ?><span class="badge ok" title="<?= e($A('has_account_hint')) ?>"><?= e($A('has_account')) ?></span><?php endif; ?>
                            <?php if ($v['login'] !== '' && strcasecmp($v['login'], $v['name']) !== 0): ?><br><small class="muted"><?= e($v['login']) ?></small><?php endif; ?>
                        </td>
                        <td class="num"><?= e(StatsView::num($v['channels'])) ?></td>
                        <td class="num"><?= e(StatsView::num($v['lives'])) ?></td>
                        <td><?= StatsView::bar($v['watch_hours'], $maxW, StatsView::num($v['watch_hours'], 'hours')) ?></td>
                        <td class="num"><?= $v['messages'] > 0 ? e(StatsView::num($v['messages'])) : '<span class="muted">0</span>' ?></td>
                        <td><?php if ($v['main'] !== ''): ?><a href="<?= e(url('/admin/channels/view?id=' . $v['main_id'] . '&days=' . $days)) ?>"><?= e($v['main']) ?></a><?php endif; ?></td>
                        <td class="nowrap"><?= e(fmt_datetime($v['first_seen'], 'd/m/y')) ?></td>
                        <td class="nowrap cell-last"><?= e(fmt_datetime($v['last_seen'], 'd/m/y H:i')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= View::partial('partials/stats_pager', ['page' => $page, 'total' => $list['total'], 'size' => AudienceStats::PAGE_SIZE, 'link' => $link]) ?>
    <?php endif; ?>
</section>
