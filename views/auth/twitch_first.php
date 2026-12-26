<?php
/**
 * A creator who signed in with Twitch before turning Twitch sign-in on:
 * in big plain words, this once it is their username and password, and
 * from then on Twitch is enough (unless they turned it off on purpose,
 * which only says to use the password). The sign-in form is right here.
 *
 * Forgetting the password only offers a reset when the account has a
 * confirmed e-mail (else only an administrator can help); and "I'm only
 * a viewer" goes to the viewer area instead.
 *
 * @var string $username @var bool $off @var bool $canReset
 */
?>
<div class="login-shell">
    <div class="login-card tf-card">
        <?php $class = 'login-mark'; $w = 84; $h = 70; require dirname(__DIR__) . '/partials/logo.php'; ?>
        <h1 class="tf-title"><?= e(__($off ? 'ui.twitch_first.off_title' : 'ui.twitch_first.title')) ?></h1>

        <?php if ($off): ?>
            <p class="tf-lead"><?= e(__('ui.twitch_first.off_text')) ?></p>
        <?php else: ?>
            <ol class="tf-steps">
                <li><span>1</span><?= e(__('ui.twitch_first.step_password')) ?></li>
                <li><span>2</span><?= e(__('ui.twitch_first.step_twitch')) ?></li>
            </ol>
        <?php endif; ?>

        <form method="post" action="<?= e(url('/login')) ?>" data-turbo="false" data-once>
            <?= Csrf::field() ?>
            <label>
                <span><?= e(__('ui.field.username')) ?></span>
                <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" required>
            </label>
            <label>
                <span><?= e(__('ui.field.password')) ?></span>
                <input type="password" name="password" autocomplete="current-password" autofocus required>
            </label>
            <button type="submit" class="btn primary wide"><?= e(__('ui.action.login')) ?></button>
        </form>

        <p class="muted small tf-why"><?= e(__('ui.twitch_first.why')) ?></p>
        <?php if ($canReset): ?>
            <p class="login-forgot"><a href="<?= e(url('/password/forgot')) ?>"><?= e(__('ui.email_page.forgot_link')) ?></a></p>
        <?php else: ?>
            <p class="muted small tf-why"><?= e(__('ui.twitch_link.no_reset')) ?></p>
        <?php endif; ?>
        <?= View::partial('auth/_viewer_exit') ?>
    </div>
</div>
