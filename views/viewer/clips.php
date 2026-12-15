<?php
/**
 * Making clips with !clip, as yourself (hidden until ViewerClips is on):
 * what it does, the viewer's authorization on Twitch (not available yet)
 * and the channels whose chat lets them clip.
 *
 * @var array $viewer @var array{authorized: bool, since: ?string} $auth
 * @var list<array{login: string, name: string}> $channels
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

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_clips.how_title')) ?></h2>
        <ol class="vk-clip-steps">
            <li><?= e(__('ui.viewer_clips.step_authorize')) ?></li>
            <li><?= e(__('ui.viewer_clips.step_channel')) ?></li>
            <li><?= sprintf(e(__('ui.viewer_clips.step_type')), '<code>!clip</code>') ?></li>
        </ol>
    </div>

    <div class="vk-panel">
        <h2><?= e(__('ui.viewer_clips.permission_title')) ?></h2>
        <?php if ($auth['authorized']): ?>
            <p class="vk-line"><span class="vk-ok"><?= e(sprintf(__('ui.viewer_clips.authorized_since'), fmt_datetime((string) $auth['since']))) ?></span></p>
        <?php else: ?>
            <p class="vk-help"><?= e(__('ui.viewer_clips.permission_help')) ?></p>
            <button type="button" class="lp-btn pub-twitch small" disabled><?= e(__('ui.viewer_clips.authorize_soon')) ?></button>
        <?php endif; ?>
    </div>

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
