<?php /** Ilustrasi dekoratif panel kiri halaman login (logo + kartu pembayaran melayang). Hanya tampil di layar lebar. */
$logoV = \App\Services\SettingsService::logoVersion(); ?>
<div class="auth-visual" aria-hidden="true">
    <span class="av-glow"></span>
    <span class="av-ring av-ring--1"></span>
    <span class="av-ring av-ring--2"></span>
    <span class="av-logo">
    <?php if ($logoV !== null): ?>
        <img src="<?= e(url('/brand/logo') . '?v=' . rawurlencode($logoV)) ?>" alt="" width="160" height="160">
    <?php else: ?>
        <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <path d="M7 25V15a9 9 0 0 1 18 0v10"/><path d="M4.5 25h23"/><path d="M12.5 25v-6.5a3.5 3.5 0 0 1 7 0V25"/>
        </svg>
    <?php endif; ?>
    </span>
    <span class="av-chip av-chip--1"><span class="av-chip-ico"><?= icon('circle-check') ?></span><span><b>Lunas</b><i>SPP bulan ini</i></span></span>
    <span class="av-chip av-chip--2"><span class="av-chip-ico"><?= icon('wallet') ?></span><span><b>Pembayaran</b><i>Tercatat otomatis</i></span></span>
    <span class="av-chip av-chip--3"><span class="av-chip-ico"><?= icon('printer') ?></span><span><b>Kuitansi</b><i>Siap dicetak</i></span></span>
</div>
