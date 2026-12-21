<?php
/** @var string $content */
$user    = auth_user();
$groups  = nav_groups();
$heading = $this->get('heading');
$lead    = $this->get('lead');
$school  = \App\Models\Setting::get('school_name', '');
$back    = $this->get('back', back_target());   // null = halaman utama (Dashboard): topbar menampilkan merek, bukan tombol kembali
$tabs    = mobile_tabs();                        // tab bar bawah (ponsel/tablet)
$tabsOn  = array_filter(array_column($tabs, 'active'));

$flash = [];
foreach (['success' => 'success', 'error' => 'error', 'warning' => 'warning', 'info' => 'success'] as $key => $type) {
    if (($msg = flash($key)) !== null && $msg !== '') {
        $flash[] = ['type' => $type, 'message' => (string) $msg];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <?php $this->partial('partials/head'); ?>
</head>
<body class="app-shell<?= $back ? ' is-inner' : '' ?><?= ($bc = (string) $this->get('bodyClass', '')) !== '' ? ' ' . e($bc) : '' ?>" data-feature-tabungan="<?= feature_enabled('tabungan') ? '1' : '0' ?>">
<a class="skip-link" href="#main">Lewati ke konten</a>

<aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
    <div class="sheet-head" data-sheet-head>
        <span class="sheet-grab" aria-hidden="true"></span>
        <div class="sheet-user">
            <span class="avatar avatar-lg" aria-hidden="true"><?= e(initials((string) $user['name'])) ?></span>
            <span class="sheet-user-meta">
                <b class="truncate"><?= e($user['name']) ?></b>
                <span class="truncate"><?= e(\App\Core\Auth::roleLabel()) ?><?= $school !== '' ? ' · ' . e($school) : '' ?></span>
            </span>
            <button type="button" class="btn btn-ghost btn-icon sheet-close" data-sidebar-toggle aria-label="Tutup menu"><?= icon('x', 'icon-lg') ?></button>
        </div>
    </div>
    <a class="brand" href="<?= e(url('/dashboard')) ?>">
        <?php $this->partial('partials/brand'); ?>
        <span class="brand-name">FidaPay<?php if ($school !== ''): ?><span class="brand-sub"><?= e($school) ?></span><?php endif; ?></span>
    </a>

    <nav class="sidebar-scroll" id="sidebar-nav">
        <?php $this->partial('partials/nav', ['groups' => $groups]); ?>
    </nav>
    <form class="sheet-foot" method="post" action="<?= e(url('/logout')) ?>">
        <?= csrf_field() ?>
        <button type="button" class="btn btn-primary btn-block sheet-install" data-pwa-install hidden><?= icon('download') ?>Pasang aplikasi</button>
        <button type="submit" class="btn btn-secondary btn-block sheet-logout"><?= icon('log-out') ?>Keluar</button>
    </form>
</aside>
<div class="sidebar-overlay" data-sidebar-toggle></div>

<div class="main">
    <header class="topbar">
        <?php if ($back): ?>
            <a class="topbar-back" href="<?= e(url($back['url'])) ?>" data-back aria-label="Kembali ke <?= e($back['label']) ?>"><?= icon('chevron-left', 'icon-lg') ?></a>
            <span class="topbar-title" aria-hidden="true"><?= e((string) ($heading ?: $this->get('title', ''))) ?></span>
        <?php endif; ?>
        <a class="topbar-brand" href="<?= e(url('/dashboard')) ?>" aria-label="FidaPay — ke Dashboard">
            <?php $this->partial('partials/brand'); ?><span class="topbar-brand-name">FidaPay</span>
        </a>
        <button type="button" class="btn btn-ghost btn-icon menu-btn" data-sidebar-toggle aria-expanded="false" aria-controls="sidebar" aria-label="Buka menu">
            <?= icon('menu', 'icon-lg') ?>
        </button>
        <span class="topbar-date"><?= e(hari_id() . ', ' . tanggal_id(date('Y-m-d'))) ?></span>
        <span class="topbar-spacer"></span>
        <?= $this->yieldSection('topbar') ?>

        <div class="dropdown" data-dropdown>
            <button type="button" class="user-btn" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false">
                <span class="avatar" aria-hidden="true"><?= e(initials((string) $user['name'])) ?></span>
                <span class="user-meta">
                    <span class="user-name truncate"><?= e($user['name']) ?></span>
                    <span class="user-role"><?= e(\App\Core\Auth::roleLabel()) ?></span>
                </span>
                <?= icon('chevron-down') ?>
            </button>
            <div class="dropdown-menu" data-dropdown-menu role="menu" hidden>
                <div class="dropdown-head"><b><?= e($user['name']) ?></b><span><?= e($user['email'] ?? $user['username']) ?></span></div>
                <button type="button" class="dropdown-item" role="menuitem" data-pwa-install hidden><?= icon('download') ?>Pasang aplikasi</button>
                <form method="post" action="<?= e(url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="dropdown-item is-danger" role="menuitem"><?= icon('log-out') ?>Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main class="content page" id="main" tabindex="-1">
        <?php if ($back): ?>
            <a class="back-link" href="<?= e(url($back['url'])) ?>" data-back title="Kembali ke <?= e($back['label']) ?>"><?= icon('arrow-left') ?>Kembali</a>
        <?php endif; ?>
        <?php if ($heading): ?>
            <div class="page-head">
                <div>
                    <h1 class="page-title"><?= e($heading) ?></h1>
                    <?php if ($lead): ?><p class="page-lead"><?= e($lead) ?></p><?php endif; ?>
                </div>
                <?php if (($actions = $this->yieldSection('actions')) !== ''): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
            </div>
        <?php endif; ?>
        <?= $content ?>
    </main>
    <footer class="app-credit">FidaPay &middot; dibuat oleh <strong><?= e(config('app.author')) ?></strong></footer>
</div>

<nav class="tabbar" aria-label="Navigasi cepat">
    <?php foreach ($tabs as $t): ?>
        <a class="tbar-item<?= $t['active'] ? ' is-active' : '' ?>" href="<?= e(url($t['path'])) ?>"<?= $t['active'] ? ' aria-current="page"' : '' ?>>
            <span class="tbar-ico"><?= icon($t['icon']) ?></span><span class="tbar-label"><?= e($t['label']) ?></span>
        </a>
    <?php endforeach; ?>
    <button type="button" class="tbar-item tbar-menu<?= $tabsOn ? '' : ' is-active' ?>" data-sidebar-toggle aria-expanded="false" aria-controls="sidebar">
        <span class="tbar-ico"><?= icon('menu') ?></span><span class="tbar-label">Menu</span>
    </button>
</nav>

<div class="toast-region" id="toast-region" aria-live="polite"></div>

<dialog class="modal" id="confirm-dialog" aria-labelledby="confirm-title">
    <form method="dialog">
        <div class="modal-head">
            <span id="confirm-icon" class="modal-icon"></span>
            <h2 id="confirm-title">Konfirmasi</h2>
        </div>
        <div class="modal-body">
            <p id="confirm-message"></p>
            <dl class="summary" id="confirm-details" hidden></dl>
        </div>
        <div class="modal-foot">
            <button type="submit" value="cancel" class="btn btn-secondary" id="confirm-cancel">Batal</button>
            <button type="submit" value="ok" class="btn btn-primary" id="confirm-ok">Ya, lanjutkan</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="flash-data"><?= json_for_script($flash) ?></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/dropdown.js')) ?>" defer></script>
<script src="<?= e(asset('js/mobile.js')) ?>" defer></script>
<?= $this->yieldSection('scripts') ?>
</body>
</html>
