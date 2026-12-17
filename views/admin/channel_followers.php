<?php
/**
 * Administration → Channels → one channel → Followers and viewers: the
 * follower lists to load (the channel's and its raiders' of the last
 * StatsFollowers::PERIOD_DAYS) with a progress bar, then the channel's
 * viewers of that time crossed with its followers: who follows, who does
 * not, whether they chatted or only watched, for how long, and the raids
 * they came with.
 *
 * @var array $channel @var list<array> $switcher @var list<array> $lists @var array $report @var string $show @var string $timezone
 */
$F       = static fn (string $key): string => __('ui.followers.' . $key);
$L       = static fn (string $key): string => __('ui.channel_stats.' . $key);
$days    = StatsFollowers::PERIOD_DAYS;
$id      = (int) $channel['user_id'];
$here    = static fn (array $q = []): string => url('/admin/channels/followers?' . http_build_query(['id' => $id] + $q));
$links   = StatsLinks::admin();
$t       = $report['totals'];
$own     = $lists[0] ?? null;
$ready   = $own !== null && ($own['list']['ready_at'] ?? null) !== null;
$load    = array_values(array_filter($lists, static fn (array $c): bool => $c['readable']));
$today   = static function (?array $list) use ($timezone): bool {
    if (($list['ready_at'] ?? null) === null) {
        return false;
    }

    $zone = new DateTimeZone($timezone);

    return (new DateTimeImmutable((string) $list['ready_at']))->setTimezone($zone)->format('Y-m-d') === (new DateTimeImmutable('now', $zone))->format('Y-m-d');
};
$stale   = array_values(array_filter($load, static fn (array $c): bool => !$c['own'] && !$today($c['list'])));
$asJson  = static fn (array $channels): string => (string) json_encode(array_map(static fn (array $c): array => ['id' => $c['user_id'], 'name' => $c['name']], $channels));
$raidBy  = array_column(array_filter($lists, static fn (array $c): bool => !$c['own']), null, 'twitch_id');
$rows    = FollowersReport::only($report['viewers'], $show);
$maxH    = max([1, ...array_column($rows, 'hours')]);
$counts  = ['not' => $t['not'], 'following' => $t['following'], 'all' => $t['viewers']];
$listState = static function (array $c) use ($F, $today): string {
    if ($c['user_id'] === null) {
        return '<span class="muted">' . e($F('not_on_streamorg')) . '</span>';
    }

    if (!$c['readable']) {
        return '<span class="muted">' . e($F('no_permission')) . '</span>';
    }

    $s = $c['list'];

    if ($s === null) {
        return '<span class="muted">' . e($F('not_loaded')) . '</span>';
    }

    $kept = $s['ready_at'] === null ? ''
        : '<span class="badge ok">' . e(sprintf($F('followers_n'), StatsView::num($s['ready_count']))) . '</span>'
          . ($today($s) ? ' <span class="badge info" title="' . e($F('today_hint')) . '">' . e($F('today')) . '</span>' : '')
          . ' <small class="muted">' . e(sprintf($F('loaded_at'), fmt_datetime($s['ready_at']))) . '</small>';

    if ($s['error'] !== null) {
        return ($kept !== '' ? $kept . '<br>' : '') . '<span class="badge danger">' . e($F($kept !== '' ? 'failed_kept' : 'failed')) . '</span> <small class="muted">' . e(mb_strimwidth($s['error'], 0, 120, '…')) . '</small>';
    }

    if (!$s['done']) {
        return ($kept !== '' ? $kept . '<br>' : '') . '<span class="badge warn">' . e($F('incomplete')) . '</span> <small class="muted">' . e(sprintf($F('read_of'), StatsView::num($s['loaded']), StatsView::num((int) $s['total']))) . '</small>';
    }

    return $kept;
};
?>
<?= View::partial('partials/stats_nav', ['active' => 'channels', 'days' => $days]) ?>

<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e($links->overview($id, $days)) ?>">← <?= e($channel['name']) ?></a>
        <h1><?= e(sprintf($F('title'), $channel['name'])) ?></h1>
        <p class="muted small stats-status"><?= e(sprintf($F('period'), $days)) ?></p>
    </div>
    <div class="stats-controls">
        <label class="visually-hidden" for="channel-switch"><?= e($L('switch_channel')) ?></label>
        <select id="channel-switch" data-channel-switch>
            <?php foreach ($switcher as $sw): ?>
                <option value="<?= e(url('/admin/channels/followers?id=' . $sw['user_id'])) ?>" <?= $sw['user_id'] === $id ? 'selected' : '' ?>>
                    <?= e(($sw['is_live'] ? '● ' : '') . $sw['name'] . ' (' . $sw['twitch_login'] . ')') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<section class="card stats-card">
    <div class="card-head">
        <h2><?= e($F('lists')) ?></h2>
        <?php if ($load !== []): ?>
            <div class="card-actions">
                <?php if ($stale !== []): ?>
                    <button type="button" class="btn" data-followers-load="<?= e($asJson($stale)) ?>" title="<?= e($F('load_raiders_hint')) ?>">
                        <?= e(sprintf($F('load_raiders'), count($stale))) ?>
                    </button>
                <?php endif; ?>
                <button type="button" class="btn primary" data-followers-load="<?= e($asJson($load)) ?>">
                    <?= e($ready ? $F('reload') : $F('load')) ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
    <p class="muted small"><?= e(sprintf($F('lists_hint'), $days)) ?></p>
    <div class="followers-progress" data-followers-progress hidden>
        <div class="followers-progress-track"><div class="followers-progress-fill" data-followers-fill></div></div>
        <p class="small" data-followers-text aria-live="polite"></p>
    </div>
    <div class="table-wrap">
        <table class="stats-table">
            <thead><tr>
                <th><?= e($F('channel')) ?></th>
                <th class="num"><?= e($F('raids_in')) ?></th>
                <th><?= e($F('list')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($lists as $c): ?>
                <tr>
                    <td data-card-title>
                        <strong><?= e($c['name']) ?></strong>
                        <?php if ($c['own']): ?><span class="badge info"><?= e($F('this_channel')) ?></span><?php endif; ?>
                        <?php if ($c['login'] !== '' && strcasecmp($c['login'], $c['name']) !== 0): ?><br><small class="muted"><?= e($c['login']) ?></small><?php endif; ?>
                    </td>
                    <td class="num"><?= $c['own'] ? '—' : e(StatsView::num($c['raids'])) . ' <small class="muted block">' . e(fmt_datetime((string) $c['last_raid'], 'd/m/y')) . '</small>' ?></td>
                    <td><?= $listState($c) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if (!$ready): ?>
    <section class="card"><p class="empty"><?= e($own !== null && $own['readable'] ? $F('load_first') : $F('cannot_read')) ?></p></section>
<?php else: ?>

<section class="kpis">
    <?= StatsView::kpi($F('viewers'), $t['viewers'], null, 'int', [], $F('viewers_hint'), sprintf($F('from_raids'), StatsView::num($t['from_raids']))) ?>
    <?= StatsView::kpi($F('following'), StatsView::share($t['following'], $t['viewers']), null, 'pct', [], $F('following_hint'),
        sprintf($F('people_split'), StatsView::num($t['following']), StatsView::num($t['following_chatted']), StatsView::num($t['following_lurked']))) ?>
    <?= StatsView::kpi($F('not_following'), StatsView::share($t['not'], $t['viewers']), null, 'pct', [], $F('not_following_hint'),
        sprintf($F('people_split'), StatsView::num($t['not']), StatsView::num($t['not_chatted']), StatsView::num($t['not_lurked']))) ?>
    <?= StatsView::kpi($F('hours_not'), $t['hours_not'], null, 'hours', [], $F('hours_not_hint'), sprintf($F('hours_following'), StatsView::num($t['hours_following'], 'hours'))) ?>
    <?= StatsView::kpi($F('new_follows'), $t['new_follows'], null, 'int', [], $F('new_follows_hint')) ?>
    <?= StatsView::kpi($F('followers_seen'), StatsView::share($t['followers_seen'], $t['followers']), null, 'pct', [], $F('followers_seen_hint'),
        sprintf($F('of_followers'), StatsView::num($t['followers_seen']), StatsView::num($t['followers']))) ?>
</section>

<?php if ($report['raiders'] !== []): ?>
<section class="card stats-card">
    <div class="card-head"><h2><?= e($F('raiders')) ?></h2></div>
    <p class="muted small"><?= e(sprintf($F('raiders_hint'), FollowersReport::RAID_MINUTES)) ?></p>
    <div class="table-wrap">
        <table class="stats-table" data-sortable>
            <thead><tr>
                <th><?= e($F('raider')) ?></th>
                <th class="num"><?= e($F('raids_in')) ?></th>
                <th class="num"><?= e($F('came')) ?></th>
                <th class="num"><?= e($F('follow_channel')) ?></th>
                <th class="num"><?= e($F('followed_after')) ?></th>
                <th class="num"><?= e($F('chatted')) ?></th>
                <th class="num"><?= e($F('follow_raider')) ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($report['raiders'] as $raiderId => $r): $info = $raidBy[$raiderId] ?? null; ?>
                <tr>
                    <td data-card-title><strong><?= e($info['name'] ?? (string) $raiderId) ?></strong></td>
                    <td class="num"><?= e(StatsView::num((int) ($info['raids'] ?? 0))) ?></td>
                    <td class="num"><?= e(StatsView::num($r['came'])) ?></td>
                    <td class="num"><?= e(StatsView::num($r['following'])) ?> <small class="muted">(<?= e(StatsView::num(StatsView::share($r['following'], $r['came']), 'pct')) ?>)</small></td>
                    <td class="num"><?= e(StatsView::num($r['followed_here'])) ?></td>
                    <td class="num"><?= e(StatsView::num($r['chatted'])) ?></td>
                    <td class="num" title="<?= e($r['follows_raider'] === null ? $F('raider_list_missing') : '') ?>"><?= $r['follows_raider'] === null ? '—' : e(StatsView::num($r['follows_raider'])) . ' <small class="muted">(' . e(StatsView::num(StatsView::share($r['follows_raider'], $r['came']), 'pct')) . ')</small>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<nav class="segmented stats-segments" aria-label="<?= e($F('show')) ?>">
    <?php foreach (FollowersReport::SHOWS as $s): ?>
        <a href="<?= e($here(['show' => $s])) ?>" class="<?= $show === $s ? 'active' : '' ?>"<?= $show === $s ? ' aria-current="true"' : '' ?>><?= e($F('show_' . $s)) ?> <small class="muted"><?= e(StatsView::num($counts[$s])) ?></small></a>
    <?php endforeach; ?>
</nav>

<section class="card stats-card">
    <?php if ($rows === []): ?>
        <p class="empty"><?= e($F('nobody')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable>
                <thead><tr>
                    <th><?= e($L('viewer')) ?></th>
                    <th><?= e($F('follows')) ?></th>
                    <th><?= e($F('activity')) ?></th>
                    <th><?= e($F('watch_time')) ?></th>
                    <th class="num"><?= e($L('messages')) ?></th>
                    <th class="num"><?= e($F('days')) ?></th>
                    <th class="num"><?= e($F('streams')) ?></th>
                    <th><?= e($F('raid')) ?></th>
                    <th><?= e(__('ui.audience.last_seen')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $v): $raid = $v['raid']; ?>
                    <tr>
                        <td data-card-title>
                            <a href="<?= e($links->viewer($v['id'], $days)) ?>"><strong><?= e($v['name']) ?></strong></a>
                            <?php if ($v['login'] !== '' && strcasecmp($v['login'], $v['name']) !== 0): ?><br><small class="muted"><?= e($v['login']) ?></small><?php endif; ?>
                        </td>
                        <td class="nowrap" data-sort="<?= $v['follows'] ? (int) strtotime((string) $v['followed_at']) : '' ?>">
                            <?php if ($v['follows']): ?>
                                <span class="badge <?= $v['followed_here'] ? 'info' : 'ok' ?>" title="<?= e($v['followed_here'] ? $F('followed_here_hint') : '') ?>"><?= e($v['followed_here'] ? $F('followed_here') : $F('yes')) ?></span>
                                <?php if ($v['followed_at'] !== null): ?><small class="muted block"><?= e(fmt_datetime($v['followed_at'], 'd/m/y')) ?></small><?php endif; ?>
                            <?php else: ?>
                                <span class="badge off"><?= e($F('no')) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $v['messages'] > 0 ? '<span class="badge ok">' . e($F('chatter')) . '</span>' : '<span class="badge off">' . e($F('lurker')) . '</span>' ?></td>
                        <td data-sort="<?= e((string) $v['hours']) ?>"><?= StatsView::bar($v['hours'], $maxH, StatsView::num($v['hours'], 'hours')) ?></td>
                        <td class="num"><?= $v['messages'] > 0 ? e(StatsView::num($v['messages'])) : '<span class="muted">0</span>' ?></td>
                        <td class="num"><?= e(StatsView::num($v['days'])) ?></td>
                        <td class="num"><?= e(StatsView::num($v['streams'])) ?></td>
                        <td class="small followers-raid">
                            <?php if ($raid === null): ?>—<?php else: ?>
                                <strong><?= e($raid['raider_name'] !== '' ? $raid['raider_name'] : $raid['raider_login']) ?></strong>
                                <?php if ($raid['raids'] > 1): ?><span class="muted"><?= e(sprintf($F('raids_n'), $raid['raids'])) ?></span><?php endif; ?>
                                <?php if ($raid['confirmed'] === true): ?><span class="block"><span class="badge ok" title="<?= e($F('confirmed_hint')) ?>"><?= e($F('confirmed')) ?></span></span><?php endif; ?>
                                <?php if ($raid['follows_raider'] === true): ?><span class="block"><span class="badge ok"><?= e($F('follows_raider')) ?></span></span>
                                <?php elseif ($raid['follows_raider'] === false): ?><span class="block"><span class="badge off"><?= e($F('not_follows_raider')) ?></span></span><?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap cell-last" data-sort="<?= (int) strtotime($v['last']) ?>">
                            <?= e(fmt_datetime($v['last'], 'd/m/y H:i')) ?>
                            <small class="muted block"><?= e(sprintf($F('since'), fmt_datetime($v['first'], 'd/m/y'))) ?></small>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
