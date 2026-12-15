<?php
/**
 * Making clips with !clip, as yourself: how it works, the permission on
 * Twitch (to allow, or to take back), the channels where !clip works for
 * the viewer, and their latest clips.
 *
 * @var array $viewer @var array{authorized: bool, since: ?string, via_channel: bool} $auth
 * @var list<array{login: string, name: string}> $channels @var list<array> $recent @var bool $twitch
 */
?>
<section class="vk-page">
    <header class="vk-hero">
        <span class="pub-avatar">
            <?php if ($pic = Avatars::viewerUrl($viewer)): ?><img src="<?= e($pic) ?>" alt="" referrerpolicy="no-referrer"><?php else: ?><span><?= e(mb_strtoupper(mb_substr((string) $viewer['twitch_login'], 0, 1))) ?></span><?php endif; ?>
        </span>
        <div>
            <span class="lp-eyebrow">@<?= e((string) $viewer['twitch_login']) ?></span>
            <h1><?= e(__('ui.viewer_clips.title')) ?></h1>
        </div>
    </header>
    <?php $active = 'clips'; require __DIR__ . '/_nav.php'; ?>

    <div class="vk-panel" id="permission">
        <h2><?= e(__('ui.viewer_clips.permission_title')) ?></h2>
        <?php if ($auth['authorized']): ?>
            <p class="vk-line"><span class="vk-ok"><?= e(sprintf(__('ui.viewer_clips.authorized_since'), fmt_datetime((string) $auth['since']))) ?></span></p>
            <p class="vk-help"><?= e(__('ui.viewer_clips.authorized_help')) ?></p>
            <form method="post" action="<?= e(url('/me/clips/revoke')) ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="lp-btn ghost small" data-confirm="<?= e(__('ui.viewer_clips.revoke_confirm')) ?>"><?= e(__('ui.viewer_clips.revoke')) ?></button>
            </form>
        <?php elseif ($auth['via_channel']): ?>
            <p class="vk-line"><span class="vk-ok"><?= e(__('ui.viewer_clips.via_channel')) ?></span></p>
        <?php else: ?>
            <p class="vk-help"><?= e(__('ui.viewer_clips.permission_help')) ?></p>
            <?php if ($twitch): ?>
                <a class="lp-btn pub-twitch small" href="<?= e(url('/me/clips/authorize')) ?>" data-turbo="false"><?= e(__('ui.viewer_clips.authorize')) ?></a>
            <?php else: ?>
                <p class="vk-help"><?= e(__('ui.message.twitch_not_configured')) ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_clips.how_title')) ?></h2>
        <ol class="vk-clip-steps">
            <li><?= e(__('ui.viewer_clips.step_authorize')) ?></li>
            <li><?= e(__('ui.viewer_clips.step_channel')) ?></li>
            <li><?= sprintf(e(__('ui.viewer_clips.step_type')), '<code>!clip</code>') ?></li>
        </ol>
        <p class="vk-help"><?= e(__('ui.viewer_clips.limits')) ?></p>
    </div>

    <?php if ($recent !== []): ?>
        <div class="vk-panel">
            <h2><?= e(__('ui.viewer_clips.recent_title')) ?></h2>
            <ul class="vk-clip-channels">
                <?php foreach ($recent as $c): ?>
                    <li><a href="https://clips.twitch.tv/<?= e(rawurlencode((string) $c['clip_id'])) ?>" target="_blank" rel="noopener noreferrer">@<?= e((string) $c['login']) ?></a> <span class="vk-help"><?= e(fmt_datetime((string) $c['created_at'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_clips.channels_title')) ?></h2>
        <?php if ($channels === []): ?>
            <p class="vk-help"><?= e(__('ui.viewer_clips.channels_none')) ?></p>
        <?php else: ?>
            <ul class="vk-clip-channels">
                <?php foreach ($channels as $c): ?>
                    <li><a href="https://www.twitch.tv/<?= e(rawurlencode($c['login'])) ?>" target="_blank" rel="noopener noreferrer"><?= e($c['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
