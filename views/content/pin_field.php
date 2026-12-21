<?php
/**
 * The content's fixed message: what the chat bot pins while the content
 * is live and unpins when it is over. A checkbox shows the message box
 * (data-pin-toggle, app.js); saved unchecked, the content has none.
 *
 * @var string $value
 */
$on = $value !== '';
?>
<div class="pin-field" data-pin-field>
    <label class="inline">
        <input type="checkbox" name="pin_on" value="1" <?= $on ? 'checked' : '' ?> data-pin-toggle>
        <span><?= e(__('ui.field.pin_on')) ?></span>
    </label>
    <label data-pin-box <?= $on ? '' : 'hidden' ?>>
        <span><?= e(__('ui.field.pin_message')) ?></span>
        <textarea name="pin_message" rows="2" maxlength="500" placeholder="<?= e(__('ui.label.pin_placeholder')) ?>"><?= e($value) ?></textarea>
        <small class="muted"><?= e(__('ui.label.pin_hint')) ?></small>
    </label>
</div>
