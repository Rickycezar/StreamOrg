<?php
/**
 * Administration → Usage → Security: requests by kind of visitor (signed
 * in, anonymous, robots, scripts, scanners) per day, where they come from,
 * which robots crawl, the busiest robot and scanner addresses, sign-ins
 * and failed or blocked attempts (by address and by country), and
 * sign-ins from a country the account never used before.
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T  = UsageView::t(...);
$s  = $report['series'];
$k  = $report['kpis'];
$since  = $report['since'];
$logged = $since !== null && $since !== false && (string) $since <= $stats->before();
$colors = ['person' => 'ok', 'visitor' => 'ink', 'bot' => 'purple', 'tool' => 'warn', 'scanner' => 'danger'];
$maxCountry = max(1, ...array_map('intval', array_column($report['countries'], 'total') ?: [0]));
$maxRobot   = max(1, ...array_map('intval', array_column($report['robots'], 'hits') ?: [0]));
$maxLogin   = max(1, ...array_map('intval', array_column($report['login_countries'], 'logins') ?: [0]));
$robotShare = $k['requests'][0] > 0 ? UsageView::share($k['robots'][0] + $k['scans'][0], $k['requests'][0]) : '';
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<p class="muted small stats-note">
    <?= e($since ? sprintf($T('security_since'), fmt_date((string) $since)) : $T('security_starts')) ?>
    · <?= e($T('security_admins')) ?>
    <?php if (!$report['geoip']): ?> · <strong class="warn"><?= e($T('geoip_missing')) ?></strong><?php endif; ?>
</p>

<section class="kpis">
    <?= UsageView::kpi('requests', $k['requests'], array_map(static fn (...$v) => array_sum($v), ...array_values(array_intersect_key($s, $colors))), $robotShare !== '' ? sprintf($T('robot_share'), $robotShare) : '', null, $logged) ?>
    <?= UsageView::kpi('humans', $k['humans'], array_map(static fn ($a, $b) => $a + $b, $s['person'], $s['visitor']), '', null, $logged) ?>
    <?= UsageView::kpi('robots', $k['robots'], array_map(static fn ($a, $b) => $a + $b, $s['bot'], $s['tool']), '', null, $logged) ?>
    <?= UsageView::kpi('scans', $k['scans'], $s['scanner'], '', null, false) ?>
    <?= UsageView::kpi('signins', $k['signins'], $s['logins'], sprintf($T('countries_sub'), StatsView::num($report['country_count'])), null, $logged) ?>
    <?= UsageView::kpi('failed', $k['failed'], $s['failed'], '', null, false) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?php
    $series = [];
    foreach ($colors as $class => $color) {
        $series[] = StatsView::series($T('class_' . $class), $s[$class] ?? [], ['type' => 'bar', 'color' => $color, 'stack' => 'req']);
    }
    ?>
    <?= UsageView::chart($stats, $tab, [
        ['name' => $T('view_requests'), 'series' => $series],
        ['name' => $T('view_signins'), 'series' => [
            StatsView::series($T('s_signins'), $s['logins'], ['type' => 'bar', 'color' => 'ok']),
            StatsView::series($T('s_failed_signins'), $s['failed'], ['type' => 'bar', 'color' => 'danger']),
        ]],
    ]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('where_from')) ?></h2><small class="muted"><?= e($T('where_from_hint')) ?></small></div>
        <?php if ($report['countries'] === []): ?>
            <p class="empty"><?= e($T('security_starts')) ?></p>
        <?php else: ?>
            <table class="stats-table compact geo-table">
                <thead><tr><th><?= e($T('col_country')) ?></th><th><?= e($T('col_requests')) ?></th><th class="num"><?= e($T('class_person')) ?></th><th class="num"><?= e($T('class_visitor')) ?></th><th class="num"><?= e($T('col_robots')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['countries'] as $c): ?>
                    <tr>
                        <td><?= UsageView::place((string) $c['country']) ?></td>
                        <td>
                            <span class="geo-stack" style="width:<?= round(max(4, $c['total'] / $maxCountry * 100), 1) ?>%" title="<?= e(StatsView::num($c['total'])) ?>">
                                <?php foreach (['person' => 'ok', 'visitor' => 'ink', 'robots' => 'purple', 'scanner' => 'danger'] as $part => $tone): ?>
                                    <?php if ((int) $c[$part] > 0): ?><i class="<?= $tone ?>" style="flex-grow:<?= (int) $c[$part] ?>"></i><?php endif; ?>
                                <?php endforeach; ?>
                            </span>
                            <small class="muted"><?= e(StatsView::num($c['total'])) ?></small>
                        </td>
                        <td class="num"><?= e(StatsView::num($c['person'])) ?></td>
                        <td class="num"><?= e(StatsView::num($c['visitor'])) ?></td>
                        <td class="num"><?= e(StatsView::num((int) $c['robots'] + (int) $c['scanner'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('robots_title')) ?></h2><small class="muted"><?= e($T('robots_hint')) ?></small></div>
        <?php if ($report['robots'] === []): ?>
            <p class="empty"><?= e($T('nothing')) ?></p>
        <?php else: ?>
            <ul class="bar-list rank">
                <?php foreach ($report['robots'] as $r): $kind = SecurityLog::kindOf((string) $r['agent']); ?>
                    <li>
                        <span><?= e((string) $r['agent']) ?> <small class="badge robot-<?= e($kind) ?>"><?= e(UsageView::label('robot', $kind ?: 'other')) ?></small></span>
                        <?= StatsView::bar((float) $r['hits'], $maxRobot, sprintf($T('robot_line'), StatsView::num($r['hits']), StatsView::num($r['countries'])), $r['class'] === 'tool' ? 'warn' : 'purple') ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <h3 class="usage-sub"><?= e($T('robot_answers')) ?></h3>
            <?= UsageView::split($report['status'], 'status', ['200' => 'ok', '300' => 'ink', '400' => 'warn', '500' => 'danger']) ?>
        <?php endif; ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('ips_title')) ?></h2><small class="muted"><?= e(sprintf($T('ips_hint'), SecurityLog::KEEP_IPS)) ?></small></div>
    <?php if ($report['ips'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_security_ips">
                <thead><tr>
                    <th data-col="ip"><?= e($T('col_address')) ?></th>
                    <th data-col="class"><?= e($T('col_kind')) ?></th>
                    <th data-col="hits" class="num"><?= e($T('col_requests')) ?></th>
                    <th data-col="errors" class="num"><?= e($T('col_errors')) ?></th>
                    <th data-col="days" class="num"><?= e($T('col_days')) ?></th>
                    <th data-col="path"><?= e($T('col_last_path')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['ips'] as $i): ?>
                    <tr>
                        <td data-col="ip" data-card-title data-sort="<?= e((string) $i['ip']) ?>"><?= UsageView::address((string) $i['ip'], (string) $i['country'], (string) $i['asn']) ?></td>
                        <td data-col="class"><span class="badge sec-<?= e((string) $i['class']) ?>"><?= e($T('class_' . $i['class'])) ?></span> <small class="muted"><?= e((string) $i['agent']) ?></small></td>
                        <td data-col="hits" class="num"><?= e(StatsView::num($i['hits'])) ?></td>
                        <td data-col="errors" class="num<?= (int) $i['errors'] > 0 ? ' warn' : '' ?>"><?= e(StatsView::num($i['errors'])) ?></td>
                        <td data-col="days" class="num"><?= e(StatsView::num($i['days'])) ?></td>
                        <td data-col="path"><code class="sec-path"><?= e((string) $i['last_path']) ?></code></td>
                        <td data-col="last" data-sort="<?= e((string) $i['last_at']) ?>"><?= e(fmt_datetime((string) $i['last_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('attempts_title')) ?></h2><small class="muted"><?= e($T('attempts_hint')) ?></small></div>
        <?= UsageView::split($report['kinds'], 'event', ['login' => 'ok', 'failed' => 'warn', 'blocked' => 'danger']) ?>
        <?php if ($report['scopes'] !== []): ?>
            <h3 class="usage-sub"><?= e($T('failed_where')) ?></h3>
            <?= UsageView::split($report['scopes'], 'scope') ?>
        <?php endif; ?>
        <h3 class="usage-sub"><?= e($T('attackers')) ?></h3>
        <?php if ($report['attackers'] === []): ?>
            <p class="empty small"><?= e($T('no_failed')) ?></p>
        <?php else: ?>
            <table class="stats-table compact">
                <thead><tr><th><?= e($T('col_address')) ?></th><th class="num"><?= e($T('col_attempts')) ?></th><th><?= e($T('col_tried')) ?></th><th><?= e($T('col_last')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($report['attackers'] as $a): ?>
                    <tr>
                        <td><?= UsageView::address($a['ip'], (string) $a['country'], (string) $a['asn']) ?></td>
                        <td class="num"><?= e(StatsView::num($a['attempts'])) ?><?= (int) $a['blocked'] > 0 ? ' <small class="badge danger">' . e(sprintf($T('blocked_n'), StatsView::num($a['blocked']))) . '</small>' : '' ?></td>
                        <td><small><?= e(mb_strimwidth((string) $a['tried'], 0, 80, '…')) ?></small></td>
                        <td><small><?= e(fmt_datetime((string) $a['last'])) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('signins_where')) ?></h2><small class="muted"><?= e($T('signins_where_hint')) ?></small></div>
        <?php if ($report['login_countries'] === []): ?>
            <p class="empty small"><?= e($T('security_starts')) ?></p>
        <?php else: ?>
            <ul class="bar-list">
                <?php foreach ($report['login_countries'] as $c): ?>
                    <li><?= UsageView::place((string) $c['country']) ?><?= StatsView::bar((float) $c['logins'], $maxLogin, sprintf($T('login_line'), StatsView::num($c['logins']), StatsView::num($c['people'])), 'ok') ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <h3 class="usage-sub"><?= e($T('unusual')) ?></h3>
        <?php if ($report['unusual'] === []): ?>
            <p class="empty small"><?= e($T('no_unusual')) ?></p>
        <?php else: ?>
            <ul class="admin-list sec-unusual">
                <?php foreach ($report['unusual'] as $u): ?>
                    <li>
                        <?= UsageView::person($u) ?> · <?= UsageView::place((string) $u['country']) ?>
                        <small class="muted block"><?= e(fmt_datetime((string) $u['at'])) ?> · <code><?= e((string) $u['ip']) ?></code><?= $u['asn'] !== '' ? ' · ' . e((string) $u['asn']) : '' ?></small>
                        <small class="muted block"><?= e(sprintf($T('unusual_before'), implode(', ', array_map(GeoIp::name(...), array_filter(explode(' ', (string) $u['before'])))))) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<p class="muted small geo-credit"><?= e($T('geoip_credit')) ?> <a href="https://db-ip.com" rel="noopener" target="_blank">DB-IP</a></p>
