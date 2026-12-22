<?php
/**
 * The content's fixed message: what the chat bot pins while the content
 * is live and unpins when it is over. A checkbox shows the message box
 * (data-pin-toggle, app.js); saved unchecked, the content has none.
 *
 * @var string $value
 * @var ?string $label the checkbox's text (a planned stream's own; content's by default)
 * @var ?string $hint the text under the message box
 * @var ?array{label:string, text:string} $suggest a message offered (see field_suggest): beside the checkbox while off, under the box while on
 */
$on = $value !== '';
?>
<div class="pin-field" data-pin-field>
    <label class="inline">
        <input type="checkbox" name="pin_on" value="1" <?= $on ? 'checked' : '' ?> data-pin-toggle>
        <span><?= e($label ?? __('ui.field.pin_on')) ?></span>
    </label>
    <?php if (isset($suggest)): ?>
        <?= View::partial('content/field_suggest', ['kind' => 'pin', 'inline' => true] + $suggest) ?>
    <?php endif; ?>
    <label data-pin-box <?= $on ? '' : 'hidden' ?>>
        <span><?= e(__('ui.field.pin_message')) ?></span>
        <textarea name="pin_message" rows="2" maxlength="500" placeholder="<?= e(__('ui.label.pin_placeholder')) ?>"><?= e($value) ?></textarea>
        <?php if (isset($suggest)): ?>
            <?= View::partial('content/field_suggest', ['kind' => 'pin'] + $suggest) ?>
        <?php endif; ?>
        <small class="muted"><?= e($hint ?? __('ui.label.pin_hint')) ?></small>
    </label>
</div>
