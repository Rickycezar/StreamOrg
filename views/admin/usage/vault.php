<?php
/**
 * Administration → Usage → Vault: keys added (by where they came from),
 * keys given away, reveals and transfers; the keys' state and the vault
 * modes in use; and the streamers adding the most keys, each opening their
 * account or their keys (never the codes).
 *
 * @var string $tab @var UsageStats $stats @var array $report
 */
$T = UsageView::t(...);
$s = $report['series'];
$k = $report['kpis'];
$maxAdded = max(1, ...array_map('intval', array_column($report['top'], 'added') ?: [0]));
?>
<?= View::partial('admin/usage/_head', ['tab' => $tab, 'stats' => $stats]) ?>

<section class="kpis">
    <?= UsageView::kpi('added', $k['added'], array_map(static fn (...$v) => array_sum($v), ...array_values($s['origin'])), '', url('/admin/data/keys')) ?>
    <?= UsageView::kpi('given', $k['given']) ?>
    <?= UsageView::kpi('reveals', $k['reveals'], $s['reveals']) ?>
    <?= UsageView::kpi('transfers', $k['transfers']) ?>
    <?= UsageView::kpi('keepers', $k['keepers']) ?>
</section>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('over_time')) ?></h2><small class="muted"><?= e($T('chart_hint')) ?></small></div>
    <?php
    $series = [];
    foreach (['own' => 'ink', 'streamorg' => 'purple', 'transfer' => 'ok'] as $origin => $color) {
        $series[] = StatsView::series(UsageView::label('origin', $origin), $s['origin'][$origin] ?? [], ['type' => 'bar', 'color' => $color, 'stack' => 'keys']);
    }
    $series[] = StatsView::series($T('s_reveals'), $s['reveals'], ['axis' => 'right', 'color' => 'warn']);
    ?>
    <?= UsageView::chart($stats, $tab, [['name' => $T('view_keys'), 'series' => $series]]) ?>
</section>

<div class="stats-grid">
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('key_status')) ?></h2><small class="muted"><?= e($T('key_status_hint')) ?></small></div>
        <?= UsageView::split($report['status'], 'key', ['available' => 'ok', 'for_giveaway' => 'purple', 'given_away' => 'ink', 'used' => 'soft', 'reserved' => 'warn', 'transferred' => 'muted']) ?>
        <h3 class="usage-sub"><?= e($T('vault_modes')) ?></h3>
        <?= UsageView::split($report['modes'], 'mode', ['managed' => 'ink', 'private' => 'purple', 'none' => 'muted']) ?>
    </section>
    <section class="card stats-card">
        <div class="card-head"><h2><?= e($T('reveal_kinds')) ?></h2><small class="muted"><?= e($T('reveal_kinds_hint')) ?></small></div>
        <?= UsageView::split($report['reveal_kinds'], 'reveal', ['claimed' => 'ok', 'entered' => 'ink', 'revealed' => 'warn']) ?>
    </section>
</div>

<section class="card stats-card">
    <div class="card-head"><h2><?= e($T('top_vault')) ?></h2></div>
    <?php if ($report['top'] === []): ?>
        <p class="empty"><?= e($T('nothing')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="stats-table" data-sortable data-table="usage_vault">
                <thead><tr>
                    <th data-col="name"><?= e($T('col_streamer')) ?></th>
                    <th data-col="added"><?= e($T('kpi_added')) ?></th>
                    <th data-col="available" class="num"><?= e(UsageView::label('key', 'available')) ?></th>
                    <th data-col="given" class="num"><?= e(UsageView::label('key', 'given_away')) ?></th>
                    <th data-col="total" class="num"><?= e($T('col_total')) ?></th>
                    <th data-col="last"><?= e($T('col_last')) ?></th>
                    <th data-col="open"></th>
                </tr></thead>
                <tbody>
                <?php foreach ($report['top'] as $r): ?>
                    <tr>
                        <td data-col="name" data-card-title data-sort="<?= e(mb_strtolower((string) $r['name'])) ?>"><?= UsageView::person($r) ?></td>
                        <td data-col="added" data-sort="<?= (int) $r['added'] ?>"><?= StatsView::bar((float) $r['added'], $maxAdded, StatsView::num($r['added'])) ?></td>
                        <td data-col="available" class="num"><?= e(StatsView::num($r['available'])) ?></td>
                        <td data-col="given" class="num"><?= e(StatsView::num($r['given'])) ?></td>
                        <td data-col="total" class="num"><?= e(StatsView::num($r['total'])) ?></td>
                        <td data-col="last" data-sort="<?= e((string) $r['last']) ?>"><?= e(UsageView::when($r['last'])) ?></td>
                        <td data-col="open"><a class="btn small" href="<?= e(url('/admin/data/keys?user=' . (int) $r['id'])) ?>"><?= e($T('open_keys')) ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
