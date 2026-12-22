<?php
/**
 * The content title as a small code editor: the text is typed freely
 * (prefixes included) and coloured as it is typed — prefixes, counters,
 * collab credits, developer/publisher tags and sponsor tags — by a layer
 * drawn under a transparent text box, so editing stays native. Under it:
 * buttons that add a prefix or a suffix, what each counter will read, the length
 * against Twitch's limit, and what the colours mean. Used by the new
 * content form, every edit form and the planned stream form (with
 * $plannedId, not required, and without the order of the parts).
 *
 * @var list<array{id:int, prefix:string, is_default:bool, kind:string}> $prefixes the user's prefixes and suffixes
 * @var string $value the title (or its template, with {counters})
 * @var ?int $caret where the cursor goes on first focus (a new title: between the default prefixes and suffixes)
 * @var ?int $streamId the content being edited, null when new
 * @var ?list<string> $order the order of the title's parts (Profile → Defaults)
 * @var ?int $plannedId a planned stream's title instead (0 when new)
 * @var ?bool $required whether the title is required (content: yes)
 * @var ?array{label:string, text:string} $suggest a title offered under the field (see field_suggest)
 */
$streamId ??= null;
$planned  = isset($plannedId);
?>
<div class="title-editor-wrap" data-title-editor data-stream-id="<?= $streamId !== null ? (int) $streamId : '' ?>"<?= $planned ? ' data-planned-id="' . (int) $plannedId . '"' : '' ?><?= isset($caret) ? ' data-caret="' . (int) $caret . '"' : '' ?>>
    <span class="title-field-label"><?= e(__('ui.field.title')) ?></span>
    <div class="title-editor">
        <div class="title-highlight" aria-hidden="true" data-title-highlight></div>
        <textarea name="title" rows="1"<?= ($required ?? true) ? ' required' : '' ?> class="title-input" data-title-input spellcheck="false"
                  aria-label="<?= e(__('ui.field.title')) ?>" placeholder="<?= e(__('ui.label.title_body_hint')) ?>"><?= e($value) ?></textarea>
    </div>
    <?php if (isset($suggest)): ?>
        <?= View::partial('content/field_suggest', ['kind' => 'title'] + $suggest) ?>
    <?php endif; ?>
    <div class="title-editor-foot">
        <?php if ($prefixes !== []): ?>
            <span class="title-prefix-buttons">
                <?php foreach ($prefixes as $p): $suffix = ($p['kind'] ?? 'prefix') === 'suffix'; ?>
                    <button type="button" class="prefix-option<?= $suffix ? ' is-suffix' : '' ?>" data-prefix-text="<?= e($p['prefix']) ?>" data-kind="<?= $suffix ? 'suffix' : 'prefix' ?>"
                            title="<?= e(__($suffix ? 'ui.label.add_suffix_hint' : 'ui.label.add_prefix_hint')) ?>"><?= $suffix ? e($p['prefix']) . ' +' : '+ ' . e($p['prefix']) ?></button>
                <?php endforeach; ?>
            </span>
        <?php endif; ?>
        <span class="title-hint" data-title-hint data-max="<?= ContentController::TWITCH_TITLE_MAX ?>"
              data-undated="<?= e(__('ui.label.number_when_dated')) ?>" data-over="<?= e(__('ui.label.twitch_title_over')) ?>"
              data-reserved="<?= e(sprintf(__('ui.label.title_counter_reserved'), TitleCounters::RESERVED)) ?>"></span>
    </div>
    <?php if (!$planned): ?>
        <?= View::partial('content/title_order', ['order' => $order ?? ContentDefaults::TITLE_PARTS]) ?>
    <?php endif; ?>
</div>
