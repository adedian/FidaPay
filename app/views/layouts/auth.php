<?php /** @var string $content */ ?>
<!DOCTYPE html>
<html lang="id"<?= $this->get('intro') ? ' data-intro' : '' ?>>
<head>
    <?php $this->partial('partials/head'); ?>
    <?php if ($this->get('intro')): ?>
    <link rel="stylesheet" href="<?= e(asset('css/intro.css')) ?>">
    <script src="<?= e(asset('js/intro.js')) ?>"></script>
    <?php endif; ?>
</head>
<body>
<?php if ($this->get('intro')) { $this->partial('partials/intro'); } ?>
<div class="auth">
    <aside class="auth-aside">
        <div class="brand">
            <?php $this->partial('partials/brand'); ?>
            <span class="brand-name">FidaPay<?php if (($school = \App\Models\Setting::get('school_name', '')) !== ''): ?><span class="brand-sub"><?= e($school) ?></span><?php endif; ?></span>
        </div>
        <div class="auth-copy">
            <p class="auth-headline">Pembayaran sekolah, tercatat rapi dan tepercaya.</p>
            <p class="auth-sub">Kelola tagihan, catat pembayaran, pantau sisa tagihan setiap santri, dan cetak kuitansi kapan pun dibutuhkan.</p>
        </div>
        <?php $this->partial('partials/auth-visual'); ?>
        <p class="auth-foot">Sistem administrasi pembayaran sekolah</p>
    </aside>
    <main class="auth-main" id="main">
        <div class="auth-card page"><?= $content ?></div>
        <ul class="auth-points" aria-label="Fitur FidaPay">
            <li><span class="auth-point-ico"><?= icon('wallet') ?></span><span><strong>Tagihan &amp; pembayaran</strong>Tercatat rapi tiap transaksi</span></li>
            <li><span class="auth-point-ico"><?= icon('trending-up') ?></span><span><strong>Sisa tagihan</strong>Pantau kapan pun dibutuhkan</span></li>
            <li><span class="auth-point-ico"><?= icon('printer') ?></span><span><strong>Cetak kuitansi</strong>Bukti siap dibagikan</span></li>
        </ul>
        <p class="auth-credit">Dibuat oleh <strong><?= e(config('app.author')) ?></strong></p>
    </main>
</div>
<div class="toast-region" id="toast-region" aria-live="polite"></div>
<script type="application/json" id="flash-data">[]</script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
