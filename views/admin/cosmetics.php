<?php
/**
 * Administration → Game looks, in four tabs: the looks of a game (free
 * for everybody or not, and how to get them, in Portuguese and English);
 * finding a viewer by Twitch login (their own page has their looks and
 * history); codes that give looks when redeemed (shown once, as vault
 * keys, or as prize links for a Twitch login); and giving looks to
 * everybody who fits some criteria now. Free looks are not offered to
 * give, since everybody has them. Login fields suggest as they are typed.
 *
 * @var list<string> $games @var string $game @var string $tab
 * @var array<string, array<string, array>> $looks kind => id => item @var array<string, array<string, true>> $free
 * @var array<string, string> $tied heroes that bring a finale of their own => that finale (never given on its own)
 * @var array<string, array> $settings @var array<string, string> $texts @var string $login
 * @var list<array> $scheduled the game's gifts set for a moment ahead (LookGifts::scheduled)
 * @var list<array> $codes @var ?list<string> $created @var ?array{login: string, links: list<array{item: string, link: string}>} $links
 */
$kinds   = ['hero' => __('ui.cosmetics.kind_hero'), 'effect' => __('ui.cosmetics.kind_effect'), 'finale' => __('ui.cosmetics.kind_finale'), 'scene' => __('ui.cosmetics.kind_scene')];
$nameOf  = static fn (string $kind, string $id): string => isset($looks[$kind][$id]) ? ($texts[$looks[$kind][$id]['name']] ?? $id) : $id;
$preview = static fn (array $item): ?string => $item['preview'] !== null ? url('/games/' . $game . '/' . $item['preview']) : null;
$skip = static fn (string $kind, string $id): bool => isset($free[$kind][$id]) || ($kind === 'finale' && in_array($id, $tied, true));
$itemPicker = static function (string $name) use ($looks, $kinds, $nameOf, $preview, $skip): string {
    ob_start(); ?>
    <div class="cos-pick">
        <?php foreach ($looks as $kind => $items): if (array_filter(array_keys($items), static fn ($id): bool => !$skip($kind, (string) $id)) === []) { continue; } ?>
            <fieldset>
                <legend><?= e($kinds[$kind]) ?></legend>
                <?php foreach ($items as $id => $item): if ($skip($kind, (string) $id)) { continue; } ?>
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
    'everybody' => __('ui.cosmetics.tab_everybody'),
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
                            <?php elseif ($kind === 'finale' && in_array($id, $tied, true)): ?>
                                <span class="badge"><?= e(sprintf(__('ui.cosmetics.comes_with'), implode(', ', array_map(static fn ($h): string => $nameOf('hero', (string) $h), array_keys($tied, $id, true))))) ?></span>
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
            <input type="search" name="u" value="<?= e($login) ?>" placeholder="twitch_login" autocomplete="off" data-lookup="viewer"></label>
        <button type="submit" class="btn"><?= e(__('ui.action.search')) ?></button>
    </form>
    <p class="muted small"><?= e(__('ui.cosmetics.viewer_page_help')) ?></p>

    <?php if ($login !== ''): ?>
        <p class="empty"><?= e(__('ui.cosmetics.viewer_not_found')) ?></p>
    <?php endif; ?>
</div>

<div data-tab-panel="codes"<?= $tab === 'codes' ? '' : ' hidden' ?>>
    <?php if ($links !== null): ?>
        <section class="card cos-created">
            <h2><?= e(sprintf(__('ui.cosmetics.prizes_made_for'), count($links['links']), '@' . $links['login'])) ?></h2>
            <p class="muted small"><?= e(__('ui.cosmetics.prizes_help')) ?></p>
            <ul class="cos-links">
                <?php foreach ($links['links'] as $i => $l): [$k, $lid] = array_pad(explode(':', (string) $l['item'], 2), 2, ''); ?>
                    <li><strong><?= e($nameOf($k, $lid)) ?></strong>
                        <input type="text" readonly value="<?= e((string) $l['link']) ?>" id="cos-link-<?= (int) $i ?>">
                        <button type="button" class="btn small" data-copy="#cos-link-<?= (int) $i ?>"><?= e(__('ui.action.copy_link')) ?></button></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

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
        <?= $itemPicker('items') ?>
        <fieldset class="cos-deliver">
            <label><input type="radio" name="deliver" value="show" checked> <?= e(__('ui.cosmetics.deliver_show')) ?></label>
            <label><input type="radio" name="deliver" value="vault"> <?= e(__('ui.cosmetics.deliver_vault')) ?></label>
            <label><input type="radio" name="deliver" value="prize"> <?= e(__('ui.cosmetics.deliver_prize')) ?>
                <input type="text" name="login" maxlength="60" placeholder="twitch_login" autocomplete="off" data-lookup="viewer" aria-label="<?= e(__('ui.cosmetics.viewer_login')) ?>"></label>
            <label class="cos-account"><span><?= e(__('ui.cosmetics.deliver_account')) ?></span>
                <input type="text" name="account" value="streamorg" maxlength="60" autocomplete="off" data-lookup="account"></label>
            <label class="cos-account"><span><?= e(__('ui.cosmetics.claim_days')) ?></span>
                <input type="number" name="claim_days" value="30" min="1" max="365"></label>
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

<div data-tab-panel="everybody"<?= $tab === 'everybody' ? '' : ' hidden' ?>>
    <form class="card" method="post" action="<?= e(url('/admin/cosmetics/bulk')) ?>" data-audience-form>
        <?= Csrf::field() ?>
        <input type="hidden" name="game" value="<?= e($game) ?>">
        <h2><?= e(__('ui.cosmetics.everybody_title')) ?></h2>
        <p class="muted small"><?= e(__('ui.cosmetics.everybody_help')) ?></p>
        <?= $itemPicker('items') ?>
        <fieldset class="cos-criteria">
            <legend><?= e(__('ui.cosmetics.criteria')) ?></legend>
            <?php foreach (LookGifts::CRITERIA as $c): ?>
                <label><input type="checkbox" name="criteria[]" value="<?= e($c) ?>"<?= $c === 'subscriber' ? ' data-audience-sub' : '' ?>> <?= e(__('ui.cosmetics.criterion_' . $c)) ?></label>
            <?php endforeach; ?>
            <label class="cos-account" data-audience-channel hidden><span><?= e(__('ui.cosmetics.channel')) ?></span>
                <input type="text" name="channel" maxlength="60" autocomplete="off" data-lookup="channel" placeholder="<?= e(__('ui.cosmetics.channel_placeholder')) ?>"></label>
            <div class="cos-match">
                <label><input type="radio" name="match" value="all" checked> <?= e(__('ui.cosmetics.match_all')) ?></label>
                <label><input type="radio" name="match" value="any"> <?= e(__('ui.cosmetics.match_any')) ?></label>
            </div>
        </fieldset>
        <label class="cos-release">
            <span><?= e(__('ui.cosmetics.release_at')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
            <input type="datetime-local" name="release_at" data-release-at min="<?= e(date('Y-m-d\TH:i', time() + 60)) ?>">
            <small class="muted"><?= e(sprintf(__('ui.cosmetics.release_help'), date_default_timezone_get())) ?></small>
        </label>
        <p class="cos-audience" data-audience-result hidden></p>
        <div class="card-actions">
            <button type="button" class="btn" data-audience-check><?= e(__('ui.cosmetics.audience_check')) ?></button>
            <button type="submit" class="btn primary" data-audience-give data-confirm="<?= e(__('ui.cosmetics.bulk_confirm')) ?>" data-confirm-template="<?= e(__('ui.cosmetics.bulk_confirm_count')) ?>" data-now="<?= e(__('ui.cosmetics.bulk_give')) ?>" data-later="<?= e(__('ui.cosmetics.bulk_schedule')) ?>"><?= e(__('ui.cosmetics.bulk_give')) ?></button>
        </div>
    </form>

    <?php if ($scheduled !== []): ?>
        <section class="card">
            <h2><?= e(__('ui.cosmetics.scheduled_title')) ?></h2>
            <p class="muted small"><?= e(__('ui.cosmetics.scheduled_help')) ?></p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr>
                        <th><?= e(__('ui.cosmetics.release_at')) ?></th>
                        <th><?= e(__('ui.cosmetics.scheduled_looks')) ?></th>
                        <th><?= e(__('ui.cosmetics.criteria')) ?></th>
                        <th><?= e(__('ui.field.status')) ?></th>
                        <th></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($scheduled as $s): $waiting = $s['done_at'] === null && $s['cancelled_at'] === null; ?>
                        <tr>
                            <td><?= e(fmt_datetime((string) $s['release_at'])) ?></td>
                            <td><?= e(implode(', ', array_map(static function (string $item) use ($looks, $texts): string { [$kind, $id] = array_pad(explode(':', $item, 2), 2, ''); return isset($looks[$kind][$id]) ? ($texts[$looks[$kind][$id]['name']] ?? $id) : $id; }, $s['items']))) ?></td>
                            <td class="muted small"><?= e((string) $s['describe']) ?></td>
                            <td>
                                <?php if ($waiting): ?>
                                    <span class="badge warn"><?= e(__('ui.cosmetics.scheduled_waiting')) ?></span>
                                <?php elseif ($s['cancelled_at'] !== null): ?>
                                    <span class="badge"><?= e(__('ui.cosmetics.scheduled_cancelled')) ?></span>
                                <?php elseif ($s['error'] !== null): ?>
                                    <span class="badge danger" title="<?= e((string) $s['error']) ?>"><?= e(__('ui.cosmetics.scheduled_error')) ?></span>
                                <?php else: ?>
                                    <span class="badge ok"><?= e(sprintf(__('ui.cosmetics.scheduled_done'), (int) $s['people'], (int) $s['given'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <?php if ($waiting): ?>
                                    <form method="post" action="<?= e(url('/admin/cosmetics/schedule/cancel')) ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                        <input type="hidden" name="game" value="<?= e($game) ?>">
                                        <button type="submit" class="btn small ghost" data-confirm="<?= e(__('ui.cosmetics.schedule_cancel_confirm')) ?>"><?= e(__('ui.action.cancel')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>
