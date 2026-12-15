<?php
/**
 * The viewer's sign-in on its own (where viewer pages send people): the
 * viewer card, the password some viewers set up, and a way over to the
 * streamer side for whoever landed here by mistake.
 *
 * @var ?array $viewer @var bool $twitch @var ?array $hero
 */
?>
<div class="who-shell who-single">
    <h1 class="who-title"><?= e(__('ui.signin.viewer_title')) ?></h1>

    <?= View::partial('signin/_viewer_card', ['viewer' => $viewer, 'twitch' => $twitch, 'hero' => $hero, 'big' => true]) ?>

    <p class="who-note"><?= e(__('ui.viewer.twitch_identity_only')) ?></p>

    <?php if ($viewer === null): ?>
        <details class="who-password">
            <summary><?= e(__('ui.login.viewer_password')) ?></summary>
            <form method="post" action="<?= e(url('/viewer/signin')) ?>" data-turbo="false">
                <?= Csrf::field() ?>
                <label>
                    <span><?= e(__('ui.login.viewer_who')) ?></span>
                    <input type="text" name="who" autocomplete="username" required>
                </label>
                <label>
                    <span><?= e(__('ui.field.password')) ?></span>
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <button type="submit" class="lp-btn ghost"><?= e(__('ui.action.login')) ?></button>
                <p class="who-note"><?= e(__('ui.login.viewer_password_note')) ?></p>
            </form>
        </details>
    <?php endif; ?>

    <p class="who-other"><?= e(__('ui.signin.are_you_streamer')) ?> <a href="<?= e(url('/login?as=streamer')) ?>" data-turbo="false"><?= e(__('ui.signin.streamer_button')) ?></a></p>
</div>
