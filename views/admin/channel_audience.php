<?php
/**
 * A channel's audience: everyone in the channel's chat in the period, by
 * segment (talkers, lurkers, new, returning, regulars, supporters),
 * category and words, in pages, each opening the viewer. In
 * Administration (with the channel switcher and how many channels each
 * viewer visits) or in the channel's own area ($links), where nothing
 * from other channels is shown.
 *
 * @var int $days @var array $channel @var ?list<array> $switcher @var StatsLinks $links @var ?int $modChannel
 * @var string $show @var array $list
 * @var array<string, string> $categories @var string $q @var string $cat @var string $sort @var int $page
 */
$A     = static fn (string $key): string => __('ui.audience.' . $key);
$L     = static fn (string $key): string => __('ui.channel_stats.' . $key);
$state = ['id' => $channel['user_id'], 'days' => $days, 'show' => $show, 'cat' => $cat, 'q' => $q, 'sort' => $sort, 'page' => $page];
$admin = $links->isAdmin();
$link  = static function (array $change) use ($state, $links): string {
    $q = array_merge($state, $change);
    $d = (int) $q['days'];
    unset($q['id'], $q['days']);

    return $links->audience((int) $state['id'], $d, $q);
};
$th    = static fn (string $key, string $label, string $class = ''): string => View::partial('partials/sort_th', ['key' => $key, 'label' => $label, 'class' => $class, 'sort' => $sort, 'link' => $link]);
$rows  = $list['rows'];
$maxW  = max([1, ...array_column($rows, 'watch_hours')]);
$viewer = static fn (array $v): string => $links->viewer($v['id'], $days);
?>
<?= $admin ? View::partial('partials/stats_nav', ['active' => 'channels', 'days' => $days]) : View::partial('stats/_nav', ['active' => 'audience', 'days' => $days, 'links' => $links, 'channels' => $channels ?? [], 'current' => (int) $channel['user_id']]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e($links->overview($channel['user_id'], $days)) ?>">← <?= e($channel['name']) ?></a>
        <h1><?= e(sprintf($A('channel_title'), $channel['name'])) ?></h1>
        <p class="muted small stats-status"><?= e(sprintf($A('channel_summary'), StatsView::num($list['total']), StatsView::num($list['lives']))) ?></p>
    </div>
    <div class="stats-controls">
        <?php if ($admin): ?>
        <label class="visually-hidden" for="channel-switch"><?= e($L('switch_channel')) ?></label>
        <select id="channel-switch" data-channel-switch>
            <?php foreach ($switcher as $sw): ?>
                <option value="<?= e($links->audience($sw['user_id'], $days)) ?>" <?= $sw['user_id'] === $channel['user_id'] ? 'selected' : '' ?>>
                    <?= e(($sw['is_live'] ? '● ' : '') . $sw['name'] . ' (' . $sw['twitch_login'] . ')') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <?= View::partial('partials/stats_periods', ['days' => $days, 'link' => static fn (int $d): string => $link(['days' => $d, 'page' => null])]) ?>
    </div>
</div>

<nav class="segmented stats-segments" aria-label="<?= e($A('segment')) ?>">
    <?php foreach (AudienceStats::SEGMENTS as $seg): ?>
        <a href="<?= e($link(['show' => $seg, 'page' => null])) ?>" title="<?= e($A('seg_' . $seg . '_hint')) ?>"
           class="<?= $show === $seg ? 'active' : '' ?>"<?= $show === $seg ? ' aria-current="true"' : '' ?>><?= e($A('seg_' . $seg)) ?></a>
    <?php endforeach; ?>
</nav>

<form class="card filters" method="get" action="<?= e(strtok($links->audience($channel['user_id'], $days), '?')) ?>" data-filters>
    <?php if ($admin): ?><input type="hidden" name="id" value="<?= (int) $channel['user_id'] ?>"><?php endif; ?>
    <?php if (($modChannel ?? null) !== null): ?><input type="hidden" name="channel" value="<?= (int) $modChannel ?>"><?php endif; ?>
    <input type="hidden" name="days" value="<?= (int) $days ?>">
    <input type="hidden" name="show" value="<?= e($show) ?>">
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <?= View::partial('partials/filter_search', ['value' => $q, 'placeholder' => $A('search_hint')]) ?>
    <?= View::partial('partials/filter_select', ['name' => 'cat', 'label' => $A('category'), 'selected' => $cat, 'options' => $categories, 'multiple' => false]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '', 'clearUrl' => $links->audience($channel['user_id'], $days), 'active' => $q !== '' || $cat !== '' || $show !== 'all']) ?>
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
                    <?= $th('lives', $A('lives_in'), 'num') ?>
                    <?= $th('watch', $A('time_in_chat')) ?>
                    <?= $th('messages', $L('messages'), 'num') ?>
                    <?= $th('support', $L('support')) ?>
                    <th class="num"><?= e($A('giveaways')) ?></th>
                    <?php if ($admin): ?><?= $th('channels', $A('channels'), 'num') ?><?php endif; ?>
                    <?= $th('first', $L('first_seen')) ?>
                    <?= $th('last', $A('last_seen')) ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $n => $v): ?>
                    <tr>
                        <td class="num muted"><?= ($page - 1) * AudienceStats::PAGE_SIZE + $n + 1 ?></td>
                        <td data-card-title>
                            <a href="<?= e($viewer($v)) ?>"><strong><?= e($v['name']) ?></strong></a>
                            <?php if ($v['is_new']): ?><span class="badge info"><?= e($A('new')) ?></span><?php endif; ?>
                            <?php if ($v['followed']): ?><span class="badge ok" title="<?= e($A('followed_hint')) ?>"><?= e($A('followed')) ?></span><?php endif; ?>
                            <?php if ($v['login'] !== '' && strcasecmp($v['login'], $v['name']) !== 0): ?><br><small class="muted"><?= e($v['login']) ?></small><?php endif; ?>
                        </td>
                        <td class="num" data-sort="<?= $v['lives'] ?>"><?= e(StatsView::num($v['lives'])) ?> <small class="muted">/ <?= e(StatsView::num($list['lives'])) ?></small></td>
                        <td><?= StatsView::bar($v['watch_hours'], $maxW, StatsView::num($v['watch_hours'], 'hours')) ?></td>
                        <td class="num"><?= $v['messages'] > 0 ? e(StatsView::num($v['messages'])) : '<span class="muted">0</span>' ?></td>
                        <td class="nowrap small"><?= e(StatsView::support($v)) ?></td>
                        <td class="num"><?= $v['entered'] > 0 ? e(StatsView::num($v['entered'])) . ($v['won'] > 0 ? ' <span class="badge ok">' . e(sprintf($A('won_n'), $v['won'])) . '</span>' : '') : '—' ?></td>
                        <?php if ($admin): ?><td class="num"><?= $v['channels'] > 1 ? e(StatsView::num($v['channels'])) : '<span class="muted">1</span>' ?></td><?php endif; ?>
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
