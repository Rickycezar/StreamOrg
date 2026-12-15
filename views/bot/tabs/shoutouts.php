<?php
/**
 * Chat bot → Shoutouts: the channels the bot shouts out on its own the
 * first time they chat in each live (and, when asked, anyone who raids),
 * the message, and whether Twitch's /shoutout goes along (the bot must
 * be a moderator in the channel, and its account must allow it).
 *
 * @var array $auto @var bool $canTwitch @var ?array $channel @var string $bot
 */
?>
<form class="card" method="post" action="<?= e(url('/bot/shoutouts')) ?>">
    <?= Csrf::field() ?>
    <div class="card-head">
        <h2><?= e(__('ui.auto_shoutout.title')) ?></h2>
        <span class="badge <?= $auto['enabled'] ? 'ok' : '' ?>"><?= e(__($auto['enabled'] ? 'ui.auto_shoutout.state_on' : 'ui.auto_shoutout.state_off')) ?></span>
    </div>
    <p class="muted small"><?= e(__('ui.auto_shoutout.intro')) ?></p>

    <label class="inline">
        <input type="checkbox" name="enabled" value="1" <?= $auto['enabled'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.auto_shoutout.enabled')) ?></span>
    </label>

    <label>
        <span><?= e(__('ui.auto_shoutout.logins')) ?></span>
        <textarea name="logins" rows="5" spellcheck="false" placeholder="amigo_streamer&#10;outro_canal"><?= e(implode("\n", $auto['logins'])) ?></textarea>
        <small class="muted"><?= e(sprintf(__('ui.auto_shoutout.logins_help'), ChatBot::AUTO_SHOUTOUT_MAX)) ?></small>
    </label>

    <label class="inline">
        <input type="checkbox" name="on_raid" value="1" <?= $auto['on_raid'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.auto_shoutout.on_raid')) ?></span>
    </label>

    <label>
        <span><?= e(__('ui.auto_shoutout.message')) ?></span>
        <input type="text" name="message" maxlength="300" value="<?= e($auto['message']) ?>">
        <small class="muted"><?= e(__('ui.auto_shoutout.message_help')) ?> {name} {login} {category} {title}</small>
    </label>

    <label class="inline">
        <input type="checkbox" name="twitch_shoutout" value="1" <?= $auto['twitch_shoutout'] ? 'checked' : '' ?>>
        <span><?= e(__('ui.auto_shoutout.twitch_shoutout')) ?></span>
    </label>
    <p class="muted small"><?= e(sprintf(__('ui.auto_shoutout.twitch_help'), $bot)) ?></p>
    <?php if (!$canTwitch): ?>
        <p class="notice small"><?= e(__('ui.auto_shoutout.twitch_scope_missing')) ?></p>
    <?php endif; ?>
    <?php if ($channel === null || !$channel['is_enabled']): ?>
        <p class="notice small"><?= e(__('ui.auto_shoutout.bot_off')) ?></p>
    <?php endif; ?>

    <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button></div>
</form>
