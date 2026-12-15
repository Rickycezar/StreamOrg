<?php
/**
 * The streamer's sign-in: username and password, or the Twitch account
 * they connected once they turned that on. Viewers have their own page
 * (/login?as=viewer), linked at the bottom for whoever landed here.
 *
 * @var string $username @var bool $twitch
 */
?>
<div class="login-shell">
    <div class="login-card">
        <a class="login-back" href="<?= e(url('/login')) ?>" data-turbo="false">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
            <?= e(__('ui.action.back')) ?>
        </a>

        <?php $class = 'login-mark'; $w = 84; $h = 70; require dirname(__DIR__) . '/views/partials/logo.php'; ?>
        <h1><?= e(__('ui.signin.streamer_title')) ?></h1>

        <form method="post" action="<?= e(url('/login')) ?>" data-turbo="false">
            <?= Csrf::field() ?>
            <p class="muted login-intro"><?= e(__('ui.login.creator_intro')) ?></p>

            <label>
                <span><?= e(__('ui.field.username')) ?></span>
                <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus required>
            </label>

            <label>
                <span><?= e(__('ui.field.password')) ?></span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>

            <button type="submit" class="btn primary wide"><?= e(__('ui.signin.streamer_submit')) ?></button>
            <?php if (Mailer::ready()): ?>
                <p class="login-forgot"><a href="<?= e(url('/password/forgot')) ?>"><?= e(__('ui.email_page.forgot_link')) ?></a></p>
                <p class="login-signup"><?= e(__('ui.signup.no_account')) ?> <a href="<?= e(url('/signup')) ?>"><?= e(__('ui.signup.create_link')) ?></a></p>
            <?php endif; ?>
            <?php if ($twitch): ?>
                <div class="login-or"><span><?= e(__('ui.login.or')) ?></span></div>
                <a class="btn wide twitch-signin" href="<?= e(url('/viewer/login?back=/dashboard')) ?>" data-turbo="false">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 3h16v11l-4 4h-4l-3 3v-3H4zM10 8v4M15 8v4"/></svg>
                    <?= e(__('ui.login.creator_twitch')) ?>
                </a>
                <p class="muted small login-note"><?= e(__('ui.login.creator_twitch_note')) ?></p>
            <?php endif; ?>
        </form>

        <p class="login-viewer-way"><?= e(__('ui.signin.are_you_viewer')) ?> <a href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= e(__('ui.signin.viewer_link')) ?></a></p>

        <footer class="login-foot">
            <?php require dirname(__DIR__) . '/views/partials/language_switch.php'; ?>
            <a class="login-privacy" href="<?= e(url('/privacy')) ?>"><?= e(__('ui.privacy.title')) ?></a>
        </footer>
    </div>
</div>
