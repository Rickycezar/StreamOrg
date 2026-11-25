<?php
/**
 * "I'm only a viewer": leaves the creators' sign-in for the viewer area,
 * as the viewer Twitch just confirmed.
 */
?>
<form method="post" action="<?= e(url('/login/twitch/viewer')) ?>" class="tl-viewer" data-turbo="false">
    <?= Csrf::field() ?>
    <button type="submit" class="btn ghost wide"><?= e(__('ui.twitch_link.only_viewer')) ?></button>
</form>
