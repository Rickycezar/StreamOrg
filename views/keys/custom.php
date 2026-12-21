<?php
/**
 * The vault's "Custom prizes" tab: the streamer's own prizes (a secret to
 * reveal, instructions, or a question), where each stands, and the
 * templates to make them again. One form (keys/_custom_prize_form) serves
 * new prizes, edits and templates; a prize can join an open giveaway here,
 * or be made straight from a giveaway's page.
 *
 * @var list<array> $prizes CustomPrizes::forUser() @var list<array> $templates
 * @var list<array{id:int, title:string}> $giveaways open giveaways
 * @var string $kind @var array{games:int, looks:int, custom:int} $kinds @var bool $vaultLocked
 */
$C = static fn (string $key): string => __('ui.custom_prize.' . $key);
$look = static fn (array $row): string => View::partial('keys/_custom_look', ['image' => CustomPrizes::imageUrl($row['image_path'], $row['image_updated_at']), 'icon' => $row['icon']]);
$fill = static fn (array $row, bool $template = false): string => json_encode([
    'id' => (int) $row['id'], 'title' => $row['title'], 'description' => (string) $row['description'], 'kind' => $row['kind'],
    'icon' => $row['image_path'] !== null ? '' : CustomPrizes::iconOf($row['icon']),
    'image' => CustomPrizes::imageUrl($row['image_path'], $row['image_updated_at']), 'template' => $template ? '1' : '0', 'edit' => true,
], JSON_UNESCAPED_UNICODE);
?>
<div class="page-head">
    <h1><?= e(__('ui.nav.vault')) ?></h1>
    <?php require dirname(__DIR__) . '/partials/vault_security_link.php'; ?>
</div>

<?php if ($vaultLocked): ?>
    <?php $back = '/keys?kind=custom'; require dirname(__DIR__) . '/partials/vault_unlock.php'; ?>
<?php endif; ?>

<?php require __DIR__ . '/_kinds.php'; ?>

<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.vault_kind_custom')) ?> (<?= count($prizes) ?>)</h2>
        <div class="card-actions">
            <button type="button" class="btn primary" data-modal-form="#custom-prize" data-cp-fill="{}" data-modal-title="<?= e($C('new')) ?>">+ <?= e($C('new')) ?></button>
        </div>
    </div>
    <p class="muted small"><?= e($C('intro')) ?></p>

    <?php if ($prizes === []): ?>
        <p class="muted"><?= e($C('none')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="cp-table">
                <thead>
                    <tr>
                        <th><?= e($C('prize')) ?></th>
                        <th><?= e($C('kind')) ?></th>
                        <th><?= e(__('ui.field.status')) ?></th>
                        <th class="rowactions"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prizes as $p): ?>
                        <tr>
                            <td data-card-title>
                                <div class="cp-row">
                                    <?= $look($p) ?>
                                    <span>
                                        <strong><?= e($p['title']) ?></strong>
                                        <?php if ($p['description'] !== null && $p['description'] !== ''): ?>
                                            <small class="muted block"><?= e($p['description']) ?></small>
                                        <?php endif; ?>
                                        <small class="cp-text" data-cp-text-out hidden></small>
                                    </span>
                                </div>
                            </td>
                            <td data-label="<?= e($C('kind')) ?>"><span class="badge early"><?= e($C('kind_' . $p['kind'])) ?></span></td>
                            <td data-label="<?= e(__('ui.field.status')) ?>">
                                <?php if ($p['state'] === 'given'): ?>
                                    <span class="badge ok"><?= e($p['winner_login'] !== null ? sprintf($C('state_given'), '@' . $p['winner_login']) : $C('state_given_gone')) ?></span>
                                    <?php if ($p['kind'] === 'answer'): ?>
                                        <small class="muted block"><?= e($p['answered_at'] !== null ? $C('answer_in') : $C('answer_waiting')) ?></small>
                                    <?php endif; ?>
                                <?php elseif ($p['state'] === 'waiting'): ?>
                                    <span class="badge warn"><?= e(sprintf($C('state_waiting'), '@' . (string) $p['winner_login'])) ?></span>
                                <?php elseif ($p['state'] === 'in_giveaway'): ?>
                                    <span class="badge muted"><?= e(sprintf(__('ui.label.in_giveaway'), (string) $p['giveaway_title'])) ?></span>
                                <?php else: ?>
                                    <span class="badge"><?= e($C('state_available')) ?></span>
                                <?php endif; ?>
                                <?php if ($p['giveaway_id'] !== null && !$p['is_direct']): ?>
                                    <a class="small block" href="<?= e(url('/giveaways/show?id=' . (int) $p['giveaway_id'])) ?>"><?= e($C('open_giveaway')) ?></a>
                                <?php endif; ?>
                            </td>
                            <td class="rowactions">
                                <button type="button" class="btn small" data-cp-text="<?= (int) $p['id'] ?>" title="<?= e($C('show_text')) ?>"><?= icon_label('eye', $C('show_text')) ?></button>
                                <?php if ($p['state'] !== 'given'): ?>
                                    <button type="button" class="btn small" data-modal-form="#custom-prize" data-cp-fill="<?= e($fill($p)) ?>" data-modal-title="<?= e($C('edit')) ?>"><?= icon_label('edit', __('ui.action.edit')) ?></button>
                                <?php endif; ?>
                                <?php if ($p['state'] === 'available' && $giveaways !== []): ?>
                                    <button type="button" class="btn small" data-modal-form="#cp-add" data-fill="<?= e(json_encode(['fields' => ['custom[]' => (int) $p['id']], 'text' => ['[data-cp-add-name]' => $p['title']]], JSON_UNESCAPED_UNICODE)) ?>"
                                            data-modal-title="<?= e($C('add_to_giveaway')) ?>"><?= icon_label('gift', $C('add_to_giveaway')) ?></button>
                                <?php endif; ?>
                                <?php if ($p['state'] === 'available'): ?>
                                    <form method="post" action="<?= e(url('/keys/custom/delete')) ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn small danger-btn" data-confirm="<?= e($C('delete_confirm')) ?>" title="<?= e(__('ui.action.delete')) ?>"><?= icon_label('trash', __('ui.action.delete')) ?></button>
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

<section class="card">
    <div class="card-head">
        <h2><?= e($C('templates')) ?> (<?= count($templates) ?>)</h2>
        <div class="card-actions">
            <button type="button" class="btn" data-modal-form="#custom-prize" data-cp-fill="<?= e(json_encode(['template' => '1'])) ?>" data-modal-title="<?= e($C('new_template')) ?>">+ <?= e($C('new_template')) ?></button>
        </div>
    </div>
    <p class="muted small"><?= e($C('templates_intro')) ?></p>
    <?php if ($templates !== []): ?>
        <div class="cp-templates">
            <?php foreach ($templates as $t): ?>
                <div class="cp-template">
                    <?= $look($t) ?>
                    <span class="cp-template-text">
                        <strong><?= e($t['title']) ?></strong>
                        <small class="muted"><?= e($C('kind_' . $t['kind'])) ?></small>
                    </span>
                    <span class="cp-template-actions icon-actions">
                        <button type="button" class="btn small primary" data-modal-form="#custom-prize" data-modal-title="<?= e($C('new')) ?>"
                                data-cp-fill="<?= e(json_encode([
                                    'from_template' => (int) $t['id'], 'title' => $t['title'], 'description' => (string) $t['description'], 'kind' => $t['kind'],
                                    'icon' => $t['image_path'] !== null ? '' : CustomPrizes::iconOf($t['icon']),
                                    'image' => CustomPrizes::imageUrl($t['image_path'], $t['image_updated_at']),
                                    'payload' => (string) CustomPrizes::templateText((int) Auth::id(), $t),
                                ], JSON_UNESCAPED_UNICODE)) ?>"><?= e($C('use_template')) ?></button>
                        <button type="button" class="btn small" data-modal-form="#custom-prize" data-cp-fill="<?= e($fill($t, true)) ?>" data-modal-title="<?= e($C('edit_template')) ?>"><?= icon_label('edit', __('ui.action.edit')) ?></button>
                        <form method="post" action="<?= e(url('/keys/custom/delete')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                            <button type="submit" class="btn small danger-btn" data-confirm="<?= e($C('delete_template_confirm')) ?>"><?= icon_label('trash', __('ui.action.delete')) ?></button>
                        </form>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?= View::partial('keys/_custom_prize_form', ['templates' => $templates, 'giveawayId' => null]) ?>

<?php if ($giveaways !== []): ?>
    <form id="cp-add" class="subform hidden" method="post" action="<?= e(url('/giveaways/prizes')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="custom[]" value="">
        <p><strong data-cp-add-name></strong></p>
        <label>
            <span><?= e($C('which_giveaway')) ?></span>
            <select name="id" required>
                <?php foreach ($giveaways as $g): ?>
                    <option value="<?= (int) $g['id'] ?>"><?= e($g['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="card-actions">
            <button type="submit" class="btn primary"><?= e($C('add_to_giveaway')) ?></button>
            <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
        </div>
    </form>
<?php endif; ?>
