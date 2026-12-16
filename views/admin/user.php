<?php
/**
 * Administration → Users → one account: totals at the top, then each area
 * summed up with its detail folded underneath. Sign-ins and networks (the
 * other accounts and viewer profiles seen on the same networks), the chat
 * bot (setup, what it answered in the last two weeks, its log), content,
 * the vault and giveaways, and chat (their own channel, and the channels
 * whose chats they took part in).
 *
 * @var array $user @var array $access @var array $bot @var array $content @var array $vault @var array $chat
 */
$I       = static fn (string $key): string => __('ui.user_insights.' . $key);
$id      = (int) $user['id'];
$open    = static fn (int $userId): string => url('/admin/users/view?id=' . $userId);
$lastAll = array_filter([...array_column($access['sessions'], 'last_seen_at'), ...array_column($access['sessions'], 'created_at')]);
$lastAt  = $lastAll === [] ? null : max($lastAll);
$answers = array_sum($bot['answers']);
$maxAns  = max([1, ...array_values($bot['answers'])]);
$maxMon  = max([1, ...array_values($content['by_month'])]);
$maxHrs  = max([1.0, ...array_map('floatval', array_column($chat['elsewhere'], 'hours'))]);
$table   = static function (array $counts, string $group) use ($I): string {
    if ($counts === []) {
        return '<p class="empty">' . e($I('nothing')) . '</p>';
    }

    $max  = max($counts);
    $html = '<table class="stats-table compact"><tbody>';

    foreach ($counts as $code => $n) {
        $html .= '<tr><td>' . e(code_label($group, (string) $code)) . '</td><td class="cell-bar">' . StatsView::bar((float) $n, (float) $max, StatsView::num((int) $n)) . '</td></tr>';
    }

    return $html . '</tbody></table>';
};
?>
<div class="stats-head">
    <div class="stats-title-block">
        <a class="muted small" href="<?= e(url('/admin/users')) ?>">← <?= e(__('ui.nav.users')) ?></a>
        <h1>
            <?= e((string) $user['username']) ?>
            <span class="badge <?= $user['role'] === 'admin' ? 'early' : 'off' ?>"><?= e(code_label('user_role', (string) $user['role'])) ?></span>
            <?php if (!$user['is_active']): ?><span class="badge warn"><?= e(__('ui.label.inactive')) ?></span><?php endif; ?>
            <?php if ($user['vault_mode'] === 'private'): ?><span class="badge" title="<?= e(__('ui.label.vault_private')) ?>">🔒</span><?php endif; ?>
            <?php if ($access['near'] !== []): ?><a class="badge warn" href="#networks"><?= e(sprintf($I('near_n'), count($access['near']))) ?></a><?php endif; ?>
        </h1>
        <p class="muted small stats-status">
            <?= e(implode(' · ', array_filter([
                $user['display_name'] && $user['display_name'] !== $user['username'] ? (string) $user['display_name'] : null,
                (string) $user['email'] . ($user['email_verified_at'] ? ' ✓' : ''),
                sprintf($I('since'), fmt_date((string) $user['created_at'])),
                $lastAt ? sprintf($I('last_seen'), fmt_datetime((string) $lastAt)) : __('ui.label.never'),
                (string) $user['locale'] . ' · ' . (string) $user['timezone'],
            ]))) ?>
        </p>
        <p class="small">
            <?php if ($user['twitch_login']): ?>
                <a href="https://www.twitch.tv/<?= e(rawurlencode((string) $user['twitch_login'])) ?>" target="_blank" rel="noopener noreferrer">twitch.tv/<?= e((string) $user['twitch_login']) ?></a>
                · <a href="<?= e(url('/admin/channels/view?id=' . $id)) ?>"><?= e($I('channel_stats')) ?></a>
                · <a href="<?= e(url('/admin/viewers/view?id=' . rawurlencode((string) $user['twitch_user_id']))) ?>"><?= e($I('as_viewer')) ?></a>
            <?php else: ?>
                <span class="muted"><?= e($I('no_twitch')) ?></span>
            <?php endif; ?>
        </p>
    </div>
</div>

<section class="kpis">
    <?= StatsView::kpi($I('content'), (int) $content['total'], null, 'int', [], '', $content['last'] ? sprintf($I('last_on'), fmt_date((string) $content['last'])) : '') ?>
    <?= StatsView::kpi($I('keys'), (int) $vault['totals']['keys'], null, 'int', [], '', sprintf($I('games_n'), (int) $vault['totals']['games'])) ?>
    <?= StatsView::kpi($I('giveaways'), (int) $vault['giveaways']['giveaways'], null, 'int', [], '', sprintf($I('winners_gifts'), (int) $vault['giveaways']['winners'], (int) $vault['giveaways']['gifts'])) ?>
    <?= StatsView::kpi($I('bot_answers'), $answers, null, 'int', [], $I('bot_answers_hint'), $user['bot_enabled'] === null ? $I('bot_none') : $I($user['bot_blocked'] ? 'bot_blocked' : ($user['bot_enabled'] ? 'bot_on' : 'bot_off'))) ?>
    <?= StatsView::kpi($I('lives'), (int) $chat['own']['lives'], null, 'int', [], '', sprintf($I('chatters_n'), StatsView::num((int) $chat['own']['chatters']))) ?>
    <?= StatsView::kpi($I('networks'), count(array_filter($access['networks'], static fn (array $n): bool => !$n['private'])), null, 'int', [], $I('networks_hint'), sprintf($I('sessions_n'), count($access['sessions']), (int) $access['active'])) ?>
</section>

<section class="card stats-card" id="networks">
    <div class="card-head"><h2><?= e($I('access_title')) ?></h2></div>
    <?php if ($access['near'] !== []): ?>
        <div class="insights">
            <p class="insight tone-warn">
                <?= e($I('near_intro')) ?>
                <?php foreach ($access['near'] as $near): ?>
                    <a class="badge warn" href="<?= e($open($near['id'])) ?>"><?= e($near['username']) ?></a>
                    <small class="muted"><?= e(sprintf($I('near_detail'), $near['networks'], $near['sessions'])) ?><?= $near['same_agent'] ? ' · ' . e($I('same_browser')) : '' ?></small>
                <?php endforeach; ?>
            </p>
        </div>
    <?php endif; ?>
    <p class="muted small"><?= e($I('access_help')) ?></p>
    <?php if ($access['networks'] === []): ?>
        <p class="empty"><?= e($I('no_sessions')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="admin_user_networks">
                <thead><tr>
                    <th data-col="network"><?= e($I('network')) ?></th>
                    <th data-col="sessions" class="num"><?= e($I('sessions')) ?></th>
                    <th data-col="browsers"><?= e($I('browsers')) ?></th>
                    <th data-col="first"><?= e($I('first_used')) ?></th>
                    <th data-col="last"><?= e($I('last_used')) ?></th>
                    <th data-col="others"><?= e($I('also_here')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($access['networks'] as $net): ?>
                    <tr>
                        <td data-col="network" data-card-title>
                            <code><?= e($net['network']) ?></code>
                            <?php if ($net['private']): ?><span class="badge off" title="<?= e($I('private_hint')) ?>"><?= e($I('private')) ?></span><?php endif; ?>
                            <?php if (count($net['ips']) > 1 || $net['ips'][0] !== $net['network']): ?>
                                <small class="muted block"><?= e(implode(', ', array_slice($net['ips'], 0, 4))) ?><?= count($net['ips']) > 4 ? ' +' . (count($net['ips']) - 4) : '' ?></small>
                            <?php endif; ?>
                        </td>
                        <td data-col="sessions" class="num"><?= (int) $net['sessions'] ?></td>
                        <td data-col="browsers" class="small"><?= e(implode(', ', $net['agents'])) ?></td>
                        <td data-col="first" class="nowrap" data-sort="<?= e(sort_key((string) $net['first'])) ?>"><?= e(fmt_datetime((string) $net['first'])) ?></td>
                        <td data-col="last" class="nowrap" data-sort="<?= e(sort_key((string) $net['last'])) ?>"><?= e(fmt_datetime((string) $net['last'])) ?></td>
                        <td data-col="others" data-sort="<?= count($net['others']) + count($net['viewers']) ?>">
                            <?php foreach ($net['others'] as $other): ?>
                                <a class="badge warn" href="<?= e($open($other['id'])) ?>" title="<?= e(sprintf($I('other_hint'), $other['sessions'], fmt_datetime($other['last']))) ?>"><?= e($other['username']) ?><?= $other['same_agent'] ? ' ≈' : '' ?></a>
                            <?php endforeach; ?>
                            <?php foreach ($net['viewers'] as $viewer): ?>
                                <span class="badge off" title="<?= e(sprintf($I('viewer_hint'), fmt_datetime($viewer['at']))) ?>">@<?= e($viewer['login']) ?></span>
                            <?php endforeach; ?>
                            <?= $net['others'] === [] && $net['viewers'] === [] ? '<span class="muted">—</span>' : '' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($access['sessions'] !== []): ?>
        <details class="insight-details">
            <summary><?= e(sprintf($I('all_sessions'), count($access['sessions']))) ?></summary>
            <div class="table-wrap">
                <table class="stats-table compact" data-sortable>
                    <thead><tr>
                        <th data-col="started"><?= e($I('started')) ?></th>
                        <th data-col="last"><?= e($I('last_used')) ?></th>
                        <th data-col="ip">IP</th>
                        <th data-col="browser"><?= e($I('browser')) ?></th>
                        <th data-col="ended"><?= e($I('ended')) ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($access['sessions'] as $session): ?>
                        <tr>
                            <td data-col="started" class="nowrap" data-sort="<?= e(sort_key((string) $session['created_at'])) ?>"><?= e(fmt_datetime((string) $session['created_at'])) ?></td>
                            <td data-col="last" class="nowrap" data-sort="<?= e($session['last_seen_at'] ? sort_key((string) $session['last_seen_at']) : '') ?>"><?= $session['last_seen_at'] ? e(fmt_datetime((string) $session['last_seen_at'])) : '—' ?></td>
                            <td data-col="ip"><code><?= e((string) $session['ip']) ?></code></td>
                            <td data-col="browser" class="small" title="<?= e((string) $session['user_agent']) ?>"><?= e($session['agent']) ?></td>
                            <td data-col="ended" class="small"><?= $session['revoked_at'] ? e(fmt_datetime((string) $session['revoked_at'])) . ($session['revoked_reason'] ? ' · ' . e(code_label('session_end', (string) $session['revoked_reason'])) : '') : '<span class="badge ok">' . e($I('active')) . '</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($I('bot')) ?></h2></div>
        <?php if ($user['bot_enabled'] === null): ?>
            <p class="empty"><?= e($I('bot_none')) ?></p>
        <?php else: ?>
            <p class="small">
                <span class="badge <?= $user['bot_blocked'] ? 'danger' : ($user['bot_enabled'] ? 'ok' : 'off') ?>"><?= e($I($user['bot_blocked'] ? 'bot_blocked' : ($user['bot_enabled'] ? 'bot_on' : 'bot_off'))) ?></span>
                <?php if ($user['bot_access']): ?><span class="badge info"><?= e(__('ui.bot_access.' . $user['bot_access'])) ?></span><?php endif; ?>
                <span class="muted"><?= e(sprintf($I('bot_since'), fmt_date((string) $user['bot_added']))) ?></span>
                <?php if ($user['bot_error']): ?><br><span class="badge warn"><?= e((string) $user['bot_error']) ?></span><?php endif; ?>
            </p>
            <p class="small muted"><?= e(sprintf(
                $I('bot_setup'),
                (int) $bot['setup']['commands_on'], (int) $bot['setup']['commands_on'] + (int) $bot['setup']['commands_off'],
                (int) $bot['setup']['custom_on'], (int) $bot['setup']['custom'],
                (int) $bot['setup']['timers_on'], (int) $bot['setup']['timers'],
                $bot['setup']['shoutouts_on'] ? $I('on') : $I('off'), (int) $bot['setup']['shoutouts_given']
            )) ?></p>
            <h3 class="small"><?= e($I('answered_14')) ?></h3>
            <?php if ($bot['answers'] === []): ?>
                <p class="empty"><?= e($I('nothing')) ?></p>
            <?php else: ?>
                <table class="stats-table compact"><tbody>
                <?php foreach ($bot['answers'] as $command => $n): ?>
                    <tr><td><code><?= e(['shoutout' => $I('shoutouts'), 'streak' => $I('streaks')][$command] ?? $command) ?></code></td><td class="cell-bar"><?= StatsView::bar((float) $n, (float) $maxAns, StatsView::num($n)) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            <?php endif; ?>
            <details class="insight-details">
                <summary><?= e(sprintf($I('commands_n'), count($bot['commands']) + count($bot['custom']))) ?></summary>
                <table class="stats-table compact"><tbody>
                <?php foreach ([...$bot['commands'], ...$bot['custom']] as $command): ?>
                    <tr>
                        <td><code>!<?= e(ltrim((string) $command['trigger'], '!')) ?></code><?= isset($command['code']) ? '' : ' <span class="badge info">' . e($I('custom')) . '</span>' ?></td>
                        <td><span class="badge <?= $command['is_enabled'] ? 'ok' : 'off' ?>"><?= e($I($command['is_enabled'] ? 'on' : 'off')) ?></span></td>
                        <td class="small muted"><?= e(__('ui.bot_permission.' . $command['permission'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
            </details>
            <details class="insight-details">
                <summary><?= e(sprintf($I('log_n'), $bot['lines'])) ?></summary>
                <table class="stats-table compact"><tbody>
                <?php foreach ($bot['log'] as $line): ?>
                    <tr>
                        <td class="nowrap small"><?= e(fmt_datetime((string) $line['at'])) ?></td>
                        <td class="small"><?= $line['level'] !== 'info' ? '<span class="badge warn">' . e((string) $line['level']) . '</span> ' : '' ?><?= e((string) $line['message']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
            </details>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($I('content')) ?></h2></div>
        <?php if ((int) $content['total'] === 0): ?>
            <p class="empty"><?= e($I('nothing')) ?></p>
        <?php else: ?>
            <p class="small">
                <?php foreach ($content['by_status'] as $status => $n): ?>
                    <span class="badge stream-<?= e((string) $status) ?>"><?= e(code_label('stream_status', (string) $status)) ?>: <?= (int) $n ?></span>
                <?php endforeach; ?>
            </p>
            <p class="small muted"><?= e(sprintf($I('content_line'), fmt_date((string) $content['first']), (int) $content['pushed'], (int) $content['collabs'])) ?></p>
            <h3 class="small"><?= e($I('per_month')) ?></h3>
            <table class="stats-table compact"><tbody>
            <?php foreach ($content['by_month'] as $month => $n): ?>
                <tr><td class="nowrap"><?= e((string) $month) ?></td><td class="cell-bar"><?= StatsView::bar((float) $n, (float) $maxMon, StatsView::num((int) $n)) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
            <details class="insight-details">
                <summary><?= e(sprintf($I('latest_n'), count($content['latest']))) ?></summary>
                <table class="stats-table compact"><tbody>
                <?php foreach ($content['latest'] as $row): ?>
                    <tr>
                        <td class="nowrap small"><?= $row['scheduled_start'] ? e(fmt_datetime((string) $row['scheduled_start'], 'd/m/y H:i')) : '<span class="muted">' . e(__('ui.label.undated')) . '</span>' ?></td>
                        <td class="small"><?= e(mb_strimwidth((string) $row['title'], 0, 90, '…')) ?><?= $row['games'] ? '<br>' . game_name((string) $row['games'], true) : '' ?></td>
                        <td><span class="badge stream-<?= e((string) $row['status']) ?>"><?= e(code_label('stream_status', (string) $row['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table>
            </details>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($I('vault_title')) ?></h2></div>
    <p class="small muted"><?= e(sprintf(
        $I('vault_line'),
        (int) $vault['totals']['keys'], (int) $vault['totals']['games'], (int) $vault['totals']['sealed'],
        (int) $vault['totals']['received'], (int) $vault['totals']['from_prizes'],
        (int) $vault['transfers']['sent'], (int) $vault['transfers']['sent_ok'], (int) $vault['transfers']['got']
    )) ?></p>
    <p class="small muted"><?= e(sprintf(
        $I('giveaways_line'),
        (int) $vault['giveaways']['giveaways'], (int) $vault['giveaways']['entries'], (int) $vault['giveaways']['winners'],
        (int) $vault['giveaways']['claimed'], (int) $vault['giveaways']['gifts']
    )) ?></p>
    <div class="stats-grid four">
        <div>
            <h3 class="small"><?= e($I('origins')) ?></h3>
            <?php if ($vault['by_origin'] === []): ?>
                <p class="empty"><?= e($I('nothing')) ?></p>
            <?php else: ?>
                <table class="stats-table compact"><tbody>
                <?php foreach ($vault['by_origin'] as $from => $n): ?>
                    <tr><td><?= e($I('from_' . $from)) ?></td><td class="cell-bar"><?= StatsView::bar((float) $n, (float) max($vault['by_origin']), StatsView::num((int) $n)) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
            <?php endif; ?>
        </div>
        <div><h3 class="small"><?= e(__('ui.field.status')) ?></h3><?= $table($vault['by_status'], 'key_status') ?></div>
        <div>
            <h3 class="small" title="<?= e($I('looks_hint')) ?>"><?= e($I('looks')) ?></h3>
            <?= $table($vault['looks'], 'key_status') ?>
        </div>
        <div><h3 class="small"><?= e($I('sources')) ?></h3><?= $table($vault['by_source'], 'key_platform') ?></div>
        <div><h3 class="small"><?= e($I('platforms')) ?></h3><?= $table($vault['by_platform'], 'game_platform') ?></div>
        <div><h3 class="small"><?= e($I('types')) ?></h3><?= $table($vault['by_type'], 'key_type') ?></div>
    </div>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($I('chat_title')) ?></h2></div>
    <p class="small muted"><?= e(sprintf(
        $I('own_channel'),
        (int) $chat['own']['lives'], StatsView::num((float) $chat['own']['hours'], 'hours'), StatsView::num((int) $chat['own']['chatters']),
        StatsView::num((int) $chat['own']['messages']), $chat['own']['last_live'] ? fmt_date((string) $chat['own']['last_live']) : '—'
    )) ?></p>
    <h3 class="small"><?= e($I('elsewhere')) ?></h3>
    <?php if ($chat['twitch_id'] === null): ?>
        <p class="empty"><?= e($I('no_twitch')) ?></p>
    <?php elseif ($chat['elsewhere'] === []): ?>
        <p class="empty"><?= e($I('elsewhere_none')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="admin_user_chats">
                <thead><tr>
                    <th data-col="channel"><?= e($I('channel')) ?></th>
                    <th data-col="lives" class="num"><?= e($I('lives')) ?></th>
                    <th data-col="hours"><?= e($I('time_in_chat')) ?></th>
                    <th data-col="messages" class="num"><?= e($I('messages')) ?></th>
                    <th data-col="first"><?= e($I('first_used')) ?></th>
                    <th data-col="last"><?= e($I('last_used')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($chat['elsewhere'] as $c): ?>
                    <tr>
                        <td data-col="channel" data-card-title><a href="<?= e(url('/admin/channels/view?id=' . (int) $c['user_id'])) ?>"><?= e((string) $c['channel']) ?></a></td>
                        <td data-col="lives" class="num"><?= (int) $c['lives'] ?></td>
                        <td data-col="hours" data-sort="<?= e((string) $c['hours']) ?>"><?= StatsView::bar((float) $c['hours'], $maxHrs, StatsView::num((float) $c['hours'], 'hours')) ?></td>
                        <td data-col="messages" class="num"><?= e(StatsView::num((int) $c['messages'])) ?></td>
                        <td data-col="first" class="nowrap" data-sort="<?= e(sort_key((string) $c['first'])) ?>"><?= e(fmt_date((string) $c['first'])) ?></td>
                        <td data-col="last" class="nowrap" data-sort="<?= e(sort_key((string) $c['last'])) ?>"><?= e(fmt_datetime((string) $c['last'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
