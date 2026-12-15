<?php
/**
 * The battle draw's public page (/sorteio-batalha): what the game is, in
 * three steps, a live preview of a victory finale, the free version
 * (the public game, no account) and what a StreamOrg account adds. Drawn
 * like the home page, always dark.
 *
 * @var bool $signedIn @var ?array $viewer a signed-in viewer (only when no streamer is signed in) @var bool $signup @var string $game the public game's address @var string $path
 */
$asset = static fn (string $path): string => url($path) . '?v=' . (@filemtime(dirname(__DIR__) . '/public' . $path) ?: 0);
$arrow = '<svg class="lp-btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
?>
<!DOCTYPE html>
<html lang="<?= e(Lang::locale()) ?>" data-theme="dark">
<head>
    <?= View::partial('partials/landing_head', ['title' => __('ui.landing.battle_title') . ' · StreamOrg', 'description' => __('ui.landing.battle_lead'), 'path' => $path, 'asset' => $asset]) ?>
</head>
<body class="landing">

<header class="landing-bar">
    <a class="brand" href="<?= e(url('/')) ?>">
        <?php require __DIR__ . '/partials/logo.php'; ?>
        <span class="brand-word">Stream<b>Org</b></span>
    </a>
    <div class="landing-bar-actions">
        <?php if (!$signedIn) { require __DIR__ . '/partials/language_switch.php'; } ?>
        <?php if ($viewer !== null): ?>
            <a class="lp-btn viewer small" href="<?= e(url('/prizes')) ?>" data-turbo="false"><?= e(sprintf(__('ui.login.viewer_continue'), $viewer['display_name'] ?: $viewer['twitch_login'])) ?></a>
            <a class="lp-btn ghost small lp-phone-hide" href="<?= e(url('/login?as=streamer')) ?>" data-turbo="false"><?= e(__('ui.signin.streamer_button')) ?></a>
        <?php else: ?>
            <?php if (!$signedIn): ?>
                <a class="lp-bar-link lp-bar-viewer" href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= e(__('ui.landing.header_viewers')) ?></a>
            <?php endif; ?>
            <a class="lp-btn ghost small" href="<?= e(url($signedIn ? '/dashboard' : '/login')) ?>" data-turbo="false"><?= e(__($signedIn ? 'ui.landing.open_app' : 'ui.landing.sign_in')) ?></a>
        <?php endif; ?>
        <?php if ($signup && $viewer === null): ?>
            <a class="lp-btn primary small lp-bar-signup" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= e(__('ui.landing.header_signup')) ?></a>
        <?php endif; ?>
    </div>
</header>

<main class="landing-main lp-battle">
    <section class="lp-battle-hero">
        <div class="lp-copy">
            <span class="lp-eyebrow"><?= e(__('ui.landing.badge')) ?></span>
            <h1><?= e(__('ui.landing.battle_title')) ?></h1>
            <p class="lp-lead"><?= e(__('ui.landing.battle_lead')) ?></p>
            <div class="lp-actions">
                <a class="lp-btn primary" href="<?= e($game) ?>" target="_blank" rel="noopener"><?= $arrow ?><?= e(__('ui.landing.battle_open')) ?></a>
                <?php if ($signup): ?>
                    <a class="lp-btn ghost" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= e(__('ui.landing.signup')) ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="lp-battle-stage" aria-hidden="true">
            <iframe src="<?= e(url('/games/boss-draw/preview.html?' . http_build_query(['finale' => 'sword', 'hero' => 'dwarf', 'scene' => 'graveyard', 'lang' => Lang::locale(), 'loop' => 1, 'mute' => 1, 'replay' => 0]))) ?>"
                    title="" tabindex="-1" sandbox="allow-scripts allow-same-origin"></iframe>
        </div>
    </section>

    <ol class="lp-battle-steps">
        <?php foreach (['join', 'fight', 'win'] as $i => $step): ?>
            <li><span><?= $i + 1 ?></span><p><?= e(__('ui.landing.battle_step_' . $step)) ?></p></li>
        <?php endforeach; ?>
    </ol>

    <section class="lp-battle-ways">
        <article class="lp-feature tone-green">
            <h3><?= e(__('ui.landing.battle_free_title')) ?></h3>
            <p><?= e(__('ui.landing.battle_free_text')) ?></p>
            <a class="lp-feature-link" href="<?= e($game) ?>" target="_blank" rel="noopener"><?= e(__('ui.landing.battle_open')) ?> →</a>
        </article>
        <article class="lp-feature tone-violet">
            <h3><?= e(__('ui.landing.battle_more_title')) ?></h3>
            <p><?= e(__('ui.landing.battle_more_text')) ?></p>
            <?php if ($signup): ?>
                <a class="lp-feature-link" href="<?= e(url('/signup')) ?>" data-turbo="false"><?= e(__('ui.landing.signup')) ?> →</a>
            <?php elseif ($signedIn): ?>
                <a class="lp-feature-link" href="<?= e(url('/giveaways')) ?>" data-turbo="false"><?= e(__('ui.landing.open_app')) ?> →</a>
            <?php endif; ?>
        </article>
    </section>

    <p class="lp-battle-back"><a href="<?= e(url('/')) ?>">← <?= e(__('ui.landing.battle_back')) ?></a></p>
</main>

<footer class="lp-footer">
    <a class="brand" href="<?= e(url('/')) ?>">
        <?php require __DIR__ . '/partials/logo.php'; ?>
        <span class="brand-word">Stream<b>Org</b></span>
    </a>
    <span>© <?= date('Y') ?> StreamOrg · <a href="<?= e(url('/privacy')) ?>" data-turbo="false"><?= e(__('ui.privacy.title')) ?></a>
        · <a href="<?= e(url('/login?as=viewer')) ?>" data-turbo="false"><?= e(__('ui.landing.footer_viewers')) ?></a></span>
    <?php if (contact_email() !== ''): ?>
        <a class="lp-footer-mail" href="mailto:<?= e(contact_email()) ?>"><?= e(contact_email()) ?></a>
    <?php else: ?>
        <span></span>
    <?php endif; ?>
</footer>

</body>
</html>
