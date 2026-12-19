<?php
/** @var array $initial hasil ReceiptService::listing() + can_create/can_void, today, categories, banks, statuses */
$this->set('title', 'Pembayaran');
$this->set('heading', 'Pembayaran');
$this->set('lead', 'Riwayat uang yang diterima dari santri. Setiap pembayaran mengurangi sisa tagihan; rekening sumber hanya informasi pencatatan.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
    <a class="btn btn-secondary" id="btn-print-report" href="<?= e(url('/print/laporan-pembayaran')) ?>" title="Cetak laporan pembayaran sesuai filter yang sedang dipakai"><?= icon('printer') ?>Cetak Laporan</a>
<?php if ($initial['can_create']): ?>
    <a class="btn btn-primary" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Tambah Pembayaran</a>
<?php endif;
$this->endSection(); ?>

<form class="toolbar" id="filters" role="search" autocomplete="off">
    <div class="field field-grow">
        <label class="label" for="f-q">Cari</label>
        <div class="input-icon">
            <?= icon('search') ?>
            <input class="input" type="text" id="f-q" placeholder="Nama santri, NIS, atau nomor transaksi" maxlength="100">
        </div>
    </div>
    <div class="field">
        <label class="label" for="f-bank">Kas / Rekening</label>
        <select class="select" id="f-bank">
            <option value="">Semua</option>
            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-category">Kategori Tagihan</label>
        <select class="select" id="f-category">
            <option value="">Semua</option>
            <?php foreach ($initial['categories'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <button type="button" class="btn btn-secondary toolbar-toggle" id="f-toggle" aria-expanded="false" aria-controls="f-more">
        <?= icon('filter') ?><span>Filter lainnya</span><span class="badge badge-gold" id="f-count" hidden></span>
    </button>
    <div class="toolbar-more" id="f-more">
    <div class="field">
        <label class="label" for="f-status">Status</label>
        <select class="select" id="f-status">
            <option value="">Semua</option>
            <?php foreach ($initial['statuses'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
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

<div class="grid grid-3 hist-stats" aria-label="Ringkasan sesuai filter">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('receipt') ?>Transaksi Berhasil</div><div class="stat-value" id="s-count">0</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Total Diterima</div><div class="stat-value is-masuk" id="s-amount"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('circle-x') ?>Dibatalkan</div><div class="stat-value" id="s-voided">0</div></div>
</div>

<section class="card card-flush mt-4" aria-label="Riwayat pembayaran">
    <div class="table-wrap" id="table-wrap">
        <table class="table table-stack pay-list">
            <thead id="thead"><tr>
                <th data-sort="code" data-stack="title">Nomor Transaksi</th>
                <th data-sort="date">Tanggal</th>
                <th data-sort="name">Nama Santri</th>
                <th>NIS</th>
                <th>Rekening Sumber</th>
                <th data-sort="total" class="num">Total Pembayaran</th>
                <th data-stack="full">Keterangan</th>
                <th>Status</th>
                <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody id="tbody"></tbody>
        </table>
    </div>
    <div class="empty" id="empty" hidden>
        <div class="empty-icon"><?= icon('inbox') ?></div>
        <h3 id="empty-title">Belum ada pembayaran</h3>
        <p id="empty-text">Catat pembayaran santri untuk satu atau beberapa tagihan sekaligus.</p>
        <?php if ($initial['can_create']): ?><a class="btn btn-primary" id="empty-cta" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Tambah Pembayaran</a><?php endif; ?>
    </div>
    <div class="pagination" id="pager"></div>
</section>

<script type="application/json" id="pay-list-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-list.js')) ?>" defer></script>
<?php $this->endSection(); ?>
