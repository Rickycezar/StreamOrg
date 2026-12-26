<?php
/**
 * Signing in with Twitch on the streamers' side with a Twitch account
 * linked to no StreamOrg account: one question per screen, in big plain
 * words (see TwitchLinkController). The Twitch account is always shown
 * on top. On the first questions "I'm a viewer" leads, since most people
 * here only came for prizes or the battle; later it waits at the bottom.
 *
 * @var array $link @var string $step username | password | missing | create | sent
 * @var bool $canReset @var bool $canSign @var string $email
 */
$twitch = '@' . (string) $link['login'];
?>
<div class="login-shell">
    <div class="login-card tf-card tl-card">
        <?php $class = 'login-mark'; $w = 84; $h = 70; require dirname(__DIR__) . '/partials/logo.php'; ?>
        <p class="tl-twitch"><span><?= e(__('ui.twitch_link.twitch_is')) ?></span> <strong><?= e($twitch) ?></strong></p>
        <?php $lead = in_array($step, ['username', 'missing'], true); ?>
        <?php if ($lead): ?>
            <?= View::partial('auth/_viewer_exit', ['lead' => true]) ?>
        <?php endif; ?>

        <?php if ($step === 'username'): ?>
            <h1 class="tf-title"><?= e(__('ui.twitch_link.title')) ?></h1>
            <p class="tf-lead"><?= e(sprintf(__('ui.twitch_link.not_linked'), $twitch)) ?></p>
            <form method="post" action="<?= e(url('/login/twitch/link/username')) ?>" data-turbo="false" data-once>
                <?= Csrf::field() ?>
                <label>
                    <span><?= e(__('ui.twitch_link.your_username')) ?></span>
                    <input type="text" name="username" value="<?= e((string) ($link['username'] ?? $link['wanted'] ?? $link['login'])) ?>" maxlength="32" autocomplete="username" autofocus required>
                </label>
                <button type="submit" class="btn wide"><?= e(__('ui.twitch_link.continue')) ?></button>
            </form>
            <p class="muted small tf-why"><?= e(__('ui.twitch_link.username_help')) ?></p>

        <?php elseif ($step === 'password'): ?>
            <h1 class="tf-title"><?= e(sprintf(__('ui.twitch_link.hello'), (string) $link['username'])) ?></h1>
            <ol class="tf-steps">
                <li><span>1</span><?= e(__('ui.twitch_link.step_password')) ?></li>
                <li><span>2</span><?= e(sprintf(__('ui.twitch_link.step_connect'), $twitch)) ?></li>
                <li><span>3</span><?= e(__('ui.twitch_link.step_done')) ?></li>
            </ol>
            <form method="post" action="<?= e(url('/login/twitch/link/password')) ?>" data-turbo="false" data-once>
                <?= Csrf::field() ?>
                <input type="text" name="username" value="<?= e((string) $link['username']) ?>" autocomplete="username" hidden>
                <label>
                    <span><?= e(sprintf(__('ui.twitch_link.password_of'), (string) $link['username'])) ?></span>
                    <input type="password" name="password" autocomplete="current-password" autofocus required>
                </label>
                <button type="submit" class="btn primary wide"><?= e(__('ui.twitch_link.sign_in_link')) ?></button>
            </form>
            <?php if ($canReset): ?>
                <p class="login-forgot"><a href="<?= e(url('/password/forgot')) ?>"><?= e(__('ui.email_page.forgot_link')) ?></a></p>
            <?php else: ?>
                <p class="muted small tf-why"><?= e(__('ui.twitch_link.no_reset')) ?></p>
            <?php endif; ?>
            <form method="post" action="<?= e(url('/login/twitch/link/step')) ?>" class="tl-other" data-turbo="false">
                <?= Csrf::field() ?>
                <button type="submit" name="to" value="username" class="link-button"><?= e(__('ui.twitch_link.not_me')) ?></button>
            </form>

        <?php elseif ($step === 'missing'): ?>
            <h1 class="tf-title"><?= e(__('ui.twitch_link.missing_title')) ?></h1>
            <p class="tf-lead"><?= e(sprintf(__('ui.twitch_link.missing_text'), (string) $link['wanted'])) ?></p>
            <form method="post" action="<?= e(url('/login/twitch/link/step')) ?>" class="tl-choice" data-turbo="false">
                <?= Csrf::field() ?>
                <button type="submit" name="to" value="username" class="btn wide"><?= e(__('ui.twitch_link.try_other')) ?></button>
                <?php if ($canSign): ?>
                    <p class="tl-or"><?= e(__('ui.twitch_link.or_create')) ?></p>
                    <button type="submit" name="to" value="create" class="btn wide tl-create"><?= e(sprintf(__('ui.twitch_link.create_button'), (string) $link['wanted'])) ?></button>
                <?php else: ?>
                    <p class="muted small tf-why"><?= e(__('ui.twitch_link.signup_closed')) ?></p>
                <?php endif; ?>
            </form>

        <?php elseif ($step === 'create'): ?>
            <h1 class="tf-title"><?= e(sprintf(__('ui.twitch_link.create_title'), (string) $link['wanted'])) ?></h1>
            <p class="tf-lead"><?= e(sprintf(__('ui.twitch_link.create_text'), (string) $link['wanted'], $twitch)) ?></p>
            <form method="post" action="<?= e(url('/login/twitch/link/create')) ?>" data-turbo="false" data-once>
                <?= Csrf::field() ?>
                <input type="text" name="username" value="<?= e((string) $link['wanted']) ?>" autocomplete="username" hidden>
                <label>
                    <span><?= e(__('ui.field.email')) ?></span>
                    <input type="email" name="email" value="<?= e($email) ?>" maxlength="254" autocomplete="email" autofocus required>
                    <small class="muted"><?= e(__('ui.twitch_link.email_hint')) ?></small>
                </label>
                <label>
                    <span><?= e(__('ui.field.password')) ?></span>
                    <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                    <small class="muted"><?= e(__('ui.signup.password_hint')) ?></small>
                </label>
                <label>
                    <span><?= e(__('ui.field.confirm_password')) ?></span>
                    <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
                </label>
                <input type="hidden" name="timezone" value="" data-timezone-guess>
                <label class="inline">
                    <input type="checkbox" name="accept_privacy" value="1" required>
                    <span><?= e(__('ui.signup.accept_before')) ?> <a href="<?= e(url('/privacy')) ?>" target="_blank" rel="noopener"><?= e(__('ui.signup.accept_link')) ?></a></span>
                </label>
                <button type="submit" class="btn primary wide"><?= e(__('ui.twitch_link.create_submit')) ?></button>
            </form>
            <form method="post" action="<?= e(url('/login/twitch/link/step')) ?>" class="tl-other" data-turbo="false">
                <?= Csrf::field() ?>
                <button type="submit" name="to" value="username" class="link-button"><?= e(__('ui.twitch_link.have_account')) ?></button>
            </form>

        <?php else: ?>
            <h1 class="tf-title"><?= e(__('ui.signup.sent_title')) ?></h1>
            <p class="tf-lead"><?= e(sprintf(__('ui.signup.sent_text'), $email)) ?></p>
            <ol class="tf-steps">
                <li><span>1</span><?= e(__('ui.twitch_link.sent_confirm')) ?></li>
                <?php if (!Signups::autoApprove()): ?><li><span>2</span><?= e(__('ui.signup.step_approval')) ?></li><?php endif; ?>
                <li><span><?= Signups::autoApprove() ? 2 : 3 ?></span><?= e(sprintf(__('ui.twitch_link.sent_twitch'), $twitch)) ?></li>
            </ol>
            <a class="btn wide" href="<?= e(url('/login?as=streamer')) ?>"><?= e(__('ui.signup.back_login')) ?></a>
        <?php endif; ?>

        <?php if ($step !== 'sent' && !$lead): ?>
            <?= View::partial('auth/_viewer_exit', ['lead' => false]) ?>
        <?php endif; ?>
    </div>
</div>
