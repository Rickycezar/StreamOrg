<?php
/**
 * Chat bot → Commands: the built-in ones (made the streamer's own, or the
 * defaults), the streamer's custom commands, and the viewers kept from
 * using !clip in the channel.
 *
 * @var string $prefix @var array<string, array> $commands @var list<array> $custom @var list<string> $clipBlocked @var array{seconds: int, bot_fallback: bool} $clipSettings
 */
?>
<section class="card">
    <div class="card-head">
        <h2><?= e(__('ui.label.bot_custom_commands')) ?> (<?= count($custom) ?>)</h2>
        <?php if (count($custom) < ChatBot::CUSTOM_MAX): ?>
            <button type="button" class="btn primary" data-modal-form="#custom-new"
                    data-modal-title="<?= e(__('ui.action.bot_add_command')) ?>"><?= e(__('ui.action.bot_add_command')) ?></button>
        <?php endif; ?>
    </div>
    <p class="muted small"><?= e(__('ui.message.bot_custom_hint')) ?></p>

    <?php if ($custom === []): ?>
        <p class="empty"><?= e(__('ui.message.bot_no_custom')) ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table data-sortable>
                <thead>
                <tr>
                    <th class="col-actions"><span class="visually-hidden"><?= e(__('ui.label.actions')) ?></span></th>
                    <th><?= e(__('ui.field.bot_trigger')) ?></th>
                    <th><?= e(__('ui.field.bot_response')) ?></th>
                    <th><?= e(__('ui.field.bot_permission')) ?></th>
                    <th><?= e(__('ui.field.bot_cooldown')) ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($custom as $command): ?>
                    <tr class="<?= $command['is_enabled'] ? '' : 'muted' ?>">
                        <td class="rowactions">
                            <button type="button" class="btn small" data-modal-form="#custom-<?= (int) $command['id'] ?>"
                                    data-modal-title="<?= e($prefix . $command['trigger']) ?>"><?= icon_label('edit', __('ui.action.edit')) ?></button>
                            <form method="post" action="<?= e(url('/bot/custom/delete')) ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $command['id'] ?>">
                                <button type="submit" class="btn small danger-btn" data-confirm="<?= e(sprintf(__('ui.message.bot_delete_command'), $prefix . $command['trigger'])) ?>"><?= icon_label('trash', __('ui.action.delete')) ?></button>
                            </form>
                        </td>
                        <td data-card-title data-label="<?= e(__('ui.field.bot_trigger')) ?>"><code><?= e($prefix . $command['trigger']) ?></code><?php foreach ($command['aliases'] as $alias): ?> <code class="muted"><?= e($prefix . $alias) ?></code><?php endforeach; ?><?php if (!$command['is_enabled']): ?> <span class="badge off"><?= e(__('ui.label.off')) ?></span><?php endif; ?></td>
                        <td class="bot-reply" data-label="<?= e(__('ui.field.bot_response')) ?>"><?= e(mb_strimwidth($command['response'], 0, 90, '…')) ?></td>
                        <td data-label="<?= e(__('ui.field.bot_permission')) ?>"><?= e(__('ui.bot_permission.' . $command['permission'])) ?></td>
                        <td data-label="<?= e(__('ui.field.bot_cooldown')) ?>"><?= (int) $command['cooldown_seconds'] ?> s</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?= View::partial('bot/custom_form', ['formId' => 'custom-new', 'command' => null, 'prefix' => $prefix]) ?>
<?php foreach ($custom as $command): ?>
    <?= View::partial('bot/custom_form', ['formId' => 'custom-' . (int) $command['id'], 'command' => $command, 'prefix' => $prefix]) ?>
<?php endforeach; ?>

<section>
    <h2><?= e(__('ui.label.bot_builtin_commands')) ?></h2>
    <p class="muted small"><?= e(__('ui.message.bot_commands_hint')) ?></p>
    <?php foreach ($commands as $code => $command): ?>
        <?= View::partial('bot/command_form', [
            'action'   => '/bot/command',
            'code'     => $code,
            'command'  => $command,
            'prefix'   => $prefix,
            'personal' => (bool) $command['personal'],
            'streamer' => true,
        ]) ?>
    <?php endforeach; ?>
</section>

<form class="card" id="clip-blocked" method="post" action="<?= e(url('/bot/clip-blocked')) ?>">
    <?= Csrf::field() ?>
    <h2><?= e(__('ui.viewer_clips.settings_title')) ?></h2>
    <?php $clipSettings ??= ['seconds' => ViewerClips::SECONDS_DEFAULT, 'bot_fallback' => false]; ?>
    <label>
        <span><?= e(__('ui.viewer_clips.seconds')) ?></span>
        <input type="number" name="seconds" min="<?= ViewerClips::SECONDS_MIN ?>" max="<?= ViewerClips::SECONDS_MAX ?>" step="1" value="<?= (int) $clipSettings['seconds'] ?>" required>
        <small class="muted"><?= e(sprintf(__('ui.viewer_clips.seconds_help'), ViewerClips::SECONDS_MIN, ViewerClips::SECONDS_MAX)) ?></small>
    </label>
    <label class="inline">
        <input type="checkbox" name="bot_fallback" value="1" <?= $clipSettings['bot_fallback'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.viewer_clips.bot_fallback')) ?></span>
    </label>
    <p class="muted small"><?= e(__('ui.viewer_clips.bot_fallback_help')) ?></p>
    <?php if ($clipSettings['bot_fallback'] && !ChatBot::canClip()): ?>
        <p class="notice small"><?= e(__('ui.viewer_clips.bot_fallback_scope')) ?></p>
    <?php endif; ?>
    <h3><?= e(__('ui.viewer_clips.blocked_title')) ?></h3>
    <p class="muted small"><?= e(sprintf(__('ui.viewer_clips.blocked_help'), $prefix)) ?></p>
    <?php if (TwitchUser::connection((int) Auth::id()) !== null && !TwitchUser::hasScope((int) Auth::id(), TwitchUser::CLIPS_SCOPE)): ?>
        <p class="notice small"><?= e(__('ui.message.twitch_reconnect_clips')) ?> <a href="<?= e(url('/profile/twitch/connect')) ?>" data-turbo="false"><?= e(__('ui.action.twitch_reconnect')) ?></a></p>
    <?php endif; ?>
    <label>
        <span><?= e(__('ui.viewer_clips.blocked_label')) ?></span>
        <textarea name="logins" rows="3" spellcheck="false"><?= e(implode("\n", $clipBlocked)) ?></textarea>
    </label>
    <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button></div>
</form>
