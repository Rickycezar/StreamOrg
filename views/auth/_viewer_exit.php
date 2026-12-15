<?php
/**
 * "I'm a viewer": leaves the streamers' sign-in for the viewer area, as
 * the viewer Twitch just confirmed. On the first questions it leads the
 * screen (most people who land here only came for prizes or the battle);
 * further in, it is a quiet way out at the bottom.
 *
 * @var bool $lead
 */
?>
<?php if (!empty($lead)): ?>
    <form method="post" action="<?= e(url('/login/twitch/viewer')) ?>" class="tl-viewer tl-viewer-lead" data-turbo="false">
        <?= Csrf::field() ?>
        <p><?= e(__('ui.twitch_link.viewer_lead')) ?></p>
        <button type="submit" class="btn wide twitch-signin"><?= e(__('ui.twitch_link.only_viewer')) ?></button>
    </form>
    <div class="login-or tl-streamer-split"><span><?= e(__('ui.twitch_link.streamer_split')) ?></span></div>
<?php else: ?>
    <form method="post" action="<?= e(url('/login/twitch/viewer')) ?>" class="tl-viewer" data-turbo="false">
        <?= Csrf::field() ?>
        <button type="submit" class="btn ghost wide"><?= e(__('ui.twitch_link.only_viewer')) ?></button>
    </form>
<?php endif; ?>
