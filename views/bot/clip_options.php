<?php
/**
 * !clip's own settings inside its command card on the streamer's
 * Commands tab: the clip's length, clipping with the bot's account for
 * viewers who have not allowed it (and sending them the link to allow
 * it), and who can't use it at all.
 *
 * @var array{seconds: int, bot_fallback: bool, send_link: bool} $settings
 * @var list<string> $blocked
 * @var string $prefix
 */
$userId = (int) Auth::id();
?>
<div class="bot-clip-options">
    <label>
        <span><?= e(__('ui.viewer_clips.seconds')) ?></span>
        <span class="input-suffix">
            <input type="number" name="seconds" min="<?= ViewerClips::SECONDS_MIN ?>" max="<?= ViewerClips::SECONDS_MAX ?>" step="1" value="<?= (int) $settings['seconds'] ?>" required>
            <span class="muted"><?= e(__('ui.label.unit_seconds')) ?></span>
        </span>
        <small class="muted"><?= e(sprintf(__('ui.viewer_clips.seconds_help'), ViewerClips::SECONDS_MIN, ViewerClips::SECONDS_MAX)) ?></small>
    </label>
    <label class="inline">
        <input type="checkbox" name="bot_fallback" value="1" <?= $settings['bot_fallback'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.viewer_clips.bot_fallback')) ?></span>
    </label>
    <p class="muted small"><?= e(__('ui.viewer_clips.bot_fallback_help')) ?></p>
    <label class="inline bot-clip-sub">
        <input type="checkbox" name="send_link" value="1" <?= $settings['send_link'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.viewer_clips.send_link')) ?></span>
    </label>
    <?php if ($settings['bot_fallback'] && !ChatBot::canClip()): ?>
        <p class="notice small"><?= e(__('ui.viewer_clips.bot_fallback_scope')) ?></p>
    <?php endif; ?>
    <?php if (TwitchUser::connection($userId) !== null && !TwitchUser::hasScope($userId, TwitchUser::CLIPS_SCOPE)): ?>
        <p class="notice small"><?= e(__('ui.message.twitch_reconnect_clips')) ?> <a href="<?= e(url('/profile/twitch/connect')) ?>" data-turbo="false"><?= e(__('ui.action.twitch_reconnect')) ?></a></p>
    <?php endif; ?>
    <label>
        <span><?= e(__('ui.viewer_clips.blocked_title')) ?></span>
        <textarea name="logins" rows="3" spellcheck="false" placeholder="<?= e(__('ui.viewer_clips.blocked_label')) ?>"><?= e(implode("\n", $blocked)) ?></textarea>
        <small class="muted"><?= e(sprintf(__('ui.viewer_clips.blocked_help'), $prefix)) ?></small>
    </label>
</div>
