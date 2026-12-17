<?php
/** @var array $initial  hasil PaymentService::listing() + can_create/edit/delete, months, today, categories, statuses */
$this->set('title', 'Pembayaran');
$this->set('heading', 'Pembayaran');
$this->set('lead', 'Pembayaran SPP, antar jemput, dan lain-lain. Satu transaksi dapat memuat beberapa komponen dan dibayar bertahap.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions');
if ($initial['can_create']): ?>
    <a class="btn btn-primary" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Tambah Pembayaran</a>
<?php endif;
$this->endSection(); ?>

<form class="toolbar" id="filters" role="search" autocomplete="off">
    <div class="field field-grow">
        <label class="label" for="f-q">Cari</label>
        <div class="input-icon">
            <?= icon('search') ?>
            <input class="input" type="search" id="f-q" placeholder="Nama santri, NIS, atau nomor transaksi" maxlength="100">
        </div>
    </div>
    <div class="field">
        <label class="label" for="f-category">Kategori</label>
        <select class="select" id="f-category">
            <option value="">Semua</option>
            <?php foreach ($initial['categories'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-status">Status</label>
        <select class="select" id="f-status">
            <option value="">Semua</option>
            <?php foreach ($initial['statuses'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <button type="button" class="btn btn-secondary toolbar-toggle" id="f-toggle" aria-expanded="false" aria-controls="f-more">
        <?= icon('filter') ?><span>Filter lainnya</span><span class="badge badge-gold" id="f-count" hidden></span>
    </button>
    <div class="toolbar-more" id="f-more">
    <div class="field">
        <label class="label" for="f-month">Periode — Bulan</label>
        <select class="select" id="f-month">
            <option value="">Semua</option>
            <?php foreach ($initial['months'] as $n => $b): ?><option value="<?= $n ?>"><?= e($b) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-year">Periode — Tahun</label>
        <select class="select" id="f-year"><option value="">Semua</option></select>
    </div>
    <div class="field">
        <label class="label" for="f-from">Tanggal dari</label>
        <input class="input" type="date" id="f-from" max="<?= e($initial['today']) ?>">
    </div>
    <div class="field">
        <label class="label" for="f-to">Sampai</label>
        <input class="input" type="date" id="f-to" max="<?= e($initial['today']) ?>">
    </div>
    <div class="toolbar-actions">
        <div class="chips" role="group" aria-label="Rentang tanggal cepat">
            <button type="button" class="chip" data-range="today">Hari ini</button>
            <button type="button" class="chip" data-range="week">7 hari</button>
            <button type="button" class="chip" data-range="month">Bulan ini</button>
        </div>
        <button type="button" class="btn btn-ghost" id="f-reset">Atur ulang</button>
    </div>
    </div>
</form>

<div class="grid grid-4 hist-stats" aria-label="Ringkasan sesuai filter">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('receipt') ?>Transaksi</div><div class="stat-value" id="s-count">0</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('file-text') ?>Total Tagihan</div><div class="stat-value" id="s-due"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Total Dibayarkan</div><div class="stat-value is-masuk" id="s-paid"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('wallet') ?>Sisa Pembayaran</div><div class="stat-value" id="s-sisa"></div></div>
</div>

<section class="card card-flush mt-4" aria-label="Daftar transaksi pembayaran">
    <div class="table-wrap" id="table-wrap">
        <table class="table table-stack pay-list">
            <thead id="thead"><tr>
                <th data-sort="code" data-stack="title">Nomor</th>
                <th data-sort="date">Tanggal</th>
                <th data-sort="name">Nama Santri</th>
                <th>NIS / ID</th>
                <th>Kategori</th>
                <th data-sort="due" class="num">Total Tagihan</th>
                <th data-sort="paid" class="num">Dibayarkan</th>
                <th data-sort="sisa" class="num">Sisa</th>
                <th>Status</th>
                <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody id="tbody"></tbody>
        </table>
    </div>
    <div class="empty" id="empty" hidden>
        <div class="empty-icon"><?= icon('inbox') ?></div>
        <h3 id="empty-title">Belum ada transaksi pembayaran</h3>
        <p id="empty-text">Catat pembayaran SPP, antar jemput, atau pembayaran lain untuk santri.</p>
        <?php if ($initial['can_create']): ?><a class="btn btn-primary" id="empty-cta" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Tambah Pembayaran</a><?php endif; ?>
    </div>
    <div class="pagination" id="pager"></div>
</section>

<script type="application/json" id="pay-list-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-list.js')) ?>" defer></script>
<?php $this->endSection(); ?>
