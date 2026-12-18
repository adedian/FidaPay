<?php
/**
 * Animasi pembuka sebelum halaman login: logo FidaPay + nama merek (nuansa hijau-emas, tenang dan elegan).
 * Hanya tampil bila <html data-intro> (lihat layouts/auth.php) dan pengguna tidak meminta gerak berkurang.
 * Logika ada di assets/js/intro.js, gaya di assets/css/intro.css.
 */
$logoV = \App\Services\SettingsService::logoVersion();
$word  = ['F', 'i', 'd', 'a', 'P', 'a', 'y'];
?>
<div class="intro" id="intro" role="dialog" aria-label="FidaPay">
    <div class="intro-decor" aria-hidden="true">
        <div class="intro-bg"></div>
        <span class="intro-halo"></span>
        <span class="intro-orbit intro-orbit--1"></span>
        <span class="intro-orbit intro-orbit--2"></span>
    </div>

    <div class="intro-stage">
        <div class="intro-logo">
            <svg class="intro-ring" viewBox="0 0 120 120" focusable="false" aria-hidden="true">
                <circle class="ring-track" cx="60" cy="60" r="56"/>
                <circle class="ring-draw" cx="60" cy="60" r="56" pathLength="100"/>
            </svg>
            <span class="intro-mark">
            <?php if ($logoV !== null): ?>
                <img src="<?= e(url('/brand/logo') . '?v=' . rawurlencode($logoV)) ?>" alt="" width="84" height="84">
            <?php else: ?>
                <svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                    <path d="M7 25V15a9 9 0 0 1 18 0v10"/><path d="M4.5 25h23"/><path d="M12.5 25v-6.5a3.5 3.5 0 0 1 7 0V25"/>
                </svg>
            <?php endif; ?>
            </span>
            <span class="intro-shine"></span>
        </div>

        <p class="intro-word" role="img" aria-label="FidaPay">
            <?php foreach ($word as $i => $ch): ?><span class="ch<?= $i >= 4 ? ' ch-pay' : '' ?>" style="--i:<?= $i ?>" aria-hidden="true"><?= $ch ?></span><?php endforeach; ?>
        </p>
        <span class="intro-rule"></span>
        <p class="intro-sub">Administrasi pembayaran sekolah</p>
    </div>
    <button type="button" class="intro-skip" id="intro-skip">Lewati <span aria-hidden="true">›</span></button>
</div>
