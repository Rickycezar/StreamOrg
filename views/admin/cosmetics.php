<?php
/**
 * Administration → Game looks, in three tabs: the looks of a game (free
 * for everybody or not, and how to get them, in Portuguese and English);
 * a viewer's looks, found by Twitch login, to give more or take some back;
 * and codes that give looks when redeemed (made here, shown once).
 *
 * @var list<string> $games @var string $game @var string $tab
 * @var array<string, array<string, array>> $looks kind => id => item @var array<string, array> $settings
 * @var array<string, string> $texts @var string $login @var ?array $viewer @var list<array> $grants
 * @var ?array $owned @var list<array> $codes @var ?list<string> $created
 */
$kinds   = ['hero' => __('ui.cosmetics.kind_hero'), 'effect' => __('ui.cosmetics.kind_effect'), 'finale' => __('ui.cosmetics.kind_finale'), 'scene' => __('ui.cosmetics.kind_scene')];
$nameOf  = static fn (string $kind, string $id): string => isset($looks[$kind][$id]) ? ($texts[$looks[$kind][$id]['name']] ?? $id) : $id;
$preview = static fn (array $item): ?string => $item['preview'] !== null ? url('/games/' . $game . '/' . $item['preview']) : null;
$itemPicker = static function (string $name, ?array $skip) use ($looks, $kinds, $nameOf, $preview): string {
    ob_start(); ?>
    <div class="cos-pick">
        <?php foreach ($looks as $kind => $items): ?>
            <fieldset>
                <legend><?= e($kinds[$kind]) ?></legend>
                <?php foreach ($items as $id => $item): if ($skip !== null && isset($skip[$kind][$id])) { continue; } ?>
                    <label class="cos-chip">
                        <input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($kind . ':' . $id) ?>">
                        <?php if ($preview($item) !== null): ?><img src="<?= e($preview($item)) ?>" alt=""><?php endif; ?>
                        <span><?= e($nameOf($kind, $id)) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
    </div>
    <?php return (string) ob_get_clean();
};
?>
<div class="page-head">
    <h1><?= e(__('ui.cosmetics.title')) ?></h1>
</div>
<p class="muted"><?= e(__('ui.cosmetics.intro')) ?></p>

<?php if ($games === []): ?>
    <p class="empty"><?= e(__('ui.viewer_game.none')) ?></p>
    <?php return; ?>
<?php endif; ?>

<?php if (count($games) > 1): ?>
    <form method="get" class="card filters">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <label><span><?= e(__('ui.cosmetics.game')) ?></span>
            <select name="game">
                <?php foreach ($games as $g): ?><option value="<?= e($g) ?>"<?= $g === $game ? ' selected' : '' ?>><?= e(__('ui.viewer_game.game_' . str_replace('-', '_', $g))) ?></option><?php endforeach; ?>
            </select>
        </label>
        <button type="submit" class="btn"><?= e(__('ui.action.filter')) ?></button>
    </form>
<?php endif; ?>

<?= View::partial('partials/tabs', ['name' => 'cosmetics', 'active' => $tab, 'tabs' => [
    'items'  => __('ui.cosmetics.tab_items'),
    'grants' => __('ui.cosmetics.tab_grants'),
    'codes'  => __('ui.cosmetics.tab_codes'),
]]) ?>

<div data-tab-panel="items"<?= $tab === 'items' ? '' : ' hidden' ?>>
    <?php foreach ($looks as $kind => $items): ?>
        <section class="card">
            <h2><?= e($kinds[$kind]) ?></h2>
            <div class="cos-items">
                <?php foreach ($items as $id => $item): $set = $settings[$kind . ':' . $id] ?? null; ?>
                    <form class="cos-item" id="item-<?= e($kind . '-' . $id) ?>" method="post" action="<?= e(url('/admin/cosmetics/item')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="game" value="<?= e($game) ?>">
                        <input type="hidden" name="item" value="<?= e($kind . ':' . $id) ?>">
                        <div class="cos-item-head">
                            <span class="cos-art"><?php if ($preview($item) !== null): ?><img src="<?= e($preview($item)) ?>" alt=""><?php else: ?><?= $kind === 'finale' ? '⚡' : '✦' ?><?php endif; ?></span>
                            <div>
                                <strong><?= e($nameOf($kind, $id)) ?></strong>
                                <small class="muted"><?= e($id) ?></small>
                                <?php if ($kind === 'finale' && ($item['heroes'] !== null || $item['sides'] !== null)): ?>
                                    <small class="muted"><?= e(implode(' · ', array_filter([
                                        $item['sides'] !== null ? implode(', ', array_map(static fn ($s) => $texts['side.' . $s] ?? $s, $item['sides'])) : null,
                                        $item['heroes'] !== null ? implode(', ', array_map(static fn ($h) => $nameOf('hero', $h), $item['heroes'])) : null,
                                    ]))) ?></small>
                                <?php endif; ?>
                            </div>
                            <?php if ($item['default']): ?>
                                <span class="badge"><?= e(__('ui.cosmetics.default_free')) ?></span>
                            <?php else: ?>
                                <label class="cos-free"><input type="checkbox" name="free" value="1"<?= ($set['free'] ?? $item['free']) ? ' checked' : '' ?>> <?= e(__('ui.cosmetics.free')) ?></label>
                            <?php endif; ?>
                        </div>
                        <div class="cos-conditions">
                            <label><span><?= e(__('ui.cosmetics.condition_pt')) ?></span>
                                <textarea name="condition_pt" rows="2" maxlength="<?= Cosmetics::CONDITION_MAX ?>"><?= e((string) ($set['condition_pt'] ?? '')) ?></textarea></label>
                            <label><span><?= e(__('ui.cosmetics.condition_en')) ?></span>
                                <textarea name="condition_en" rows="2" maxlength="<?= Cosmetics::CONDITION_MAX ?>"><?= e((string) ($set['condition_en'] ?? '')) ?></textarea></label>
                        </div>
                        <div class="card-actions"><button type="submit" class="btn small"><?= e(__('ui.action.save')) ?></button></div>
                    </form>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<div data-tab-panel="grants"<?= $tab === 'grants' ? '' : ' hidden' ?>>
    <form class="card filters" method="get" action="<?= e(url('/admin/cosmetics')) ?>">
        <input type="hidden" name="tab" value="grants">
        <input type="hidden" name="game" value="<?= e($game) ?>">
        <label><span><?= e(__('ui.cosmetics.viewer_login')) ?></span>
            <input type="search" name="u" value="<?= e($login) ?>" placeholder="twitch_login" autocomplete="off"></label>
        <button type="submit" class="btn"><?= e(__('ui.action.search')) ?></button>
    </form>

    <?php if ($login !== '' && $viewer === null): ?>
        <p class="empty"><?= e(__('ui.cosmetics.viewer_not_found')) ?></p>
    <?php elseif ($viewer !== null): ?>
        <section class="card">
            <div class="card-head">
                <h2>@<?= e((string) $viewer['twitch_login']) ?></h2>
                <?php if (!empty($viewer['public_profile'])): ?><a class="btn small ghost" href="<?= e(url('/player?u=' . rawurlencode((string) $viewer['twitch_login']))) ?>" target="_blank" rel="noopener"><?= e(__('ui.viewer_public.open')) ?> ↗</a><?php endif; ?>
                <?php if (!empty($viewer['background_path'])): ?>
                    <form method="post" action="<?= e(url('/admin/cosmetics/background-remove')) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
                        <input type="hidden" name="game" value="<?= e($game) ?>">
                        <button type="submit" class="btn small danger" data-confirm="<?= e(__('ui.viewer_public.admin_remove_confirm')) ?>"><?= e(__('ui.viewer_public.admin_remove')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <?php if ($grants === []): ?>
                <p class="empty"><?= e(__('ui.cosmetics.no_grants')) ?></p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th><?= e(__('ui.cosmetics.look')) ?></th><th><?= e(__('ui.cosmetics.source')) ?></th><th><?= e(__('ui.cosmetics.date')) ?></th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($grants as $g): ?>
                            <tr>
                                <td><strong><?= e($nameOf($g['kind'], $g['item_id'])) ?></strong> <small class="muted"><?= e($kinds[$g['kind']] ?? $g['kind']) ?></small></td>
                                <td><?= e($g['source'] === 'code' ? sprintf(__('ui.cosmetics.source_code'), (string) $g['code_hint']) : sprintf(__('ui.cosmetics.source_admin'), (string) ($g['granted_by_name'] ?? '—'))) ?></td>
                                <td><?= e(fmt_date($g['created_at'])) ?></td>
                                <td>
                                    <form method="post" action="<?= e(url('/admin/cosmetics/revoke')) ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
                                        <input type="hidden" name="game" value="<?= e((string) $g['game']) ?>">
                                        <input type="hidden" name="item" value="<?= e($g['kind'] . ':' . $g['item_id']) ?>">
                                        <button type="submit" class="btn small ghost" data-confirm="<?= e(__('ui.cosmetics.revoke_confirm')) ?>"><?= e(__('ui.cosmetics.revoke')) ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <form class="card" method="post" action="<?= e(url('/admin/cosmetics/grant')) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="viewer_id" value="<?= (int) $viewer['id'] ?>">
            <input type="hidden" name="game" value="<?= e($game) ?>">
            <h2><?= e(__('ui.cosmetics.give')) ?></h2>
            <p class="muted small"><?= e(__('ui.cosmetics.give_help')) ?></p>
            <?= $itemPicker('items', $owned) ?>
            <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.cosmetics.give')) ?></button></div>
        </form>
    <?php endif; ?>
</div>

<div data-tab-panel="codes"<?= $tab === 'codes' ? '' : ' hidden' ?>>
    <?php if ($created !== null): ?>
        <section class="card cos-created">
            <h2><?= e(sprintf(__('ui.cosmetics.codes_created'), count($created))) ?></h2>
            <p class="warn-text"><?= e(__('ui.cosmetics.codes_once')) ?></p>
            <textarea readonly rows="<?= min(12, count($created)) ?>" class="cos-code-list"><?= e(implode("\n", $created)) ?></textarea>
        </section>
    <?php endif; ?>

    <form class="card" method="post" action="<?= e(url('/admin/cosmetics/codes')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="game" value="<?= e($game) ?>">
        <h2><?= e(__('ui.cosmetics.new_codes')) ?></h2>
        <p class="muted small"><?= e(__('ui.cosmetics.codes_help')) ?></p>
        <?= $itemPicker('items', null) ?>
        <fieldset class="cos-deliver">
            <label><input type="radio" name="deliver" value="show" checked> <?= e(__('ui.cosmetics.deliver_show')) ?></label>
            <label><input type="radio" name="deliver" value="vault"> <?= e(__('ui.cosmetics.deliver_vault')) ?>
                <input type="text" name="account" value="streamorg" maxlength="60" aria-label="<?= e(__('ui.cosmetics.deliver_account')) ?>"></label>
            <p class="muted small"><?= e(__('ui.cosmetics.deliver_help')) ?></p>
        </fieldset>
        <div class="cos-code-opts">
            <label><span><?= e(__('ui.cosmetics.count')) ?></span><input type="number" name="count" value="1" min="1" max="500" required></label>
            <label><span><?= e(__('ui.cosmetics.max_uses')) ?></span><input type="number" name="max_uses" value="1" min="1" max="100000" required></label>
            <label><span><?= e(__('ui.cosmetics.expires')) ?> <small class="muted">(<?= e(__('ui.transfer.optional')) ?>)</small></span><input type="date" name="expires_at"></label>
            <label class="grow"><span><?= e(__('ui.cosmetics.note')) ?> <small class="muted">(<?= e(__('ui.transfer.optional')) ?>)</small></span><input type="text" name="note" maxlength="200"></label>
        </div>
        <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.cosmetics.create_codes')) ?></button></div>
    </form>

    <section class="card">
        <h2><?= e(__('ui.cosmetics.codes_list')) ?> (<?= count($codes) ?>)</h2>
        <?php if ($codes === []): ?>
            <p class="empty"><?= e(__('ui.message.empty_list')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th><?= e(__('ui.cosmetics.code')) ?></th><th><?= e(__('ui.cosmetics.looks')) ?></th><th><?= e(__('ui.cosmetics.uses')) ?></th><th><?= e(__('ui.cosmetics.expires')) ?></th><th><?= e(__('ui.cosmetics.note')) ?></th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($codes as $c): $off = $c['disabled_at'] !== null; $ended = $c['expires_at'] !== null && strtotime((string) $c['expires_at']) < time(); ?>
                        <tr class="<?= $off || $ended ? 'muted' : '' ?>">
                            <td><code>••••-••••-<?= e((string) $c['code_hint']) ?></code> <a class="small" href="<?= e(url('/admin/cosmetics/code?id=' . (int) $c['id'])) ?>"><?= e(__('ui.cosmetics.history')) ?></a></td>
                            <td><?= e(implode(', ', array_map(static fn (array $i): string => $nameOf((string) $i['kind'], (string) $i['id']), json_decode((string) $c['items'], true) ?: []))) ?></td>
                            <td><?= (int) $c['uses'] ?> / <?= (int) $c['max_uses'] ?><?php if ((int) $c['uses'] >= (int) $c['max_uses']): ?> <span class="badge"><?= e(__('ui.cosmetics.used_up')) ?></span><?php endif; ?></td>
                            <td><?= $c['expires_at'] !== null ? e(fmt_date($c['expires_at'])) : '—' ?><?php if ($ended): ?> <span class="badge warn"><?= e(__('ui.cosmetics.expired')) ?></span><?php endif; ?></td>
                            <td><?= e((string) ($c['note'] ?? '')) ?> <small class="muted"><?= e((string) ($c['created_by_name'] ?? '')) ?> · <?= e(fmt_date($c['created_at'])) ?></small></td>
                            <td>
                                <?php if ($off): ?>
                                    <span class="badge"><?= e(__('ui.cosmetics.disabled')) ?></span>
                                <?php else: ?>
                                    <form method="post" action="<?= e(url('/admin/cosmetics/codes/disable')) ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                        <button type="submit" class="btn small ghost" data-confirm="<?= e(__('ui.cosmetics.disable_confirm')) ?>"><?= e(__('ui.cosmetics.disable')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
