<?php
/**
 * One chat command's form, shared by the admin's defaults and a streamer's
 * own version: trigger, reply, who may use it, cooldown, on/off.
 *
 * @var string $action @var string $code @var array $command @var string $prefix
 * @var bool $personal whether a streamer's own version exists (offers "back to default")
 * @var bool $streamer whether this is the streamer's form (not the admin's defaults)
 * @var ?string $locale the language of the default being edited (admin only)
 * @var ?array $clip !clip's own settings and block list (the streamer's !clip only)
 */
$placeholders = implode(' ', array_map(static fn (string $p): string => '{' . $p . '}', ChatBot::CODES[$code]));
?>
<form method="post" action="<?= e(url($action)) ?>" class="card bot-command" <?= !empty($clip) ? 'id="command-clip"' : '' ?>>
    <?= Csrf::field() ?>
    <input type="hidden" name="code" value="<?= e($code) ?>">
    <?php if (!empty($locale)): ?><input type="hidden" name="locale" value="<?= e($locale) ?>"><?php endif; ?>

    <div class="card-head">
        <h3><code><?= e($prefix . $command['trigger']) ?></code><?php foreach ($command['aliases'] ?? [] as $alias): ?> <code class="muted"><?= e($prefix . $alias) ?></code><?php endforeach; ?></h3>
        <span class="badge <?= $command['is_enabled'] ? 'ok' : 'off' ?>"><?= e(__($command['is_enabled'] ? 'ui.label.on' : 'ui.label.off')) ?></span>
        <?php if ($streamer): ?>
            <span class="badge"><?= e(__($personal ? 'ui.label.bot_personal' : 'ui.label.bot_default')) ?></span>
        <?php endif; ?>
    </div>
    <p class="muted small"><?= e(__('ui.bot_command.' . $code)) ?></p>

    <div class="grid">
        <label>
            <span><?= e(__('ui.field.bot_trigger')) ?></span>
            <span class="input-prefix"><span><?= e($prefix) ?></span>
                <input type="text" name="trigger" value="<?= e($command['trigger']) ?>" required maxlength="25" pattern="[a-z0-9_]{1,25}" autocomplete="off">
            </span>
        </label>
        <label>
            <span><?= e(__('ui.field.bot_permission')) ?></span>
            <select name="permission">
                <?php foreach (ChatBot::PERMISSIONS as $permission): ?>
                    <option value="<?= e($permission) ?>" <?= $command['permission'] === $permission ? 'selected' : '' ?>><?= e(__('ui.bot_permission.' . $permission)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            <span><?= e(__('ui.field.bot_cooldown')) ?></span>
            <span class="input-suffix">
                <input type="number" name="cooldown_seconds" value="<?= (int) $command['cooldown_seconds'] ?>" min="0" max="<?= ChatBot::COOLDOWN_MAX ?>">
                <span class="muted"><?= e(__('ui.label.unit_seconds')) ?></span>
            </span>
        </label>
    </div>
    <label>
        <span><?= e(__('ui.field.bot_aliases')) ?></span>
        <input type="text" name="aliases" value="<?= e(implode(' ', $command['aliases'] ?? [])) ?>" maxlength="160" pattern="[!a-z0-9_ ,]*" autocomplete="off" placeholder="<?= e(__('ui.label.bot_aliases_example')) ?>">
        <small class="muted"><?= e(sprintf(__('ui.label.bot_aliases_help'), ChatBot::ALIASES_MAX)) ?></small>
    </label>
    <label>
        <span><?= e(__('ui.field.bot_response')) ?></span>
        <textarea name="response" rows="2" required maxlength="<?= ChatBot::RESPONSE_MAX ?>"><?= e($command['response']) ?></textarea>
        <small class="muted"><?= e(sprintf(__('ui.label.bot_placeholders'), $placeholders)) ?></small>
    </label>
    <?php if (!empty(ChatBot::MESSAGES[$code])): ?>
        <details class="bot-messages">
            <summary><?= e(__('ui.label.bot_more_messages')) ?></summary>
            <?php foreach (ChatBot::MESSAGES[$code] as $key => $names): ?>
                <label>
                    <span><?= e(__('ui.bot_message.' . $code . '_' . $key)) ?></span>
                    <textarea name="messages[<?= e($key) ?>]" rows="2" maxlength="<?= ChatBot::RESPONSE_MAX ?>"><?= e((string) ($command['messages'][$key] ?? '')) ?></textarea>
                    <small class="muted"><?= e(sprintf(__('ui.label.bot_placeholders'), implode(' ', array_map(static fn (string $p): string => '{' . $p . '}', $names)))) ?> · <?= e(__('ui.label.bot_empty_silent')) ?></small>
                </label>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
    <?php if (!empty($clip)): ?>
        <?= View::partial('bot/clip_options', ['settings' => $clip['settings'], 'blocked' => $clip['blocked'], 'prefix' => $prefix]) ?>
    <?php endif; ?>
    <label class="inline">
        <input type="checkbox" name="is_enabled" value="1" <?= $command['is_enabled'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.field.enabled')) ?></span>
    </label>

    <div class="card-actions">
        <button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button>
        <?php if ($streamer && $personal): ?>
            <button type="submit" name="reset" value="1" class="btn" formnovalidate><?= e(__('ui.action.bot_reset_command')) ?></button>
        <?php endif; ?>
    </div>
</form>
