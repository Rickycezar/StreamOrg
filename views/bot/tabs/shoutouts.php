<?php
/**
 * Chat bot → Shoutouts: the channels the bot shouts out on its own the
 * first time they chat in each live (and, when asked, anyone who raids),
 * the message, and whether Twitch's /shoutout goes along (the bot must
 * be a moderator in the channel, and its account must allow it).
 *
 * Suggestions: channels shouted out in the chat lately that are not on
 * the list, added to it with a click (saving still applies them).
 *
 * @var array $auto @var list<array> $suggestions @var bool $canTwitch @var ?array $channel @var string $bot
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
        <textarea name="logins" rows="5" spellcheck="false" placeholder="amigo_streamer&#10;outro_canal" data-shoutout-list><?= e(implode("\n", $auto['logins'])) ?></textarea>
        <small class="muted"><?= e(sprintf(__('ui.auto_shoutout.logins_help'), ChatBot::AUTO_SHOUTOUT_MAX)) ?></small>
    </label>

    <?php if (($suggestions ?? []) !== []): ?>
        <div class="shoutout-suggestions" data-shoutout-suggestions>
            <div class="shoutout-suggestions-head">
                <strong class="small"><?= e(__('ui.auto_shoutout.suggestions')) ?></strong>
                <button type="button" class="btn small" data-shoutout-add-all><?= e(sprintf(__('ui.auto_shoutout.add_all'), count($suggestions))) ?></button>
            </div>
            <p class="muted small"><?= e(__('ui.auto_shoutout.suggestions_help')) ?></p>
            <div class="chip-filter shoutout-chips">
                <?php foreach ($suggestions as $s): ?>
                    <button type="button" class="chip" data-shoutout-add="<?= e($s['login']) ?>" aria-pressed="false"
                            title="<?= e(sprintf(__('ui.auto_shoutout.suggestion_hint'), $s['times'], fmt_datetime($s['last_at']))) ?>">
                        <span class="chip-plus" aria-hidden="true">+</span> <?= e($s['login']) ?> <small class="muted">×<?= (int) $s['times'] ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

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
