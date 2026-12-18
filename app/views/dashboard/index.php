<?php
/** @var array $initial  {tabungan:bool, pembayaran:?array, summary?, activity?, classes?} */
$user  = auth_user();
$first = strtok((string) $user['name'], ' ') ?: (string) $user['name'];
$tabOn = !empty($initial['tabungan']);
$payOn = $initial['pembayaran'] !== null;

$this->set('title', 'Dashboard');
$this->set('heading', salam() . ', ' . $first);
$this->set('lead', $tabOn ? 'Ringkasan pembayaran dan tabungan seluruh santri. Data diperbarui otomatis.' : 'Ringkasan tagihan dan pembayaran seluruh santri. Data diperbarui otomatis.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions');
if ($payOn && can('payments.create')): ?>
    <a class="btn btn-secondary" href="<?= e(url('/tagihan/tambah')) ?>"><?= icon('file-text') ?>Tambah Tagihan</a>
    <a class="btn btn-primary" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Pembayaran Baru</a>
<?php endif;
if ($tabOn && can('savings.create') && nav_ready('/tabungan/tambah')): ?>
    <a class="btn btn-secondary" href="<?= e(url('/tabungan/tambah')) ?>"><?= icon('plus') ?>Tambah Tabungan</a>
<?php endif;
$this->endSection(); ?>

<?php if ($tabOn): /* Tabungan aktif: dashboard Tabungan (lama) tampil di atas, dashboard Pembayaran di bawahnya */ ?>
<section class="dash-section" id="dpanel-tabungan" aria-labelledby="dsec-tabungan">
    <?php if ($payOn): ?><h2 class="dash-section-title" id="dsec-tabungan"><?= icon('banknote') ?>Tabungan</h2><?php endif; ?>
    <?php $this->partial('dashboard/_tabungan', ['initial' => $initial]); ?>
</section>
<?php endif; ?>

<?php if ($payOn): ?>
<section class="dash-section" id="dpanel-pembayaran" aria-labelledby="dsec-pembayaran">
    <?php if ($tabOn): ?><h2 class="dash-section-title" id="dsec-pembayaran"><?= icon('wallet') ?>Pembayaran</h2><?php endif; ?>
    <?php $this->partial('dashboard/_pembayaran', ['initial' => $initial]); ?>
</section>
<?php endif; ?>

<?php if (!$payOn && !$tabOn): ?>
<section class="card"><div class="empty">
    <div class="empty-icon"><?= icon('inbox') ?></div>
    <h3>Belum ada ringkasan untuk ditampilkan</h3>
    <p>Akun Anda belum memiliki akses ke data pembayaran. Hubungi administrator bila diperlukan.</p>
</div></section>
<?php endif; ?>

<script type="application/json" id="dash-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/chart.js')) ?>" defer></script>
<?php if ($tabOn): ?>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard-classes.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard-search.js')) ?>" defer></script>
<?php endif; ?>
<?php if ($payOn): ?>
<?php if (can('master.manage')): $this->partial('partials/account-adjust-dialog', []); endif; ?>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<?php if (can('master.manage')): ?><script src="<?= e(asset('js/account-adjust.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/dashboard-payments.js')) ?>" defer></script>
<?php endif; ?>
<?php $this->endSection(); ?>
