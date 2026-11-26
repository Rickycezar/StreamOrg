<?php
/**
 * The <head> of the public pages drawn like the home (the home and the
 * battle draw's page): title and description, the language versions of
 * the address, and what link previews show (an absolute picture, so
 * Discord, WhatsApp and Twitter can load it).
 *
 * @var string $title @var string $description @var string $path this page's address on the site
 * @var callable $asset an asset's address with its version
 */
$base   = rtrim(public_base_url(Lang::locale()), '/');
$ogLang = ['pt-BR' => 'pt_BR', 'en' => 'en_US'];
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="theme-color" content="#060a18">
<?php foreach ((array) Config::get('app.domain_locales', []) as $domain => $locale): ?>
    <link rel="alternate" hreflang="<?= e((string) $locale) ?>" href="https://<?= e((string) $domain) . e($path) ?>">
    <?php if ($locale === 'en'): ?><link rel="alternate" hreflang="x-default" href="https://<?= e((string) $domain) . e($path) ?>"><?php endif; ?>
<?php endforeach; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="StreamOrg">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:url" content="<?= e($base . $path) ?>">
<meta property="og:locale" content="<?= e($ogLang[Lang::locale()] ?? 'en_US') ?>">
<meta property="og:image" content="<?= e($base . '/assets/brand/logo-576.png') ?>">
<meta name="twitter:card" content="summary">
<link rel="icon" href="<?= e(url('/assets/brand/favicon.svg')) ?>" type="image/svg+xml">
<link rel="icon" href="<?= e(url('/favicon.ico')) ?>" sizes="16x16 32x32 48x48">
<link rel="apple-touch-icon" href="<?= e(url('/assets/brand/icon-180.png')) ?>">
<link rel="preload" href="<?= e(url('/assets/vendor/fonts/plus-jakarta-sans-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e($asset('/assets/app.css')) ?>">
<link rel="stylesheet" href="<?= e($asset('/assets/landing.css')) ?>">
<link rel="stylesheet" href="<?= e($asset('/assets/transitions.css')) ?>">
<script src="<?= e($asset('/assets/landing.js')) ?>" defer></script>
