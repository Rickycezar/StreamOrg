<?php
/**
 * A value offered to a field, hung from the field's lower edge like a
 * tab (or, inline, beside a checkbox): what it is, the text itself and
 * "use". A click fills the field in (app.js, data-fill-title /
 * data-fill-pin); it hides while the field already holds it.
 *
 * @var string $kind title or pin
 * @var string $label what the value is ("Last title")
 * @var string $text the value
 * @var ?bool $inline beside a checkbox instead of under a field
 */
?>
<button type="button" class="field-suggest<?= ($inline ?? false) ? ' is-inline' : '' ?>" data-fill-<?= $kind === 'pin' ? 'pin' : 'title' ?>="<?= e($text) ?>"
        title="<?= e(__('ui.planned_stream.fill_hint')) ?>: <?= e($text) ?>">
    <?= Icons::svg('undo') ?>
    <span class="field-suggest-label"><?= e($label) ?></span>
    <span class="field-suggest-text"><?= e($text) ?></span>
    <span class="field-suggest-use"><?= e(__('ui.planned_stream.fill_use')) ?></span>
</button>
