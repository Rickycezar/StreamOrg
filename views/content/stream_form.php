<?php
/**
 * A planned stream's form, loaded into a modal from the content calendar
 * (PlannedStreamController::form): its span, its own title (with the
 * content title editor: prefixes, suffixes and counters), Twitch category
 * and tags, shown while no content is on stage, and its fixed message.
 * A day's automatic stream comes in with its span and saves as a new
 * planned one. Sent as JSON by app.js (data-stream-form).
 *
 * @var array $stream as PlannedStreams shapes it (id null when new)
 * @var list<array> $prefixes the user's title prefixes and suffixes
 */
$wall = static fn (string $at): string => substr((string) ContentController::toWall($at), 0, 16);
?>
<form class="stream-form" method="post" action="<?= e(url('/content/stream')) ?>" data-stream-form
      data-delete-url="<?= e(url('/content/stream/delete')) ?>" data-confirm-delete="<?= e(__('ui.planned_stream.delete_confirm')) ?>"
      data-title="<?= e(__($stream['id'] !== null ? 'ui.planned_stream.edit' : ($stream['auto'] ? 'ui.planned_stream.from_auto' : 'ui.planned_stream.new'))) ?>">
    <?= Csrf::field() ?>
    <?php if ($stream['id'] !== null): ?><input type="hidden" name="id" value="<?= (int) $stream['id'] ?>"><?php endif; ?>

    <?php if ($stream['auto']): ?>
        <p class="muted small"><?= e(__('ui.planned_stream.auto_hint')) ?></p>
    <?php endif; ?>

    <?= View::partial('content/title_field', [
        'prefixes'  => $prefixes,
        'value'     => (string) ($stream['title_template'] ?? $stream['title'] ?? ''),
        'plannedId' => (int) ($stream['id'] ?? 0),
        'required'  => false,
    ]) ?>
    <p class="muted small"><?= e(__('ui.planned_stream.title_hint')) ?></p>

    <div class="grid">
        <label>
            <span><?= e(__('ui.planned_stream.starts_at')) ?></span>
            <input type="datetime-local" name="starts_at" value="<?= e($wall($stream['start'])) ?>" required>
        </label>
        <label>
            <span><?= e(__('ui.planned_stream.ends_at')) ?></span>
            <input type="datetime-local" name="ends_at" value="<?= e($wall($stream['end'])) ?>" required>
        </label>
    </div>

    <div class="grid">
        <label>
            <span><?= e(__('ui.field.twitch_category')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
            <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.planned_stream.no_category')) ?>">
                <option value=""><?= e(__('ui.planned_stream.no_category')) ?></option>
                <?php if ($stream['category_id'] !== null): ?>
                    <option value="<?= e($stream['category_id']) ?>" selected><?= e((string) $stream['category_name']) ?></option>
                <?php endif; ?>
            </select>
        </label>
        <label>
            <span><?= e(__('ui.planned_stream.tags')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
            <input type="text" name="tags" value="<?= e(implode(', ', $stream['tags'])) ?>" maxlength="300" placeholder="<?= e(__('ui.planned_stream.tags_placeholder')) ?>" autocomplete="off">
            <small class="muted"><?= e(sprintf(__('ui.planned_stream.tags_hint'), PlannedStreams::TAGS_MAX)) ?></small>
        </label>
    </div>
    <p class="muted small"><?= e(__('ui.planned_stream.base_hint')) ?></p>

    <?= View::partial('content/pin_field', [
        'value' => (string) ($stream['pin_message'] ?? ''),
        'label' => __('ui.planned_stream.pin_on'),
        'hint'  => __('ui.planned_stream.pin_hint'),
    ]) ?>

    <div class="card-actions">
        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
        <?php if ($stream['id'] !== null): ?>
            <button type="button" class="btn danger-btn" data-stream-delete="<?= (int) $stream['id'] ?>"><?= e(__('ui.planned_stream.delete')) ?></button>
        <?php endif; ?>
        <button type="button" class="btn" data-close-modal><?= e(__('ui.action.cancel')) ?></button>
    </div>
</form>
