<?php
/**
 * A viewer's profile: the Twitch account they came with, their picture
 * (uploaded, copied from Twitch, or removed), a name of their own, an e-mail (confirmed through a link), and, once it is confirmed, a
 * username and password to sign in without Twitch; at the end, deleting
 * the profile. A creator's viewer side follows their creator account, so
 * for them this only points to it.
 *
 * @var array $viewer @var bool $creator @var bool $mailOn
 */
$confirmed = !empty($viewer['email_verified_at']);
?>
<section class="vk-page">
    <header class="vk-hero">
        <span class="pub-avatar">
            <?php if ($pic = Avatars::viewerUrl($viewer)): ?><img src="<?= e($pic) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div>
            <span class="lp-eyebrow">@<?= e((string) $viewer['twitch_login']) ?></span>
            <h1><?= e(__('ui.viewer.nav_profile')) ?></h1>
        </div>
    </header>
    <?php $active = 'profile'; require __DIR__ . '/_nav.php'; ?>

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_account.twitch_title')) ?></h2>
        <p class="vk-line"><span class="vk-twitch">twitch.tv/<?= e((string) $viewer['twitch_login']) ?></span> <span class="vk-ok"><?= e(__('ui.viewer_account.twitch_linked')) ?></span></p>
        <p class="vk-help"><?= e(__('ui.viewer_account.twitch_help')) ?></p>
    </div>

    <?php if ($creator): ?>
        <div class="vk-panel">
            <h2><?= e(__('ui.viewer_account.creator_title')) ?></h2>
            <p class="vk-help"><?= e(__('ui.viewer_account.creator_help')) ?></p>
            <a class="lp-btn ghost small" href="<?= e(url('/profile')) ?>"><?= e(__('ui.viewer_account.creator_open')) ?></a>
        </div>
    <?php else: ?>
        <?php $own = !empty($viewer['avatar_path']); ?>
        <div class="vk-panel vk-avatar">
            <h2><?= e(__('ui.label.avatar')) ?></h2>
            <div class="vk-avatar-row">
                <span class="pub-avatar vk-avatar-big">
                    <?php if ($pic): ?><img src="<?= e($pic) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
                </span>
                <div class="vk-actions">
                    <form method="post" action="<?= e(url('/me/avatar')) ?>" enctype="multipart/form-data" data-turbo="false">
                        <?= Csrf::field() ?>
                        <label class="lp-btn primary small vk-file">
                            <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" required data-autosubmit-file>
                            <?= e(__($own ? 'ui.action.avatar_change' : 'ui.action.avatar_upload')) ?>
                        </label>
                        <noscript><button type="submit" class="lp-btn ghost small"><?= e(__('ui.action.save')) ?></button></noscript>
                    </form>
                    <form method="post" action="<?= e(url('/me/avatar/twitch')) ?>">
                        <?= Csrf::field() ?>
                        <button type="submit" class="lp-btn pub-twitch small"><?= e(__('ui.action.avatar_twitch')) ?></button>
                    </form>
                    <?php if ($pic): ?>
                        <form method="post" action="<?= e(url('/me/avatar/remove')) ?>">
                            <?= Csrf::field() ?>
                            <button type="submit" class="lp-btn ghost small"><?= e(__('ui.action.avatar_remove')) ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <p class="vk-help"><?= e(__($own || !empty($viewer['avatar_updated_at']) ? 'ui.viewer_account.avatar_help' : 'ui.viewer_account.avatar_help_twitch')) ?></p>
        </div>

        <form class="vk-panel" method="post" action="<?= e(url('/me/name')) ?>">
            <?= Csrf::field() ?>
            <h2><?= e(__('ui.viewer_account.name_title')) ?></h2>
            <label class="vk-field">
                <span><?= e(__('ui.viewer_account.name')) ?></span>
                <input type="text" name="name" maxlength="<?= ViewerAccounts::NAME_MAX ?>" value="<?= e((string) ($viewer['name'] ?? '')) ?>" placeholder="<?= e((string) ($viewer['display_name'] ?: $viewer['twitch_login'])) ?>">
            </label>
            <p class="vk-help"><?= e(__('ui.viewer_account.name_help')) ?></p>
            <button type="submit" class="lp-btn primary small"><?= e(__('ui.action.save')) ?></button>
        </form>

        <form class="vk-panel" method="post" action="<?= e(url('/me/email')) ?>">
            <?= Csrf::field() ?>
            <h2><?= e(__('ui.viewer_account.email_title')) ?></h2>
            <label class="vk-field">
                <span><?= e(__('ui.field.email')) ?>
                    <?php if (!empty($viewer['email'])): ?>
                        <em class="<?= $confirmed ? 'vk-ok' : 'vk-warn' ?>"><?= e(__($confirmed ? 'ui.label.email_verified' : 'ui.label.email_unverified')) ?></em>
                    <?php endif; ?>
                </span>
                <input type="email" name="email" maxlength="254" value="<?= e((string) ($viewer['email'] ?? '')) ?>" autocomplete="email">
            </label>
            <p class="vk-help"><?= e(__($mailOn ? 'ui.viewer_account.email_help' : 'ui.viewer_account.email_off')) ?></p>
            <div class="vk-actions">
                <button type="submit" class="lp-btn primary small"><?= e(__('ui.action.save')) ?></button>
                <?php if (!empty($viewer['email']) && !$confirmed && $mailOn): ?>
                    <button type="submit" class="lp-btn ghost small" formaction="<?= e(url('/me/email/resend')) ?>"><?= e(__('ui.viewer_account.email_resend')) ?></button>
                <?php endif; ?>
            </div>
        </form>

        <form class="vk-panel<?= $confirmed ? '' : ' is-locked' ?>" method="post" action="<?= e(url('/me/login')) ?>" id="login" autocomplete="off">
            <?= Csrf::field() ?>
            <h2><?= e(__('ui.viewer_account.login_title')) ?></h2>
            <?php if (!$confirmed): ?>
                <p class="vk-help"><?= e(__('ui.viewer_account.login_locked')) ?></p>
            <?php else: ?>
                <p class="vk-help"><?= e(__(!empty($viewer['password_hash']) ? 'ui.viewer_account.login_on' : 'ui.viewer_account.login_help')) ?></p>
                <label class="vk-field">
                    <span><?= e(__('ui.field.username')) ?></span>
                    <input type="text" name="username" maxlength="32" pattern="[A-Za-z0-9_.\-]{3,32}" value="<?= e((string) ($viewer['username'] ?? '')) ?>" autocomplete="username" required>
                </label>
                <div class="vk-two">
                    <label class="vk-field">
                        <span><?= e(__('ui.field.new_password')) ?></span>
                        <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                    </label>
                    <label class="vk-field">
                        <span><?= e(__('ui.field.confirm_password')) ?></span>
                        <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
                    </label>
                </div>
                <div class="vk-actions">
                    <button type="submit" class="lp-btn primary small"><?= e(__('ui.action.save')) ?></button>
                    <?php if (!empty($viewer['password_hash'])): ?>
                        <button type="submit" class="lp-btn ghost small" name="remove" value="1" formnovalidate data-confirm="<?= e(__('ui.viewer_account.login_remove_confirm')) ?>"><?= e(__('ui.viewer_account.login_remove')) ?></button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>

        <details class="pub-danger">
            <summary><?= e(__('ui.viewer.delete_title')) ?></summary>
            <p><?= e(__('ui.viewer.delete_explain')) ?></p>
            <form method="post" action="<?= e(url('/viewer/delete')) ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="lp-btn ghost small" data-confirm="<?= e(__('ui.viewer.delete_confirm')) ?>"><?= e(__('ui.viewer.delete_title')) ?></button>
            </form>
        </details>
    <?php endif; ?>
</section>
