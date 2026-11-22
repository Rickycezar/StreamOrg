<?php
/**
 * The viewer area's tabs: prizes, profile, game profile, redeeming a code
 * and public page.
 * A creator sees them too, for their own viewer side.
 *
 * @var string $active 'prizes' | 'profile' | 'game' | 'redeem' | 'public'
 */
$tabs = ['prizes' => ['/prizes', 'ui.viewer.nav_prizes'], 'profile' => ['/me', 'ui.viewer.nav_profile'], 'game' => ['/me/game', 'ui.viewer.nav_game'], 'redeem' => ['/me/game/redeem', 'ui.viewer.nav_redeem'], 'public' => ['/me/public', 'ui.viewer.nav_public']];
?>
<nav class="vk-tabs" aria-label="<?= e(__('ui.viewer.nav_label')) ?>">
    <?php foreach ($tabs as $key => [$path, $label]): ?>
        <a href="<?= e(url($path)) ?>"<?= $key === $active ? ' class="on" aria-current="page"' : '' ?>><?= e(__($label)) ?></a>
    <?php endforeach; ?>
</nav>
