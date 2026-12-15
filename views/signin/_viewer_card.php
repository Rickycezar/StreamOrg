<?php
/**
 * The viewer's way in: the game's hero next to a prize, three words for
 * what is inside (prizes, the battle, your look) and the Twitch button —
 * or, when they are already in, a button to carry on.
 *
 * @var ?array $viewer @var bool $twitch @var ?array $hero @var bool $big
 */
$ico = static fn (string $name): string => View::partial('signin/_icon', ['name' => $name]);
?>
<section class="who-card who-viewer<?= !empty($big) ? ' is-big' : '' ?>" aria-labelledby="who-viewer-title">
    <div class="who-art" aria-hidden="true">
        <span class="who-stage">
            <?php if ($hero !== null): ?><?= View::partial('viewer/_sprite', ['sprite' => $hero, 'side' => null]) ?><?php endif; ?>
        </span>
        <span class="who-prize"><?= $ico('gift') ?></span>
    </div>
    <h2 id="who-viewer-title"><?= e(__('ui.signin.viewer_heading')) ?></h2>
    <ul class="who-tags">
        <li><?= $ico('gift') ?><?= e(__('ui.signin.tag_prizes')) ?></li>
        <li><?= $ico('sword') ?><?= e(__('ui.signin.tag_battle')) ?></li>
        <li><?= $ico('star') ?><?= e(__('ui.signin.tag_look')) ?></li>
    </ul>
    <?php if ($viewer !== null): ?>
        <a class="lp-btn primary who-go" href="<?= e(url('/prizes')) ?>"><?= e(sprintf(__('ui.login.viewer_continue'), $viewer['display_name'] ?: $viewer['twitch_login'])) ?></a>
    <?php elseif ($twitch): ?>
        <a class="lp-btn pub-twitch who-go" href="<?= e(url('/viewer/login?back=/prizes')) ?>" data-turbo="false"><?= $ico('twitch') ?><?= e(__('ui.signin.viewer_button')) ?></a>
    <?php else: ?>
        <p class="who-off"><?= e(__('ui.message.twitch_not_configured')) ?></p>
    <?php endif; ?>
    <a class="who-small" href="<?= e(url('/me/game/redeem')) ?>"><?= $ico('code') ?><?= e(__('ui.landing.code_link')) ?></a>
</section>
