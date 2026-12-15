<?php
/**
 * The maintenance page (see Maintenance): drawn like the home page, with
 * the administrator's message or the standard one, a way back home, and
 * the viewer area when it stays open.
 *
 * @var string $message @var bool $viewers
 */
$asset = static fn (string $path): string => url($path) . '?v=' . (@filemtime(dirname(__DIR__) . '/public' . $path) ?: 0);
?>
<!doctype html>
<html lang="<?= e(Lang::locale()) ?>">
<head>
    <?= View::partial('partials/landing_head', ['title' => __('ui.maintenance.page_title') . ' · StreamOrg', 'description' => __('ui.maintenance.default_text'), 'path' => '/', 'asset' => $asset]) ?>
    <meta name="robots" content="noindex">
</head>
<body class="landing">
<main class="maint-page">
    <a class="brand" href="<?= e(url('/')) ?>">
        <?php require __DIR__ . '/partials/logo.php'; ?>
        <span class="brand-word">Stream<b>Org</b></span>
    </a>
    <div class="maint-gear" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-7.9 7.9l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 7.9-7.9z"/></svg>
    </div>
    <h1><?= e(__('ui.maintenance.page_title')) ?></h1>
    <p class="maint-text"><?= nl2br(e($message !== '' ? $message : __('ui.maintenance.default_text'))) ?></p>
    <div class="maint-actions">
        <a class="lp-btn ghost" href="<?= e(url('/')) ?>"><?= e(__('ui.maintenance.home')) ?></a>
        <?php if ($viewers): ?>
            <a class="lp-btn primary" href="<?= e(url('/login?as=viewer')) ?>"><?= e(__('ui.maintenance.viewer_area')) ?></a>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
