<?php
/**
 * The giveaway form, for creating one and for editing it.
 *
 * @var ?array $g        the giveaway being edited, null for a new one
 * @var array  $content  planned and live content it can be linked to
 * @var string $formId
 */
$g = $g ?? null;
$v = static fn (string $key, string $default = ''): string => (string) ($g[$key] ?? $default);
$local = static fn (?string $at): string => $at ? substr(str_replace(' ', 'T', $at), 0, 16) : '';
$botCommands = ChatBot::commandsFor((int) Auth::id());
$botPrefix   = ChatBot::account()['command_prefix'];
$prizesWord  = $botPrefix . ($botCommands['prizes']['trigger'] ?? 'prizes');
$joinWord    = isset($botCommands['join']) && in_array('chat', Giveaways::entryMethods(), true) ? $botPrefix . $botCommands['join']['trigger'] : null;
$example     = $v('keyword') !== '' ? $v('keyword') : __('ui.label.keyword_example');
?>
<form id="<?= e($formId) ?>" method="post" action="<?= e(url($g ? '/giveaways/update' : '/giveaways')) ?>" class="subform hidden" autocomplete="off">
    <?= Csrf::field() ?>
    <?php if ($g): ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><?php endif; ?>
    <div class="grid">
        <label class="grow">
            <span><?= e(__('ui.field.giveaway_name')) ?></span>
            <input type="text" name="title" value="<?= e($v('title')) ?>" maxlength="120" required placeholder="<?= e(__('ui.label.giveaway_name_hint')) ?>" data-keyword-source>
        </label>
        <label>
            <span><?= e(__('ui.field.keyword')) ?></span>
            <input type="text" name="keyword" value="<?= e($v('keyword')) ?>" required pattern="[a-z0-9_]{2,20}" maxlength="20" placeholder="<?= e(__('ui.label.keyword_example')) ?>"
                   data-keyword data-keyword-taken="<?= e(json_encode(Giveaways::activeKeywords((int) Auth::id(), $g === null ? null : (int) $g['id']))) ?>"
                   data-keyword-words="<?= e(__('ui.label.keyword_skip_words')) ?>"<?= $v('keyword') === '' ? ' data-keyword-auto' : '' ?>>
        </label>
    </div>
    <div class="field-help keyword-help">
        <p class="small"><?= sprintf(e(__('ui.label.keyword_what')), '<code>' . e($prizesWord) . ' <span data-keyword-example>' . e($example) . '</span></code>') ?>
            <?php if ($joinWord !== null): ?><?= sprintf(e(__('ui.label.keyword_join')), '<code>' . e($joinWord) . ' <span data-keyword-example>' . e($example) . '</span></code>') ?><?php endif; ?></p>
        <p class="small muted"><?= e(__('ui.label.keyword_rules')) ?></p>
    </div>
    <label>
        <span><?= e(__('ui.field.rules')) ?></span>
        <textarea name="rules_note" rows="3" maxlength="1000" placeholder="<?= e(__('ui.label.rules_hint')) ?>"><?= e($v('rules_note')) ?></textarea>
    </label>
    <div class="grid">
        <label>
            <span><?= e(__('ui.field.entries_open')) ?></span>
            <input type="datetime-local" name="starts_at" value="<?= e($local($g['starts_at'] ?? null)) ?>">
        </label>
        <label>
            <span><?= e(__('ui.field.entries_close')) ?></span>
            <input type="datetime-local" name="ends_at" value="<?= e($local($g['ends_at'] ?? null)) ?>">
        </label>
        <label>
            <span><?= e(__('ui.field.claim_days')) ?></span>
            <input type="number" name="claim_days" min="1" max="365" value="<?= e($v('claim_days', '30')) ?>" required>
        </label>
    </div>
    <div class="grid">
        <label>
            <span><?= e(__('ui.field.entry_method')) ?></span>
            <select name="entry_method">
                <?php $current = $g !== null ? Giveaways::entryMethodOf($g) : 'manual'; ?>
                <?php foreach (Giveaways::entryMethods() as $method): ?>
                    <option value="<?= e($method) ?>" <?= $current === $method ? 'selected' : '' ?>><?= e(code_label('entry_method', $method)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php $modeLocked = $g !== null && Giveaways::hasWinners((int) $g['id']); ?>
        <label>
            <span><?= e(__('ui.field.winner_mode')) ?></span>
            <?php if ($modeLocked): ?><input type="hidden" name="winner_mode" value="<?= e((string) $g['winner_mode']) ?>"><?php endif; ?>
            <select <?= $modeLocked ? 'disabled' : 'name="winner_mode"' ?>>
                <?php foreach (Giveaways::WINNER_MODES as $mode): ?>
                    <option value="<?= e($mode) ?>" <?= $v('winner_mode', 'pick') === $mode ? 'selected' : '' ?>><?= e(code_label('winner_mode', $mode)) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($modeLocked): ?><small class="muted"><?= e(__('ui.message.giveaway_mode_locked_hint')) ?></small><?php endif; ?>
        </label>
        <label class="grow">
            <span><?= e(__('ui.field.during_content')) ?> <small class="muted"><?= e(__('ui.label.optional')) ?></small></span>
            <select name="stream_id">
                <option value=""><?= e(__('ui.label.no_content')) ?></option>
                <?php foreach ($content as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) ($g['stream_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e(($c['scheduled_start'] ? fmt_datetime($c['scheduled_start'], 'd/m H:i') . ' · ' : '') . mb_strimwidth($c['title'], 0, 60, '…')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <label class="inline">
        <input type="checkbox" name="is_surprise" value="1" <?= !empty($g['is_surprise']) ? 'checked' : '' ?>>
        <span><?= e(__('ui.field.is_surprise')) ?> <small class="muted"><?= e(__('ui.label.surprise_hint')) ?></small></span>
    </label>
    <label class="inline">
        <input type="checkbox" name="post_winner_link" value="1" <?= !$g || !empty($g['post_winner_link']) ? 'checked' : '' ?>>
        <span><?= e(__('ui.field.post_winner_link')) ?> <small class="muted"><?= e(__('ui.label.post_winner_link_hint')) ?></small></span>
    </label>
    <?php $gate = !empty($g['badge_gate']); $chosen = $g !== null ? GiveawayBadges::of(['badge_gate' => true] + $g) : []; ?>
    <label class="inline">
        <input type="checkbox" name="badge_gate" value="1" data-badge-gate <?= $gate ? 'checked' : '' ?>>
        <span><?= e(__('ui.field.badge_gate')) ?> <small class="muted"><?= e(__('ui.label.badge_gate_hint')) ?></small></span>
    </label>
    <div class="badge-picker" data-badge-picker data-url="<?= e(url('/giveaways/badges')) ?>"
         data-loading="<?= e(__('ui.label.badges_loading')) ?>" data-none="<?= e(__('ui.label.badges_none')) ?>"<?= $gate ? '' : ' hidden' ?>>
        <p class="badge-group"><?= e(__('ui.label.badges_campaign')) ?></p>
        <div class="badge-options" data-badge-options>
            <?php foreach ($chosen as $badge): ?>
                <label class="badge-option">
                    <input type="checkbox" name="badges[]" value="<?= e((string) $badge['id']) ?>" checked>
                    <?php if (($badge['image'] ?? '') !== ''): ?><img src="<?= e((string) $badge['image']) ?>" alt="" width="18" height="18"><?php endif; ?>
                    <span><?= e((string) $badge['title']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="muted small badge-status" data-badge-status hidden></p>
        <div class="badge-picker-foot">
            <button type="button" class="btn small" data-badge-load><?= icon_label('refresh', __('ui.action.badges_load')) ?></button>
            <small class="muted"><?= e(__('ui.label.badges_showing_hint')) ?></small>
        </div>
        <?php $roles = $g !== null ? GiveawayBadges::chosenRoles($g) : []; ?>
        <p class="badge-group badge-roles-title"><?= e(__('ui.label.badges_roles')) ?></p>
        <div class="badge-roles">
            <?php foreach (GiveawayBadges::roles() as $role => $name): ?>
                <label class="inline">
                    <input type="checkbox" name="badge_roles[]" value="<?= e($role) ?>" <?= in_array($role, $roles, true) ? 'checked' : '' ?>>
                    <span><?= e($name) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>
    <label>
        <span><?= e(__('ui.field.notes')) ?> <small class="muted"><?= e(__('ui.label.private_notes')) ?></small></span>
        <input type="text" name="notes" value="<?= e($v('notes')) ?>" maxlength="500">
    </label>
    <div class="card-actions">
        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
        <button type="button" class="btn row-cancel"><?= e(__('ui.action.cancel')) ?></button>
    </div>
</form>
