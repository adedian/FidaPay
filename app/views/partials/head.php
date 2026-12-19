<?php /** Dipakai semua layout: meta, CSS, konfigurasi untuk JS. */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="author" content="<?= e(config('app.author')) ?>">
<meta name="theme-color" content="#14532D">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="FidaPay">
<meta name="format-detection" content="telephone=no">
<?php /* use-credentials: manifest ikut membawa cookie. Tanpa ini peramban mengambil manifest TANPA cookie, dan hosting gratis dengan pemeriksaan peramban (InfinityFree: cookie __test) membalas halaman tantangan, bukan JSON, sehingga tombol Pasang tidak muncul. */ ?>
<link rel="manifest" href="<?= e(asset('manifest.webmanifest')) ?>" crossorigin="use-credentials">
<link rel="apple-touch-icon" href="<?= e(asset('img/apple-touch-icon.png')) ?>">
<script src="<?= e(asset('js/pwa.js')) ?>" defer></script>
<title><?= e($this->get('title') ? $this->get('title') . ' — ' . config('app.name') : config('app.name')) ?></title>
<?php if (session_status() === PHP_SESSION_ACTIVE): ?><meta name="csrf-token" content="<?= e(csrf_token()) ?>"><?php endif; ?>
<meta name="base-url" content="<?= e(url('')) ?>">
<meta name="icon-sprite" content="<?= e(asset('icons/sprite.svg')) ?>">
<meta name="sync-interval" content="<?= e(config('app.sync_interval', 5000)) ?>">
<?php $faviconV = \App\Services\SettingsService::logoVersion(); ?>
<?php if ($faviconV !== null): /* ikon tab = logo lembaga yang diunggah di Pengaturan */ ?>
<link rel="icon" type="image/png" href="<?= e(url('/brand/logo') . '?v=' . rawurlencode($faviconV)) ?>">
<?php else: ?>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
<?php endif; ?>
<link rel="preload" href="<?= e(url('assets/fonts/plus-jakarta-sans-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(url('assets/fonts/fraunces-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tokens.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/layout.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/components.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/mobile.css')) ?>" media="(max-width: 1023px)">
