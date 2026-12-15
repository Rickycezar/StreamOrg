<?php
/**
 * Administration → Game looks → one viewer: who they are (streamer,
 * confirmed e-mail, public page), the looks they were given in each game
 * (how, when, to take back), the looks left to give them (free ones are
 * everybody's and not offered), and their history: every look given,
 * taken back, redeemed, given to many at once or sent as a prize link.
 *
 * @var array $viewer (with creator: the streamer's username, when it is one)
 * @var array<string, array{looks: array, free: array, owned: array, texts: array, tied: array<string, string>}> $games
 * @var list<array> $grants @var list<array> $history
 */
$kinds   = ['hero' => __('ui.cosmetics.kind_hero'), 'effect' => __('ui.cosmetics.kind_effect'), 'finale' => __('ui.cosmetics.kind_finale'), 'scene' => __('ui.cosmetics.kind_scene')];
$nameOf  = static fn (string $game, string $kind, string $id): string => isset($games[$game]['looks'][$kind][$id]) ? ($games[$game]['texts'][$games[$game]['looks'][$kind][$id]['name']] ?? $id) : $id;
$artOf   = static fn (string $game, string $kind, string $id): ?string => isset($games[$game]['looks'][$kind][$id]['preview']) ? url('/games/' . $game . '/' . $games[$game]['looks'][$kind][$id]['preview']) : null;
$byGame  = [];

foreach ($grants as $g) {
    $byGame[(string) $g['game']][] = $g;
}
?>
<div class="page-head cos-viewer-head">
    <span class="pub-avatar">
        <?php if ($pic = Avatars::viewerUrl($viewer)): ?><img src="<?= e($pic) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
    </span>
    <div>
        <h1>@<?= e((string) $viewer['twitch_login']) ?></h1>
        <p class="cos-viewer-tags">
            <?php if ($viewer['creator'] !== null): ?><span class="badge"><?= e(sprintf(__('ui.cosmetics.is_streamer'), (string) $viewer['creator'])) ?></span><?php endif; ?>
            <span class="badge<?= $viewer['email_verified_at'] !== null ? ' ok' : '' ?>"><?= e(__($viewer['email_verified_at'] !== null ? 'ui.cosmetics.email_confirmed' : 'ui.cosmetics.email_missing')) ?></span>
            <span class="badge<?= !empty($viewer['public_profile']) ? ' ok' : '' ?>"><?= e(__(!empty($viewer['public_profile']) ? 'ui.cosmetics.public_on' : 'ui.cosmetics.public_off')) ?></span>
            <small class="muted"><?= e(sprintf(__('ui.cosmetics.viewer_since'), fmt_date($viewer['created_at']))) ?></small>
        </p>
    </div>
    <div class="cos-viewer-actions">
        <a class="btn small ghost" href="<?= e(url('/admin/cosmetics?tab=grants')) ?>">← <?= e(__('ui.cosmetics.title')) ?></a>
        <?php if (!empty($viewer['public_profile'])): ?><a class="btn small ghost" href="<?= e(url('/player?u=' . rawurlencode((string) $viewer['twitch_login']))) ?>" target="_blank" rel="noopener"><?= e(__('ui.viewer_public.open')) ?> ↗</a><?php endif; ?>
        <?php if (!empty($viewer['background_path'])): ?>
            <form method="post" action="<?= e(url('/admin/cosmetics/background-remove')) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
                <input type="hidden" name="game" value="<?= e((string) array_key_first($games)) ?>">
                <button type="submit" class="btn small danger" data-confirm="<?= e(__('ui.viewer_public.admin_remove_confirm')) ?>"><?= e(__('ui.viewer_public.admin_remove')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php foreach ($games as $game => $g): ?>
    <section class="card cos-game" id="game-<?= e($game) ?>">
        <h2><?= e(__('ui.viewer_game.game_' . str_replace('-', '_', $game))) ?></h2>

        <h3><?= e(__('ui.cosmetics.has_looks')) ?> <span class="muted">(<?= count($byGame[$game] ?? []) ?>)</span></h3>
        <?php if (($byGame[$game] ?? []) === []): ?>
            <p class="empty"><?= e(__('ui.cosmetics.no_grants')) ?></p>
        <?php else: ?>
            <div class="cos-owned">
                <?php foreach ($byGame[$game] as $row): $art = $artOf($game, (string) $row['kind'], (string) $row['item_id']); ?>
                    <div class="cos-owned-item">
                        <span class="cos-art"><?php if ($art !== null): ?><img src="<?= e($art) ?>" alt=""><?php else: ?>✦<?php endif; ?></span>
                        <div>
                            <strong><?= e($nameOf($game, (string) $row['kind'], (string) $row['item_id'])) ?></strong>
                            <?php if ($row['available_at'] !== null && strtotime((string) $row['available_at']) > time()): ?><span class="badge warn"><?= e(sprintf(__('ui.cosmetics.waiting_until'), fmt_datetime($row['available_at']))) ?></span><?php endif; ?>
                            <small class="muted"><?= e($kinds[$row['kind']] ?? $row['kind']) ?> · <?= e($row['source'] === 'code' ? sprintf(__('ui.cosmetics.source_code'), (string) $row['code_hint']) : sprintf(__('ui.cosmetics.source_admin'), (string) ($row['granted_by_name'] ?? '—'))) ?> · <?= e(fmt_date($row['created_at'])) ?></small>
                        </div>
                        <form method="post" action="<?= e(url('/admin/cosmetics/revoke')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
                            <input type="hidden" name="game" value="<?= e($game) ?>">
                            <input type="hidden" name="item" value="<?= e($row['kind'] . ':' . $row['item_id']) ?>">
                            <button type="submit" class="btn small ghost" data-confirm="<?= e(__('ui.cosmetics.revoke_confirm')) ?>"><?= e(__('ui.cosmetics.revoke')) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php $left = []; foreach ($g['looks'] as $kind => $items) { foreach ($items as $id => $item) { if (!isset($g['free'][$kind][$id]) && !isset($g['owned'][$kind][$id]) && !($kind === 'finale' && in_array($id, $g['tied'], true))) { $left[$kind][$id] = $item; } } } ?>
        <h3><?= e(__('ui.cosmetics.give')) ?></h3>
        <?php if ($left === []): ?>
            <p class="empty"><?= e(__('ui.cosmetics.has_everything')) ?></p>
        <?php else: ?>
            <form method="post" action="<?= e(url('/admin/cosmetics/grant')) ?>">
                <?= Csrf::field() ?>
                <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
                <input type="hidden" name="game" value="<?= e($game) ?>">
                <div class="cos-pick">
                    <?php foreach ($left as $kind => $items): ?>
                        <fieldset>
                            <legend><?= e($kinds[$kind] ?? $kind) ?></legend>
                            <?php foreach ($items as $id => $item): $art = $artOf($game, $kind, $id); ?>
                                <label class="cos-chip">
                                    <input type="checkbox" name="items[]" value="<?= e($kind . ':' . $id) ?>">
                                    <?php if ($art !== null): ?><img src="<?= e($art) ?>" alt=""><?php endif; ?>
                                    <span><?= e($nameOf($game, $kind, $id)) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
                <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.cosmetics.give')) ?></button></div>
            </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>

<section class="card">
    <h2><?= e(__('ui.cosmetics.viewer_history')) ?></h2>
    <?php if ($history === []): ?>
        <p class="empty"><?= e(__('ui.message.empty_list')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th><?= e(__('ui.cosmetics.date')) ?></th><th><?= e(__('ui.cosmetics.what')) ?></th><th><?= e(__('ui.cosmetics.look')) ?></th><th><?= e(__('ui.cosmetics.who')) ?></th><th><?= e(__('ui.cosmetics.details')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($history as $h): $game = (string) $h['game']; ?>
                    <tr>
                        <td><?= e(fmt_datetime($h['at'])) ?></td>
                        <td><span class="badge cos-log-<?= e((string) $h['action']) ?>"><?= e(__('ui.cosmetics.log_' . $h['action'])) ?></span></td>
                        <td><strong><?= e($nameOf($game, (string) $h['kind'], (string) $h['item_id'])) ?></strong> <small class="muted"><?= e($kinds[$h['kind']] ?? $h['kind']) ?></small></td>
                        <td><?= e((string) ($h['by_name'] ?? ($h['action'] === 'redeem' ? '@' . $viewer['twitch_login'] : '—'))) ?></td>
                        <td>
                            <?php if ($h['code_id'] !== null): ?><a href="<?= e(url('/admin/cosmetics/code?id=' . (int) $h['code_id'])) ?>"><code>••••-<?= e((string) $h['code_hint']) ?></code></a><?php endif; ?>
                            <?php if ($h['action'] === 'bulk' && $h['note'] !== null): ?><small class="muted"><?= e((string) $h['note']) ?></small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
