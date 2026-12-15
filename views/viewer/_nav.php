<?php
/**
 * The viewer area's tabs: prizes, profile, game profile, redeeming a code
 * and public page.
 * A creator sees them too, for their own viewer side.
 *
 * Viewers that channels let into their statistics (as moderators) also
 * get the statistics tab; the clips tab shows once ViewerClips is on.
 *
 * @var string $active 'prizes' | 'profile' | 'game' | 'redeem' | 'public' | 'clips'
 */
$tabs = ['prizes' => ['/prizes', 'ui.viewer.nav_prizes'], 'profile' => ['/me', 'ui.viewer.nav_profile'], 'game' => ['/me/game', 'ui.viewer.nav_game'], 'redeem' => ['/me/game/redeem', 'ui.viewer.nav_redeem'], 'public' => ['/me/public', 'ui.viewer.nav_public']];
$me   = Viewers::current();

if (ViewerClips::enabled()) {
    $tabs['clips'] = ['/me/clips', 'ui.viewer_clips.nav'];
}

if ($me !== null && StatsAccess::granted((string) $me['twitch_user_id']) !== []) {
    $tabs['stats'] = ['/stats', 'ui.stats.title'];
}
?>
<nav class="vk-tabs" aria-label="<?= e(__('ui.viewer.nav_label')) ?>">
    <?php foreach ($tabs as $key => [$path, $label]): ?>
        <a href="<?= e(url($path)) ?>"<?= $key === $active ? ' class="on" aria-current="page"' : '' ?>><?= e(__($label)) ?></a>
    <?php endforeach; ?>
</nav>
