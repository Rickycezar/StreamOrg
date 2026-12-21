<?php
/**
 * The custom prize form, shared by the vault's "Custom prizes" tab (new
 * prize, edit, template) and a giveaway's page (a new prize added straight
 * to it). Rendered once per page and opened in the modal; the buttons that
 * open it fill it (data-cp-fill, read by app.js), never with the secret
 * itself. The kind chosen decides which label, example and help the text
 * shows (form[data-kind]); the preview shows the prize as winners see it.
 * On wide screens the words sit on the left and the picture and preview on
 * the right.
 *
 * @var list<array> $templates CustomPrizes::templates()
 * @var ?int $giveawayId set on a giveaway's page: the new prize joins it
 */
$giveawayId ??= null;
$kinds = CustomPrizes::KINDS;
$C = static fn (string $key): string => __('ui.custom_prize.' . $key);
?>
<form id="custom-prize" class="subform hidden custom-prize-form" method="post" enctype="multipart/form-data"
      action="<?= e(url('/keys/custom')) ?>" autocomplete="off" data-custom-prize data-kind="reveal">
    <?= Csrf::field() ?>
    <input type="hidden" name="id" value="">
    <input type="hidden" name="template" value="0">
    <input type="hidden" name="from_template" value="">
    <?php if ($giveawayId !== null): ?><input type="hidden" name="giveaway_id" value="<?= (int) $giveawayId ?>"><?php endif; ?>

    <?php if ($templates !== []): ?>
        <label class="cp-start" data-cp-new-only>
            <span><?= e($C('start_from')) ?></span>
            <select data-cp-template>
                <option value=""><?= e($C('start_blank')) ?></option>
                <?php foreach ($templates as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" data-cp-fill="<?= e(json_encode([
                        'from_template' => (int) $t['id'], 'title' => $t['title'], 'description' => (string) $t['description'], 'kind' => $t['kind'],
                        'icon' => $t['image_path'] !== null ? '' : CustomPrizes::iconOf($t['icon']),
                        'image' => CustomPrizes::imageUrl($t['image_path'], $t['image_updated_at']),
                        'payload' => (string) CustomPrizes::templateText((int) Auth::id(), $t),
                    ], JSON_UNESCAPED_UNICODE)) ?>"><?= e($t['title']) ?> · <?= e($C('kind_' . $t['kind'])) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>

    <fieldset class="cp-kinds">
        <legend><?= e($C('kind')) ?></legend>
        <?php foreach ($kinds as $i => $kind): ?>
            <label class="cp-kind">
                <input type="radio" name="kind" value="<?= e($kind) ?>"<?= $i === 0 ? ' checked' : '' ?>>
                <span><strong><?= e($C('kind_' . $kind)) ?></strong><small class="muted"><?= e($C('kind_' . $kind . '_hint')) ?></small></span>
            </label>
        <?php endforeach; ?>
    </fieldset>

    <div class="cp-main">
    <label>
        <span><?= e($C('name')) ?></span>
        <input type="text" name="title" required maxlength="<?= CustomPrizes::TITLE_MAX ?>" placeholder="<?= e($C('name_placeholder')) ?>" data-cp-title>
    </label>
    <label>
        <span><?= e($C('description')) ?> <small class="muted"><?= e($C('optional')) ?></small></span>
        <textarea name="description" rows="2" maxlength="<?= CustomPrizes::DESCRIPTION_MAX ?>" placeholder="<?= e($C('description_placeholder')) ?>" data-cp-description></textarea>
    </label>

    <label class="cp-payload">
        <?php foreach ($kinds as $kind): ?>
            <span data-for-kind="<?= e($kind) ?>"><?= e($C('payload_' . $kind)) ?></span>
        <?php endforeach; ?>
        <textarea name="payload" rows="3" maxlength="<?= CustomPrizes::PAYLOAD_MAX ?>" spellcheck="false" data-cp-payload
            <?php foreach ($kinds as $kind): ?> data-ph-<?= e($kind) ?>="<?= e($C('payload_' . $kind . '_placeholder')) ?>"<?php endforeach; ?>
            data-ph-keep="<?= e($C('payload_keep')) ?>"
            placeholder="<?= e($C('payload_reveal_placeholder')) ?>"></textarea>
        <?php foreach ($kinds as $kind): ?>
            <small class="muted" data-for-kind="<?= e($kind) ?>"><?= e($C('payload_' . $kind . '_help')) ?></small>
        <?php endforeach; ?>
    </label>

    </div>
    <div class="cp-side">
    <fieldset class="cp-looks">
        <legend><?= e($C('picture')) ?></legend>
        <div class="cp-icon-grid">
            <?php foreach (CustomPrizes::ICONS as $i => $icon): ?>
                <label class="cp-icon" title="<?= e($C('icon_' . $icon)) ?>">
                    <input type="radio" name="icon" value="<?= e($icon) ?>"<?= $i === 0 ? ' checked' : '' ?>>
                    <?= Icons::svg($icon) ?>
                    <span class="visually-hidden"><?= e($C('icon_' . $icon)) ?></span>
                </label>
            <?php endforeach; ?>
            <label class="cp-icon cp-upload" title="<?= e($C('upload')) ?>">
                <input type="radio" name="icon" value="image" data-cp-image-choice>
                <img alt="" hidden data-cp-image-thumb>
                <span data-cp-upload-label><?= Icons::svg('plus') ?></span>
                <span class="visually-hidden"><?= e($C('upload')) ?></span>
                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" data-cp-file>
            </label>
        </div>
        <small class="muted"><?= e(sprintf($C('upload_help'), intdiv(CustomPrizeImages::MAX_BYTES, 1024 * 1024))) ?></small>
    </fieldset>

    <div class="cp-preview">
        <span class="muted small"><?= e($C('preview')) ?></span>
        <div class="cp-preview-card">
            <span class="cp-thumb" data-cp-preview-look><?= Icons::svg(CustomPrizes::ICONS[0]) ?></span>
            <span class="cp-preview-text">
                <strong data-cp-preview-title data-empty="<?= e($C('name_placeholder')) ?>"><?= e($C('name_placeholder')) ?></strong>
                <small class="muted" data-cp-preview-description></small>
                <?php foreach ($kinds as $kind): ?>
                    <small data-for-kind="<?= e($kind) ?>"><?= e($C('preview_' . $kind)) ?></small>
                <?php endforeach; ?>
            </span>
        </div>
    </div>

    </div>
    <label class="inline" data-cp-not-template>
        <input type="checkbox" name="save_template" value="1">
        <span><?= e($C('keep_template')) ?> <small class="muted" data-for-kind="reveal"><?= e($C('template_no_secret')) ?></small></span>
    </label>

    <div class="card-actions">
        <button type="submit" class="btn primary" data-cp-submit
                data-label-new="<?= e($giveawayId !== null ? $C('add_to_giveaway') : $C('create')) ?>"
                data-label-edit="<?= e(__('ui.action.save')) ?>"><?= e($giveawayId !== null ? $C('add_to_giveaway') : $C('create')) ?></button>
        <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
    </div>
</form>
