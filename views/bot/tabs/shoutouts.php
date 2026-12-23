<?php
/**
 * Chat bot → Shoutouts: the channels the bot shouts out on its own when
 * they chat, once per live and only after the stream has run long enough
 * with enough people watching (or past a maximum wait); anyone who
 * raids, when asked; the message (its own, or a shoutout overlay's chat
 * reply); and Twitch's /shoutout, with the
 * option to wait for it on automatic shoutouts.
 *
 * A sentence under the limits says what they mean, kept up to date as
 * they change (data-shoutout-summary, app.js).
 *
 * Suggestions: channels shouted out in the chat lately that are not on
 * the list, added to it with a click (saving still applies them).
 *
 * Locked (every field disabled, and refused on save) while the streamer
 * has no shoutout overlay switched on or their Twitch connection lacks
 * a permission (ChatBot::autoShoutoutLocks), with a button for each.
 *
 * @var array $auto @var list<array> $suggestions @var bool $canTwitch @var bool $ownTwitch @var ?array $channel @var string $bot @var array $locks
 */
$t        = static fn (string $key): string => __('ui.auto_shoutout.' . $key);
$locks  ??= [];
$locked   = $locks !== [];
$botOff   = $channel === null || !$channel['is_enabled'];
$botMod   = ($channel['access'] ?? null) === 'moderator';
$ownTwitch ??= false;
$twitchOk = $ownTwitch || ($canTwitch && $botMod);
$summary  = static function (array $a) use ($t): string {
    [$m, $v, $max] = [(int) $a['min_minutes'], (int) $a['min_viewers'], (int) $a['max_minutes']];

    return match (true) {
        !$a['enabled']       => $t('summary_off'),
        $max < $m            => $t('summary_invalid'),
        $v === 0 || $max === $m => $m === 0 ? $t('summary_now') : sprintf($t('summary_time'), $m),
        $m === 0             => sprintf($t('summary_viewers'), $v, $max),
        default              => sprintf($t('summary_full'), $m, $v, $max),
    };
};
$number = static function (string $name, int $value, int $max, string $unit, int $step = 1): string {
    return '<span class="input-suffix"><input type="number" name="' . $name . '" min="0" max="' . $max . '" step="' . $step . '" value="' . $value . '" required'
        . ' data-shoutout-limit="' . $name . '"><span class="muted">' . e($unit) . '</span></span>';
};
?>
<?php if ($locked): ?>
    <section class="card shoutout-lock" aria-labelledby="shoutout-lock-title">
        <h2 id="shoutout-lock-title"><span aria-hidden="true">🔒</span> <?= e($t('locked_title')) ?></h2>
        <p class="muted small"><?= e($t('locked_intro')) ?></p>
        <ul class="shoutout-lock-steps">
            <?php if (array_key_exists('overlay', $locks)): ?>
                <li>
                    <span><?= e($t($locks['overlay'] === null ? 'locked_overlay' : 'locked_overlay_off')) ?></span>
                    <?php if ($locks['overlay'] === null): ?>
                        <form method="post" action="<?= e(url('/overlays')) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="type" value="shoutout">
                            <button type="submit" class="btn small primary"><?= e($t('locked_overlay_create')) ?></button>
                        </form>
                    <?php else: ?>
                        <a class="btn small primary" href="<?= e(url('/overlays/edit?id=' . $locks['overlay'])) ?>"><?= e($t('locked_overlay_open')) ?></a>
                    <?php endif; ?>
                </li>
            <?php endif; ?>
            <?php if (array_key_exists('permission', $locks)): ?>
                <li>
                    <span><?= e($t('locked_permission')) ?></span>
                    <a class="btn small primary" href="<?= e(url('/profile/twitch/connect')) ?>" data-turbo="false"><?= e($t('locked_permission_fix')) ?></a>
                </li>
            <?php endif; ?>
        </ul>
    </section>
<?php endif; ?>
<form class="card<?= $locked ? ' is-locked' : '' ?>" method="post" action="<?= e(url('/bot/shoutouts')) ?>" data-shoutout-form>
    <?= Csrf::field() ?>
    <div class="card-head">
        <h2><?= e($t('title')) ?></h2>
        <span class="badge <?= $auto['enabled'] ? 'ok' : '' ?>"><?= e($t($auto['enabled'] ? 'state_on' : 'state_off')) ?></span>
    </div>
    <fieldset class="shoutout-body" <?= $locked ? 'disabled' : '' ?>>
    <p class="muted small"><?= e($t('intro')) ?></p>

    <label class="inline">
        <input type="checkbox" name="enabled" value="1" <?= $auto['enabled'] ? 'checked' : '' ?> data-shoutout-enabled>
        <span><?= e($t('enabled')) ?></span>
    </label>

    <fieldset class="inset">
        <legend><?= e($t('list_legend')) ?></legend>

        <label>
            <span><?= e($t('logins')) ?></span>
            <textarea name="logins" rows="5" spellcheck="false" placeholder="amigo_streamer&#10;outro_canal" data-shoutout-list><?= e(implode("\n", $auto['logins'])) ?></textarea>
            <small class="muted"><?= e(sprintf($t('logins_help'), ChatBot::AUTO_SHOUTOUT_MAX)) ?></small>
        </label>

        <?php if (($suggestions ?? []) !== []): ?>
            <div class="shoutout-suggestions" data-shoutout-suggestions>
                <div class="shoutout-suggestions-head">
                    <strong class="small"><?= e($t('suggestions')) ?></strong>
                    <button type="button" class="btn small" data-shoutout-add-all><?= e(sprintf($t('add_all'), count($suggestions))) ?></button>
                </div>
                <p class="muted small"><?= e($t('suggestions_help')) ?></p>
                <div class="chip-filter shoutout-chips">
                    <?php foreach ($suggestions as $s): ?>
                        <button type="button" class="chip" data-shoutout-add="<?= e($s['login']) ?>" aria-pressed="false"
                                title="<?= e(sprintf($t('suggestion_hint'), $s['times'], fmt_datetime($s['last_at']))) ?>">
                            <span class="chip-plus" aria-hidden="true">+</span> <?= e($s['login']) ?> <small class="muted">×<?= (int) $s['times'] ?></small>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid">
            <label>
                <span><?= e($t('min_minutes')) ?></span>
                <?= $number('min_minutes', (int) $auto['min_minutes'], 240, __('ui.label.unit_minutes'), 5) ?>
                <small class="muted"><?= e($t('min_minutes_help')) ?></small>
            </label>
            <label>
                <span><?= e($t('min_viewers')) ?></span>
                <?= $number('min_viewers', (int) $auto['min_viewers'], 100000, $t('unit_viewers')) ?>
                <small class="muted"><?= e($t('min_viewers_help')) ?></small>
            </label>
            <label>
                <span><?= e($t('max_wait')) ?></span>
                <?= $number('max_minutes', (int) $auto['max_minutes'], 480, __('ui.label.unit_minutes'), 5) ?>
                <small class="muted"><?= e($t('max_wait_help')) ?></small>
            </label>
        </div>

        <p class="shoutout-summary small" data-shoutout-summary aria-live="polite"
           data-off="<?= e($t('summary_off')) ?>" data-invalid="<?= e($t('summary_invalid')) ?>" data-now="<?= e($t('summary_now')) ?>"
           data-time="<?= e($t('summary_time')) ?>" data-viewers="<?= e($t('summary_viewers')) ?>" data-full="<?= e($t('summary_full')) ?>"><?= e($summary($auto)) ?></p>
        <p class="muted small"><?= e($t('once_note')) ?></p>
    </fieldset>

    <fieldset class="inset">
        <legend><?= e($t('raid_legend')) ?></legend>
        <label class="inline">
            <input type="checkbox" name="on_raid" value="1" <?= $auto['on_raid'] ? 'checked' : '' ?>>
            <span><?= e($t('on_raid')) ?></span>
        </label>
        <p class="muted small"><?= e($t('raid_help')) ?></p>
    </fieldset>

    <?php $fromOverlay = $auto['message_overlay'] !== null && in_array($auto['message_overlay'], array_column($soOverlays, 'id'), true); ?>
    <label>
        <span><?= e($t('message')) ?></span>
        <select name="message_overlay" data-message-source>
            <option value=""><?= e($t('message_own')) ?></option>
            <?php foreach ($soOverlays as $o): ?>
                <option value="<?= (int) $o['id'] ?>" data-reply="<?= e($o['reply']) ?>" <?= $fromOverlay && $auto['message_overlay'] === $o['id'] ? 'selected' : '' ?>>
                    <?= e(sprintf($t('message_from_overlay'), $o['name'])) ?><?= $o['enabled'] ? '' : ' (' . e($t('overlay_off')) . ')' ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label data-message-own <?= $fromOverlay ? 'hidden' : '' ?>>
        <input type="text" name="message" maxlength="300" value="<?= e($auto['message']) ?>" aria-label="<?= e($t('message')) ?>">
        <small class="muted"><?= e($t('message_help')) ?> {name} {login} {category} {title} · <?= e($t('message_help_both')) ?></small>
    </label>
    <p class="muted small" data-message-preview <?= $fromOverlay ? '' : 'hidden' ?>>
        <?= e($t('message_overlay_help')) ?> <q data-message-preview-text><?= $fromOverlay ? e((string) (array_column($soOverlays, 'reply', 'id')[$auto['message_overlay']] ?? '')) : '' ?></q>
    </p>

    <fieldset class="inset">
        <legend><?= e($t('twitch_legend')) ?></legend>
        <label class="inline">
            <input type="checkbox" name="twitch_shoutout" value="1" <?= $auto['twitch_shoutout'] ? 'checked' : '' ?> data-shoutout-twitch>
            <span><?= e($t('twitch_shoutout')) ?></span>
        </label>
        <p class="muted small"><?= e(sprintf($t('twitch_help'), $bot)) ?></p>

        <div class="shoutout-wait" data-shoutout-wait <?= $auto['twitch_shoutout'] ? '' : 'hidden' ?>>
            <label class="inline">
                <input type="checkbox" name="wait_twitch" value="1" <?= $auto['wait_twitch'] ? 'checked' : '' ?> data-shoutout-wait-box>
                <span><?= e($t('twitch_wait')) ?></span>
            </label>
            <p class="muted small"><?= e($t('twitch_wait_help')) ?></p>
            <p class="notice small" data-shoutout-wait-warning <?= $auto['wait_twitch'] ? '' : 'hidden' ?>><?= e($t('twitch_wait_warning')) ?></p>
            <?php if (!$twitchOk): ?>
                <p class="notice small"><?= e($t('twitch_wait_blocked')) ?></p>
            <?php endif; ?>
        </div>

    </fieldset>

    <?php if ($botOff): ?>
        <p class="notice small"><?= e($t('bot_off')) ?></p>
    <?php endif; ?>

    <div class="card-actions"><button type="submit" class="btn primary"><?= e(__('ui.action.save')) ?></button></div>
    </fieldset>
</form>
