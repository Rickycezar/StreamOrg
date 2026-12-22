<?php
/**
 * The content list's table, for the List tab (contents still ahead or on
 * air, editable) and the Archived tab (done and cancelled ones: history,
 * shown read-only with Details, Duplicate and Reopen). Included from
 * content/index.php, whose variables it uses.
 *
 * @var list<array<string,mixed>> $rows
 * @var bool $archivedSet whether these are archived rows
 */
?>
    <?php if ($rows === []): ?>
        <p class="empty"><?= e(__('ui.message.empty_list')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
        <table data-sortable data-table="<?= $archivedSet ? 'content-archived' : 'content' ?>">
            <thead>
            <tr>
                <th class="col-actions"><span class="visually-hidden"><?= e(__('ui.label.actions')) ?></span></th>
                <th data-col="scheduled"><?= e(__('ui.field.scheduled')) ?></th>
                <th data-col="title"><?= e(__('ui.field.title')) ?></th>
                <th data-col="game"><?= e(__('ui.field.game')) ?></th>
                <th data-col="platform"><?= e(__('ui.field.platform')) ?></th>
                <th data-col="embargo"><?= e(__('ui.field.embargo')) ?></th>
                <th data-col="deadline"><?= e(__('ui.field.deadline')) ?></th>
                <th data-col="key"><?= e(__('ui.field.key')) ?></th>
                <th data-col="status"><?= e(__('ui.field.status')) ?></th>
                <th data-col="added"><?= e(__('ui.field.added_at')) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr data-content-id="<?= (int) $row['id'] ?>"<?= $row['game_id'] ? row_art($contentArt[(int) $row['game_id']]['path'] ?? null, $contentArt[(int) $row['game_id']]['updated_at'] ?? null) : '' ?>>
                    <td class="rowactions">
                        <?php if (!$archivedSet && $twitchLogin !== null && $row['platform_code'] === 'twitch'): ?>
                            <button type="button" class="btn small twitch-push" data-id="<?= (int) $row['id'] ?>"
                                    title="<?= e(sprintf(__('ui.action.twitch_send_hint'), $twitchLogin)) ?>">
                                <?= icon_label('twitch', __('ui.action.twitch_send')) ?>
                            </button>
                        <?php endif; ?>
                        <button type="button" class="btn small content-detail" data-id="<?= (int) $row['id'] ?>">
                            <?= icon_label('eye', __('ui.action.details')) ?>
                        </button>
                        <?php if (!$archivedSet): ?>
                        <button type="button" class="btn small" data-modal-form="#edit-content-<?= (int) $row['id'] ?>"
                                data-modal-title="<?= e($row['title']) ?>">
                            <?= icon_label('edit', __('ui.action.edit')) ?>
                        </button>
                        <?php endif; ?>
                        <button type="button" class="btn small" data-content-copy="<?= (int) $row['id'] ?>"
                                data-modal-title="<?= e(__('ui.action.duplicate_content')) ?>">
                            <?= icon_label('copy', __('ui.action.duplicate')) ?>
                        </button>
                        <?php if ($archivedSet): ?>
                            <button type="button" class="btn small" data-content-reopen="<?= (int) $row['id'] ?>"
                                    title="<?= e(__($row['status'] === 'cancelled' ? 'ui.action.reopen_cancelled_hint' : 'ui.action.reopen_done_hint')) ?>">
                                <?= icon_label('undo', __('ui.action.reopen')) ?>
                            </button>
                        <?php endif; ?>
                    </td>
                    <td data-col="scheduled" data-sort="<?= e(sort_key($row['scheduled_start'])) ?>" data-label="<?= e(__('ui.field.scheduled')) ?>">
                        <?php if ($row['scheduled_start']): ?>
                            <?= e(fmt_datetime($row['scheduled_start'])) ?>
                        <?php else: ?>
                            <span class="badge"><?= e(__('ui.label.undated')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-card-title data-col="title" data-label="<?= e(__('ui.field.title')) ?>">
                        <?php $cover = $row['game_id'] ? ($contentArt[(int) $row['game_id']] ?? null) : null; ?>
                        <img class="card-cover" loading="lazy" alt=""
                             src="<?= e($cover ? GameImages::publicUrl($cover['path'], $cover['updated_at']) : url('/assets/game-missing.svg')) ?>">
                        <?= e($row['title']) ?>
                        <?php if ($row['collab_session_id']): ?>
                            <a class="badge together-badge" href="<?= e(url(CollabSessions::LINK . (int) $row['collab_session_id'])) ?>">👥 <?= e(__('ui.label.together_badge')) ?></a>
                        <?php elseif ($row['is_collab']): ?>
                            <span class="badge"><?= e(__('ui.label.collab')) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($row['notes'])): ?>
                            <small class="muted block"><?= e($row['notes']) ?></small>
                        <?php endif; ?>
                    </td>
                    <td data-col="game" data-label="<?= e(__('ui.field.game')) ?>"><?= $row['games'] ? game_name($row['games']) : '—' ?></td>
                    <td data-col="platform" data-label="<?= e(__('ui.field.platform')) ?>"><?= e(code_label('streaming_platform', $row['platform_code'])) ?></td>
                    <td data-col="embargo" data-sort="<?= e(sort_key($row['embargo_until'] ?? null ?: ($row['expires_at'] ?? null))) ?>" data-label="<?= e(__('ui.field.embargo')) ?>">
                        <?php if (!empty($row['embargo_until'])): ?>
                            <?= e(fmt_date($row['embargo_until'])) ?>
                            <?php if ($row['breaks_embargo']): ?>
                                <span class="badge danger" title="<?= e(__('ui.message.breaks_embargo')) ?>">!</span>
                            <?php endif; ?>
                        <?php elseif (!empty($row['expires_at'])): ?>
                            <small class="muted"><?= e(__('ui.label.redeem_by')) ?> <?= e(fmt_date($row['expires_at'])) ?></small>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-col="deadline" data-sort="<?= e(sort_key($row['deadline'])) ?>" data-label="<?= e(__('ui.field.deadline')) ?>">
                        <?php if ($row['deadline']): ?>
                            <?= e(fmt_date($row['deadline'])) ?>
                            <?php if (!empty($row['misses_deadline'])): ?>
                                <span class="badge danger" title="<?= e(__('ui.message.misses_deadline')) ?>"><?= e(__('ui.label.late')) ?></span>
                            <?php elseif (!empty($row['overdue'])): ?>
                                <span class="badge danger" title="<?= e(__('ui.message.overdue')) ?>"><?= e(__('ui.label.overdue')) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($row['impossible_window'])): ?>
                                <span class="badge danger" title="<?= e(__('ui.message.impossible_window')) ?>"><?= e(__('ui.label.impossible')) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td data-col="key" data-sort="<?= (int) $row['game_count'] === 0 ? '' : e((string) ((int) $row['keyed_count'] / (int) $row['game_count'])) ?>" data-label="<?= e(__('ui.field.key')) ?>">
                        <?php if ((int) $row['keyed_count'] === 0): ?>
                            <span class="muted">—</span>
                        <?php else: ?>
                            <span class="badge ok"><?= (int) $row['keyed_count'] ?>/<?= (int) $row['game_count'] ?></span>
                        <?php endif; ?>
                    </td>
                    <td data-col="status" data-label="<?= e(__('ui.field.status')) ?>">
                        <?php if ($archivedSet): ?>
                            <span class="badge"><?= e(code_label('stream_status', $row['status'])) ?></span>
                        <?php else: ?>
                        <select class="status-select content-status" data-id="<?= (int) $row['id'] ?>">
                            <?php foreach ($statuses as $status): ?>
                                <option value="<?= e($status) ?>" <?= $row['status'] === $status ? 'selected' : '' ?>>
                                    <?= e(code_label('stream_status', $status)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>
                    </td>
                    <td class="dates" data-col="added" data-label="<?= e(__('ui.field.added_at')) ?>" data-sort="<?= e(sort_key($row['created_at'])) ?>"
                        title="<?= e(fmt_datetime($row['created_at'])) ?>"><?= e(fmt_date($row['created_at'])) ?></td>
                </tr>

                <tr id="edit-content-<?= (int) $row['id'] ?>" class="editrow hidden">
                    <td colspan="9">
                        <form class="inline-edit content-form" data-endpoint="/content/update" data-id="<?= (int) $row['id'] ?>">
                                <?php if ($row['collab_session_id']): ?>
                                    <p class="notice together-note"><?= e(__('ui.message.together_edit_note')) ?>
                                        <a href="<?= e(url(CollabSessions::LINK . (int) $row['collab_session_id'])) ?>"><?= e(__('ui.action.together_open')) ?></a></p>
                                <?php endif; ?>
                            <fieldset class="form-section">
                                <legend><?= e(__('ui.label.section_content')) ?></legend>
                                <div class="title-block">
                                    <?= View::partial('content/title_field', [
                                        'prefixes' => $prefixes,
                                        'value'    => (string) ($row['title_template'] ?? $row['title']),
                                        'streamId' => (int) $row['id'],
                                        'order'    => $titleOrder,
                                    ]) ?>
                                </div>
                                <div class="grid">
                                    <label>
                                        <span><?= e(__('ui.field.platform')) ?></span>
                                        <select name="platform">
                                            <?php foreach ($platforms as $platform): ?>
                                                <option value="<?= e($platform) ?>" <?= $row['platform_code'] === $platform ? 'selected' : '' ?>>
                                                    <?= e(code_label('streaming_platform', $platform)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label>
                                        <span><?= e(__('ui.field.status')) ?></span>
                                        <select name="status">
                                            <?php foreach ($statuses as $status): ?>
                                                <option value="<?= e($status) ?>" <?= $row['status'] === $status ? 'selected' : '' ?>>
                                                    <?= e(code_label('stream_status', $status)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <?= View::partial('content/sponsor_field', ['sponsors' => $tagSources, 'selected' => '']) ?>
                                </div>
                            </fieldset>
                            <fieldset class="form-section">
                                <legend><?= e(__('ui.label.section_game')) ?></legend>
                                <div class="grid content-game-fields">
                                    <label class="grow">
                                        <span><?= e(__('ui.field.game')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                                        <select name="game_id" id="content-game-<?= (int) $row['id'] ?>" data-picker="games" data-game-touch data-content-game
                                                data-placeholder="<?= e(__('ui.label.no_game')) ?>">
                                            <option value=""><?= e(__('ui.label.no_game')) ?></option>
                                            <?php if ($row['game_id']): ?>
                                                <option value="<?= (int) $row['game_id'] ?>" selected><?= e(game_name_text((string) $row['game_title'])) ?></option>
                                            <?php endif; ?>
                                        </select>
                                    </label>
                                    <?php if ($twitchCategories): ?>
                                        <label class="grow">
                                            <span><?= e(__('ui.field.twitch_category')) ?></span>
                                            <select name="category_id" data-picker="categories" data-placeholder="<?= e(__('ui.label.category_from_game')) ?>">
                                                <option value=""><?= e(__('ui.label.category_from_game')) ?></option>
                                                <?php if ($row['category_id']): ?>
                                                    <option value="<?= e($row['category_id']) ?>" selected><?= e((string) $row['category_name']) ?></option>
                                                <?php endif; ?>
                                            </select>
                                        </label>
                                    <?php endif; ?>
                                    <label class="grow">
                                        <span><?= e(__('ui.field.key')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
                                        <select name="game_key_id" data-content-key>
                                            <option value=""><?= e('—') ?></option>
                                            <?php $listed = false; foreach ($keys as $k): if ((int) $k['game_id'] !== (int) $row['game_id']) { continue; } $listed = $listed || (int) $k['id'] === (int) $row['game_key_id']; ?>
                                                <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === (int) $row['game_key_id'] ? 'selected' : '' ?>><?= e($keyLabel($k)) ?></option>
                                            <?php endforeach; ?>
                                            <?php if ($row['game_key_id'] && !$listed): ?>
                                                <option value="<?= (int) $row['game_key_id'] ?>" selected><?= e(__('ui.label.current_key')) ?></option>
                                            <?php endif; ?>
                                        </select>
                                    </label>
                                    <label data-content-embargo-field>
                                        <span><?= e(__('ui.field.embargo')) ?> <small class="muted"><?= e(__('ui.label.per_game')) ?></small></span>
                                        <input type="datetime-local" name="embargo_until" data-content-embargo data-default="<?= e($defaultEmbargo) ?>"
                                               value="<?= e($row['embargo_until'] ? substr(str_replace(' ', 'T', $row['embargo_until']), 0, 16) : '') ?>">
                                    </label>
                                </div>
                            </fieldset>
                            <fieldset class="form-section">
                                <legend><?= e(__('ui.label.section_when')) ?></legend>
                                <?= View::partial('content/when_fields', [
                                    'start'    => $row['scheduled_start'] ? substr(str_replace(' ', 'T', (string) $row['scheduled_start']), 0, 16) : '',
                                    'minutes'  => (int) ($row['planned_minutes'] ?? $contentMinutes),
                                    'deadline' => $row['deadline'] ? substr(str_replace(' ', 'T', (string) $row['deadline']), 0, 16) : '',
                                    'streamId' => (int) $row['id'],
                                ]) ?>
                            </fieldset>
                            <fieldset class="form-section">
                                <legend><?= e(__('ui.label.section_more')) ?></legend>
                                <div class="grid">
                                    <label class="grow">
                                        <span><?= e(__('ui.field.vod_url')) ?></span>
                                        <input type="url" name="vod_url" value="<?= e($row['vod_url'] ?? '') ?>">
                                    </label>
                                    <label class="grow">
                                        <span><?= e(__('ui.field.notes')) ?></span>
                                        <input type="text" name="notes" value="<?= e($row['notes'] ?? '') ?>">
                                    </label>
                                </div>
                                <?= View::partial('content/pin_field', ['value' => (string) ($row['pin_message'] ?? '')]) ?>
                            </fieldset>
                            <div class="editrow-actions">
                                <button type="submit" class="btn primary small"><?= e(__('ui.action.save')) ?></button>
                                <button type="button" class="btn small row-cancel"><?= e(__('ui.action.cancel')) ?></button>
                                <span class="edit-result muted small"></span>
                                <button type="button" class="btn small danger-btn row-delete"
                                        data-endpoint="/content/delete" data-id="<?= (int) $row['id'] ?>"
                                        data-label="<?= e($row['title']) ?>"><?= e(__('ui.action.delete')) ?></button>
                            </div>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
