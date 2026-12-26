<?php
/**
 * Signing in: one card that turns over. Its viewer side (prizes, the
 * battle, their look; Twitch, or the password some viewers set up) and
 * its streamer side (username and password, or Twitch once turned on)
 * share the card, and the link that brought the person here decides which
 * side faces up (/login?as=streamer for the streamers' pages, the viewer
 * side otherwise). The corner of each side turns it over, for whoever
 * landed on the wrong one. The turn is two radio buttons and CSS: it
 * works without scripts and by keyboard, and the side facing away cannot
 * be reached.
 *
 * @var string $side 'viewer' | 'streamer' @var string $username @var ?array $viewer
 * @var bool $twitch @var bool $signup @var ?array $hero
 */
$ico      = static fn (string $name): string => View::partial('signin/_icon', ['name' => $name]);
$streamer = $side === 'streamer';
?>
<div class="login-shell who-flip">
    <input type="radio" name="who-side" id="who-side-viewer" class="who-radio" <?= $streamer ? '' : 'checked' ?> aria-label="<?= e(__('ui.signin.viewer_heading')) ?>">
    <input type="radio" name="who-side" id="who-side-streamer" class="who-radio" <?= $streamer ? 'checked' : '' ?> aria-label="<?= e(__('ui.signin.streamer_heading')) ?>">

    <div class="who-scene">
        <div class="who-inner">
            <section class="who-face who-face-front login-card who-viewer" aria-labelledby="who-viewer-title">
                <label class="who-turn" for="who-side-streamer"><?= e(__('ui.signin.flip_to_streamer')) ?><?= $ico('flip') ?></label>

                <div class="who-art" aria-hidden="true">
                    <span class="who-stage">
                        <?php if ($hero !== null): ?><?= View::partial('viewer/_sprite', ['sprite' => $hero, 'side' => null]) ?><?php endif; ?>
                    </span>
                    <span class="who-prize"><?= $ico('gift') ?></span>
                </div>
                <h1 id="who-viewer-title"><?= e(__('ui.signin.viewer_heading')) ?></h1>
                <ul class="who-tags">
                    <li><?= $ico('gift') ?><?= e(__('ui.signin.tag_prizes')) ?></li>
                    <li><?= $ico('sword') ?><?= e(__('ui.signin.tag_battle')) ?></li>
                    <li><?= $ico('star') ?><?= e(__('ui.signin.tag_look')) ?></li>
                </ul>

                <?php if ($viewer !== null): ?>
                    <a class="btn wide twitch-signin" href="<?= e(url('/prizes')) ?>"><?= e(sprintf(__('ui.login.viewer_continue'), $viewer['display_name'] ?: $viewer['twitch_login'])) ?></a>
                <?php elseif ($twitch): ?>
                    <a class="btn wide twitch-signin" href="<?= e(url('/viewer/login?back=/prizes')) ?>" data-turbo="false"><?= $ico('twitch') ?><?= e(__('ui.signin.viewer_button')) ?></a>
                <?php else: ?>
                    <p class="muted small who-off"><?= e(__('ui.message.twitch_not_configured')) ?></p>
                <?php endif; ?>
                <p class="muted small who-note"><?= e(__('ui.viewer.twitch_identity_only')) ?></p>

                <a class="who-small" href="<?= e(url('/me/game/redeem')) ?>"><?= $ico('code') ?><?= e(__('ui.landing.code_link')) ?></a>

                <?php if ($viewer === null): ?>
                    <details class="who-password">
                        <summary><?= e(__('ui.login.viewer_password')) ?></summary>
                        <form method="post" action="<?= e(url('/viewer/signin')) ?>" data-turbo="false" data-once>
                            <?= Csrf::field() ?>
                            <label>
                                <span><?= e(__('ui.login.viewer_who')) ?></span>
                                <input type="text" name="who" autocomplete="username" required>
                            </label>
                            <label>
                                <span><?= e(__('ui.field.password')) ?></span>
                                <input type="password" name="password" autocomplete="current-password" required>
                            </label>
                            <button type="submit" class="btn wide"><?= e(__('ui.action.login')) ?></button>
                            <p class="muted small"><?= e(__('ui.login.viewer_password_note')) ?></p>
                        </form>
                    </details>
                <?php endif; ?>
            </section>

            <section class="who-face who-face-back login-card" aria-labelledby="who-streamer-title">
                <label class="who-turn" for="who-side-viewer"><?= $ico('flip') ?><?= e(__('ui.signin.flip_to_viewer')) ?></label>

                <?php $class = 'login-mark'; $w = 84; $h = 70; require __DIR__ . '/partials/logo.php'; ?>
                <h1 id="who-streamer-title"><?= e(__('ui.signin.streamer_title')) ?></h1>

                <form method="post" action="<?= e(url('/login')) ?>" data-turbo="false" data-once>
                    <?= Csrf::field() ?>
                    <p class="muted login-intro"><?= e(__('ui.login.creator_intro')) ?></p>

                    <label>
                        <span><?= e(__('ui.field.username')) ?></span>
                        <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" <?= $streamer ? 'autofocus' : '' ?> required>
                    </label>

                    <label>
                        <span><?= e(__('ui.field.password')) ?></span>
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>

                    <button type="submit" class="btn primary wide"><?= e(__('ui.signin.streamer_submit')) ?></button>
                    <?php if ($signup): ?>
                        <p class="login-forgot"><a href="<?= e(url('/password/forgot')) ?>"><?= e(__('ui.email_page.forgot_link')) ?></a></p>
                        <p class="login-signup"><?= e(__('ui.signup.no_account')) ?> <a href="<?= e(url('/signup')) ?>"><?= e(__('ui.signup.create_link')) ?></a></p>
                    <?php endif; ?>
                    <?php if ($twitch): ?>
                        <div class="login-or"><span><?= e(__('ui.login.or')) ?></span></div>
                        <a class="btn wide twitch-signin" href="<?= e(url('/viewer/login?back=/dashboard')) ?>" data-turbo="false">
                            <?= $ico('twitch') ?><?= e(__('ui.login.creator_twitch')) ?>
                        </a>
                        <p class="muted small login-note"><?= e(__('ui.login.creator_twitch_note')) ?></p>
                    <?php endif; ?>
                </form>
            </section>
        </div>
    </div>

    <footer class="login-foot who-foot">
        <?php require __DIR__ . '/partials/language_switch.php'; ?>
        <a class="login-privacy" href="<?= e(url('/privacy')) ?>"><?= e(__('ui.privacy.title')) ?></a>
    </footer>
</div>
