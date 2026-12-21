<?php
/** @var array $keys @var array $counts @var array $filters @var array $statuses @var array $listStatuses
 *  @var array $platforms @var array $sources @var int $transfersWaiting
 *  @var bool $vaultLocked @var list<array> $giftable @var bool $twitchReady
 *  @var array<int, array> $cosmetic Cosmetics::keyStates() of the cosmetic keys listed
 *  @var string $kind games or looks: game keys and StreamOrg look keys are listed apart @var array{games:int, looks:int} $kinds */
$kindQuery = $kind === 'looks' ? '&kind=looks' : '';
$activatable = static fn (array $key): bool => Giveaways::redeemStore($key['game_platform_code']) !== null && $key['game_platform_code'] !== 'streamorg'
    && in_array($key['status'], ['available', 'reserved', 'for_giveaway'], true)
    && !$key['prize_id'] && !$key['is_placeholder'] && !$key['transfer_item_id'] && $key['cosmetic_code_id'] === null;
$sendable = static fn (array $key): bool => in_array($key['status'], KeyTransfers::SENDABLE, true) && !$key['prize_id'] && !$key['is_placeholder'] && !$key['transfer_item_id'];
?>
<div class="page-head">
    <h1><?= e(__('ui.nav.vault')) ?></h1>
    <?php require dirname(__DIR__) . '/partials/vault_security_link.php'; ?>
    <?php $helpPage = 'keys'; require dirname(__DIR__) . '/partials/help_link.php'; ?>
</div>

<?php if ($vaultLocked): ?>
    <?php $back = '/keys'; require dirname(__DIR__) . '/partials/vault_unlock.php'; ?>
<?php endif; ?>

<?php if ($transfersWaiting > 0): ?>
    <div class="card transfer-waiting">
        <p><?= e(sprintf(__('ui.transfer.waiting_banner'), $transfersWaiting)) ?></p>
        <a class="btn small primary" href="<?= e(url('/keys/transfers')) ?>"><?= e(__('ui.transfer.waiting_open')) ?></a>
    </div>
<?php endif; ?>

<?php if ($kinds['looks'] > 0 || $kind === 'looks'): ?>
<nav class="segmented vault-kinds" aria-label="<?= e(__('ui.label.vault_kind')) ?>">
    <a href="<?= e(url('/keys?status[]=available')) ?>" class="<?= $kind === 'games' ? 'active' : '' ?>"<?= $kind === 'games' ? ' aria-current="page"' : '' ?>><?= e(__('ui.label.vault_kind_games')) ?> <small class="muted">(<?= (int) $kinds['games'] ?>)</small></a>
    <a href="<?= e(url('/keys?kind=looks&all=1')) ?>" class="<?= $kind === 'looks' ? 'active' : '' ?>"<?= $kind === 'looks' ? ' aria-current="page"' : '' ?>><?= e(__('ui.label.vault_kind_looks')) ?> <small class="muted">(<?= (int) $kinds['looks'] ?>)</small></a>
</nav>
<?php endif; ?>

<section class="tiles compact">
    <?php foreach ($listStatuses as $status): ?>
        <a class="tile <?= $filters['status'] === [$status] ? 'active' : '' ?>"
           href="<?= e(url('/keys?status=' . $status . $kindQuery)) ?>">
            <span class="tile-value"><?= (int) ($counts[$status] ?? 0) ?></span>
            <span class="tile-label"><?= e(code_label('key_status', $status)) ?></span>
        </a>
    <?php endforeach; ?>
</section>

<?php $filterActive = array_filter($filters, static fn ($v): bool => $v !== '' && $v !== []) !== []; ?>
<form class="card filters" method="get" action="<?= e(url('/keys')) ?>" data-filters>
    <?php if ($kind === 'looks'): ?><input type="hidden" name="kind" value="looks"><?php endif; ?>
    <?= View::partial('partials/filter_search', ['value' => $filters['q'], 'placeholder' => __('ui.label.search_games')]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'status', 'label' => __('ui.field.status'), 'selected' => $filters['status'],
        'options' => array_combine($listStatuses, array_map(static fn ($s) => code_label('key_status', $s), $listStatuses)),
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'key_type', 'label' => __('ui.field.key_type'), 'selected' => $filters['key_type'],
        'options' => array_combine(KeysController::KEY_TYPES, array_map(static fn (string $t): string => code_label('key_type', $t), KeysController::KEY_TYPES)),
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'content_type', 'label' => __('ui.field.content_type'), 'selected' => $filters['content_type'],
        'options' => ['game' => code_label('content_type', 'game'), 'dlc' => code_label('content_type', 'dlc')],
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'platform', 'label' => __('ui.field.platform'), 'selected' => $filters['platform'],
        'options' => array_combine(array_column($platforms, 'code'), array_map(static fn ($p) => code_label('game_platform', $p['code']), $platforms)),
    ]) ?>
    <?= View::partial('partials/filter_select', [
        'name' => 'source', 'label' => __('ui.field.source'), 'selected' => $filters['source'],
        'options' => array_combine($sources, array_map(static fn ($s) => code_label('key_platform', $s), $sources)),
    ]) ?>
    <?= View::partial('partials/filter_actions', ['clear' => '/keys?all=1' . $kindQuery, 'active' => $filterActive]) ?>
</form>

<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.keys_shown')) ?> (<?= count($keys) ?>)</h2>
        <div class="card-actions">
            <a class="btn" href="<?= e(url('/keys/bundles')) ?>"><?= e(__('ui.nav.key_bundles')) ?></a>
            <a class="btn" href="<?= e(url('/keys/batch')) ?>"><?= e(__('ui.batch.open')) ?></a>
            <button type="button" class="btn primary" data-new data-modal-form="#add-key"
                    data-modal-title="<?= e(__('ui.action.add_key')) ?>"><?= e(__('ui.action.add_key')) ?></button>
        </div>
    </div>

    <form id="add-key" class="subform hidden" method="post" action="<?= e(url('/keys')) ?>" autocomplete="off">
        <?= Csrf::field() ?>
        <div class="grid">
            <label>
                <span><?= e(__('ui.field.game')) ?></span>
                <select name="game_id" id="key-game" required data-picker="games">
                    <option value=""></option>
                </select>
            </label>

            <label>
                <span><?= e(__('ui.field.platform')) ?></span>
                <select name="game_platform" required>
                    <?php foreach ($platforms as $platform): ?>
                        <option value="<?= e($platform['code']) ?>" <?= $platform['code'] === 'pc_steam' ? 'selected' : '' ?>>
                            <?= e(code_label('game_platform', $platform['code'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                <span><?= e(__('ui.field.source')) ?></span>
                <select name="key_platform" required>
                    <?php foreach ($sources as $source): ?>
                        <option value="<?= e($source) ?>"><?= e(code_label('key_platform', $source)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                <span><?= e(__('ui.field.key_type')) ?></span>
                <select name="key_type">
                    <?php foreach (KeysController::KEY_TYPES as $type): ?>
                        <option value="<?= e($type) ?>"><?= e(code_label('key_type', $type)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                <span><?= e(__('ui.field.content_type')) ?></span>
                <select name="content_type">
                    <?php foreach (['game', 'dlc'] as $type): ?>
                        <option value="<?= e($type) ?>"><?= e(code_label('content_type', $type)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                <span><?= e(__('ui.field.status')) ?></span>
                <select name="status">
                    <?php foreach ($statuses as $status): ?>
                        <option value="<?= e($status) ?>"><?= e(code_label('key_status', $status)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="grid">
            <label>
                <span><?= e(__('ui.field.redeem_by')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                <input type="datetime-local" name="expires_at">
            </label>
        </div>

        <label>
            <span><?= e(__('ui.field.key_codes')) ?></span>
            <textarea name="key_code" rows="4" required class="key-area"
                      autocomplete="off" spellcheck="false"
                      placeholder="<?= e(__('ui.label.one_per_line')) ?>"></textarea>
        </label>

        <div class="grid">
            <label>
                <span><?= e(__('ui.field.region')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                <input type="text" name="region" maxlength="50">
            </label>
            <label class="grow">
                <span><?= e(__('ui.field.notes')) ?></span>
                <input type="text" name="notes">
            </label>
        </div>

        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
    </form>

    <?php if ($keys === []): ?>
        <p class="empty"><?= e(__('ui.message.empty_list')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
        <table data-sortable class="keys" data-table="keys">
            <thead>
            <tr>
                <th class="col-actions"><span class="visually-hidden"><?= e(__('ui.label.actions')) ?></span></th>
                <th data-col="game"><?= e(__('ui.field.game')) ?></th>
                <th data-col="platform"><?= e(__('ui.field.platform')) ?></th>
                <th data-col="source"><?= e(__('ui.field.source')) ?></th>
                <th data-col="key_type"><?= e(__('ui.field.key_type')) ?></th>
                <th data-col="content_type"><?= e(__('ui.field.content_type')) ?></th>
                <th data-col="redeem_by"><?= e(__('ui.field.redeem_by')) ?></th>
                <th data-col="status"><?= e(__('ui.field.status')) ?></th>
                <th data-col="winner"><?= e(__('ui.field.winner')) ?></th>
                <th data-col="received_from"><?= e(__('ui.transfer.col_received_from')) ?></th>
                <th data-col="added"><?= e(__('ui.field.added_at')) ?></th>
                <th data-col="key_code" data-nosort><?= e(__('ui.field.key_code')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($keys as $key): ?>
                <tr data-key-id="<?= (int) $key['id'] ?>"<?= row_art($key['cover_path'], $key['cover_version']) ?>>
                    <td class="rowactions">
                        <button type="button" class="btn small key-detail" data-id="<?= (int) $key['id'] ?>">
                            <?= icon_label('eye', __('ui.action.details')) ?>
                        </button>
                        <?php if ($twitchReady && in_array($key['status'], Giveaways::GIFTABLE, true) && !$key['prize_id'] && !$key['is_placeholder'] && !$key['transfer_item_id']): ?>
                            <button type="button" class="btn small" data-modal-form="#give-key" data-give-key="<?= (int) $key['id'] ?>"
                                    data-modal-title="<?= e(__('ui.action.give_key')) ?>"><?= icon_label('gift', __('ui.action.give')) ?></button>
                        <?php endif; ?>
                        <?php if ($activatable($key)): $store = (string) Giveaways::redeemStore($key['game_platform_code']); ?>
                            <button type="button" class="btn small key-activate" data-id="<?= (int) $key['id'] ?>" data-store="<?= e($store) ?>"
                                    data-redeem="<?= e((string) Giveaways::redeemUrl($key['game_platform_code'], '{code}')) ?>"<?= $key['code_seen'] ? '' : ' data-sealed' ?>><?= icon_label('key', sprintf(__('ui.viewer.activate_on'), $store)) ?></button>
                        <?php endif; ?>
                        <?php if ($sendable($key)): ?>
                            <a class="btn small" href="<?= e(url('/keys/transfers?key[]=' . (int) $key['id'] . '#send')) ?>"><?= icon_label('send', __('ui.transfer.send_one')) ?></a>
                        <?php endif; ?>
                        <?php if ($key['status'] !== 'transferred' && !$key['transfer_item_id']): ?>
                            <button type="button" class="btn small" data-modal-form="#edit-key-<?= (int) $key['id'] ?>"
                                    data-modal-title="<?= e($key['game_title']) ?>">
                                <?= icon_label('edit', __('ui.action.edit')) ?>
                            </button>
                        <?php endif; ?>
                    </td>
                    <td data-card-title data-col="game" data-label="<?= e(__('ui.field.game')) ?>">
                        <img class="card-cover" loading="lazy" alt=""
                             src="<?= e($key['cover_path'] ? GameImages::publicUrl($key['cover_path'], (string) $key['cover_version']) : url('/assets/game-missing.svg')) ?>">
                        <?= game_name($key['game_title']) ?>
                        <?php if ($key['bundle_id']): [$bundleTitle, $bundleSize] = explode('|', (string) $key['bundle_info']) + ['', '0']; ?>
                            <a class="badge bundle-badge" href="<?= e(url('/keys/bundles#bundle-' . (int) $key['bundle_id'])) ?>"
                               title="<?= e(sprintf(__('ui.bundle.in_bundle'), $bundleTitle !== '' ? $bundleTitle : sprintf(__('ui.key_pick.keys'), (int) $bundleSize))) ?>">📦 <?= e(__('ui.bundle.badge')) ?> · <?= (int) $bundleSize ?></a>
                        <?php endif; ?>
                        <?php if ($key['under_embargo']): ?>
                            <span class="badge danger"
                                  title="<?= e(sprintf(__('ui.label.under_embargo_until'), fmt_datetime($key['embargo_until']))) ?>">
                                <?= e(__('ui.label.embargoed_short')) ?> <?= e(fmt_date($key['embargo_until'])) ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($key['playable_early']): ?>
                            <span class="badge early" title="<?= e(__('ui.label.playable_early_hint')) ?>">
                                <?= e(__('ui.label.pre_release')) ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($key['notes'])): ?>
                            <small class="muted block"><?= e($key['notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td data-col="platform" data-label="<?= e(__('ui.field.platform')) ?>"><?= e(code_label('game_platform', $key['game_platform_code'])) ?></td>
                    <td data-col="source" data-label="<?= e(__('ui.field.source')) ?>"><?= e(code_label('key_platform', $key['key_platform_code'])) ?></td>
                    <td data-col="key_type" data-label="<?= e(__('ui.field.key_type')) ?>"><?= e(code_label('key_type', $key['key_type'])) ?></td>
                    <td data-col="content_type" data-label="<?= e(__('ui.field.content_type')) ?>"><?= e(code_label('content_type', $key['content_type'])) ?></td>
                    <td class="dates" data-col="redeem_by" data-sort="<?= e(sort_key($key['expires_at'] ?? null)) ?>" data-label="<?= e(__('ui.field.redeem_by')) ?>">
                        <?php if (!empty($key['expires_at'])): ?>
                            <small class="muted" title="<?= e(__('ui.label.redeem_by_hint')) ?>">
                                <?= e(__('ui.label.redeem_by')) ?> <?= e(fmt_date($key['expires_at'])) ?>
                            </small>
                            <?php if (in_array($key['status'], ['available', 'for_giveaway', 'reserved'], true) && ($soon = expiry_warning($key['expires_at'])) !== null): ?>
                                <span class="badge warn key-expiry"><?= e($soon) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-col="status" data-label="<?= e(__('ui.field.status')) ?>">
                        <?php if ($key['status'] === 'transferred'): ?>
                            <span class="badge transfer-accepted"><?= e(code_label('key_status', 'transferred')) ?></span>
                            <?php if ($key['transferred_to']): ?><small class="muted block"><?= e(sprintf(__('ui.transfer.to_handle'), '@' . $key['transferred_to'])) ?></small><?php endif; ?>
                        <?php elseif ($key['transfer_item_id']): ?>
                            <span class="badge transfer-pending"><?= e(__('ui.transfer.on_the_way')) ?></span>
                            <small class="muted block"><?= e(sprintf(__('ui.transfer.to_handle'), '@' . $key['sending_to'])) ?></small>
                        <?php elseif (($spent = $cosmetic[(int) $key['id']] ?? null) !== null && ($spent['redeemed'] || $spent['disabled'])): ?>
                            <span class="badge <?= $spent['redeemed'] ? 'ok' : 'muted' ?>"><?= e(__($spent['redeemed'] ? 'ui.cosmetics.key_redeemed' : 'ui.cosmetics.disabled')) ?></span>
                            <?php if ($spent['redeemed'] && $spent['by'] && Auth::isAdmin()): ?><small class="muted block"><?= e(sprintf(__('ui.cosmetics.redeemed_by'), '@' . $spent['by'], fmt_date($spent['at']))) ?></small><?php endif; ?>
                        <?php else: ?>
                        <select class="status-select status-<?= e($key['status']) ?>" data-id="<?= (int) $key['id'] ?>"
                                <?= $key['under_embargo'] ? 'data-embargo="' . e(fmt_datetime($key['embargo_until'])) . '" data-game="' . e($key['game_title']) . '"' : '' ?>>
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= $key['status'] === $status ? 'selected' : '' ?>>
                                    <?= e(code_label('key_status', $status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($key['cosmetic_code_id'] !== null && in_array($key['status'], ['available', 'for_giveaway'], true) && !$key['prize_id'] && !$key['bundle_id']): ?>
                            <a class="btn small key-use" href="<?= e(url('/me/game/redeem?key=' . (int) $key['id'])) ?>"><?= e(__('ui.cosmetics.use')) ?></a>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td data-col="winner" data-label="<?= e(__('ui.field.winner')) ?>">
                        <?php if ($key['winner_login']): ?>
                            <a href="https://twitch.tv/<?= e(rawurlencode((string) $key['winner_login'])) ?>" target="_blank" rel="noopener noreferrer"><?= e((string) $key['winner_name']) ?></a>
                            <small class="muted block"><?= e($key['winner_claimed_at'] ? sprintf(__('ui.label.winner_claimed_on'), fmt_date($key['winner_claimed_at'])) : __('ui.label.winner_waiting')) ?><?= $key['is_direct'] ? ' · ' . e(__('ui.label.direct_gift')) : '' ?></small>
                        <?php elseif ($key['prize_id']): ?>
                            <small class="muted"><?= e(sprintf(__('ui.label.in_giveaway'), $key['giveaway_title'])) ?></small>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-col="received_from" data-label="<?= e(__('ui.transfer.col_received_from')) ?>" data-sort="<?= e($key['origin'] === 'own' ? '' : sort_key($key['received_at'])) ?>">
                        <?php if ($key['origin'] === 'transfer'): ?>
                            <strong>@<?= e((string) $key['received_from']) ?></strong>
                            <small class="muted block"><?= e(fmt_date($key['received_at'])) ?></small>
                        <?php elseif ($key['origin'] === 'prize'): ?>
                            <strong><?= $key['received_from'] !== null ? '@' . e((string) $key['received_from']) : e(__('ui.transfer.from_prize')) ?></strong>
                            <small class="muted block"><?= e(__('ui.transfer.from_prize')) ?> · <?= e(fmt_date($key['received_at'])) ?></small>
                        <?php elseif ($key['origin'] === 'streamorg'): ?>
                            <strong>StreamOrg</strong>
                            <small class="muted block"><?= e(fmt_date($key['received_at'])) ?></small>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="dates" data-col="added" data-label="<?= e(__('ui.field.added_at')) ?>" data-sort="<?= e(sort_key($key['created_at'])) ?>"
                        title="<?= e(fmt_datetime($key['created_at'])) ?>"><?= e(fmt_date($key['created_at'])) ?></td>
                    <td class="keycell" data-col="key_code" data-label="<?= e(__('ui.field.key_code')) ?>">
                        <?php if ($key['status'] === 'transferred'): ?>
                            <span class="keystate muted"><?= e(__('ui.transfer.code_gone')) ?></span>
                        <?php elseif ($key['transfer_item_id']): ?>
                            <span class="keystate"><span class="badge transfer-pending">🔒 <?= e(__('ui.transfer.locked_in_transfer')) ?></span></span>
                        <?php elseif (isset($cosmetic[(int) $key['id']]) && ($cosmetic[(int) $key['id']]['redeemed'] || $cosmetic[(int) $key['id']]['disabled'])): ?>
                            <span class="keystate muted"><?= e(__('ui.cosmetics.code_record')) ?></span>
                        <?php elseif ($key['cosmetic_code_id'] !== null): ?>
                            <span class="keystate" title="<?= e(__('ui.cosmetics.key_sealed')) ?>"><span class="badge ok">🔒 <?= e(__('ui.cosmetics.sealed_badge')) ?></span></span>
                        <?php else: ?>
                        <?php if (!$key['code_seen']): ?>
                            <span class="keystate keyseal">
                                <span class="badge ok" title="<?= e(__('ui.transfer.sealed_hint')) ?>">🔒 <?= e(__('ui.transfer.sealed')) ?></span>
                                <button type="button" class="btn small key-unseal" data-id="<?= (int) $key['id'] ?>"><?= e(__('ui.transfer.reveal')) ?></button>
                            </span>
                        <?php endif; ?>
                        <div class="keyfield"<?= $key['code_seen'] ? '' : ' hidden' ?>>
                            <input type="text" class="key-field masked" readonly
                                   <?= $key['code_seen'] ? '' : 'data-sealed ' ?>data-id="<?= (int) $key['id'] ?>"
                                   autocomplete="off" spellcheck="false"
                                   placeholder="••••••••••••">
                            <button type="button" class="btn small key-load" data-id="<?= (int) $key['id'] ?>"
                                    title="<?= e(__('ui.action.load_key')) ?>"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.4 12a8.4 8.4 0 1 1-2.5-5.9"/><path d="M20.4 3.6v5h-5"/></svg></button>
                            <button type="button" class="btn small key-peek"
                                    title="<?= e(__('ui.action.peek_hint')) ?>"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.6 12S5.4 5.2 12 5.2 22.4 12 22.4 12 18.6 18.8 12 18.8 1.6 12 1.6 12Z"/><circle cx="12" cy="12" r="3.1"/></svg></button>
                            <button type="button" class="btn small key-copy"
                                    title="<?= e(__('ui.action.copy')) ?>"><svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11.5" height="11.5" rx="2.2"/><path d="M5.5 15.5A2 2 0 0 1 3.5 13.5v-8a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2"/></svg></button>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr id="edit-key-<?= (int) $key['id'] ?>" class="editrow hidden"
                    data-edit-url="<?= e(url('/keys/edit?id=' . (int) $key['id'])) ?>">
                    <td colspan="12"></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($twitchReady): ?>
    <?= View::partial('keys/_give_form', ['giftable' => $giftable]) ?>
<?php endif; ?>
