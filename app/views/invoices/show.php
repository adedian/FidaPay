<?php
/** @var array $initial {rev, invoice, today, months, can_create, can_edit, can_delete, category_meta} */
$inv = $initial['invoice'];
$this->set('title', 'Tagihan ' . $inv['code']);
$this->set('heading', 'Detail Tagihan');
$this->set('lead', 'Kewajiban pembayaran, sisa tagihan, dan riwayat pembayaran yang mengurangi tagihan ini.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
    <?php if ($initial['can_create']): ?><a class="btn btn-primary" id="act-pay" href="<?= e(url('/pembayaran/tambah?student_id=' . $inv['student_id'] . '&item=' . $inv['id'])) ?>" hidden><?= icon('banknote') ?>Bayar Tagihan</a><?php endif; ?>
    <a class="btn btn-secondary" href="<?= e(url('/print/tagihan/' . $inv['id'])) ?>" id="act-print"><?= icon('printer') ?>Cetak</a>
    <?php if ($initial['can_edit']): ?><a class="btn btn-secondary" href="<?= e(url('/tagihan/' . $inv['id'] . '/ubah')) ?>"><?= icon('pencil') ?>Ubah</a><?php endif; ?>
    <?php if ($initial['can_delete']): ?><button type="button" class="btn btn-secondary" id="act-delete"><?= icon('trash') ?>Hapus</button><?php endif; ?>
<?php $this->endSection(); ?>

<div class="alert alert-danger" id="gone" role="alert" hidden><?= icon('circle-alert') ?><div>Tagihan ini telah dihapus oleh pengguna lain. Mengalihkan ke daftar tagihan…</div></div>

<div class="detail-top mb-4" id="detail-top">
    <section class="card" aria-labelledby="ident-title">
        <div class="card-head">
            <div><h2 id="ident-title">Identitas Tagihan</h2><div class="sub" id="d-created"></div></div>
            <span id="d-status"></span>
        </div>
        <div class="card-body">
            <dl class="profile-list">
                <div><dt>Nomor Tagihan</dt><dd id="d-code"></dd></div>
                <div><dt>Tanggal Tagihan</dt><dd id="d-date"></dd></div>
                <div><dt>Nama Santri</dt><dd id="d-student"></dd></div>
                <div><dt>NIS</dt><dd id="d-nis"></dd></div>
                <div><dt>Jenjang &amp; Kelas</dt><dd id="d-kelas"></dd></div>
                <div><dt>Jatuh Tempo</dt><dd id="d-dued"></dd></div>
                <div><dt>Kategori</dt><dd id="d-cat"></dd></div>
                <div><dt>Keterangan Tagihan</dt><dd id="d-detail"></dd></div>
                <div class="span-2"><dt>Catatan</dt><dd id="d-notes"></dd></div>
            </dl>
        </div>
    </section>
    <div class="detail-side">
        <div class="stat stat--hero"><div class="stat-label"><?= icon('wallet') ?>Sisa Tagihan</div><div class="stat-value" id="d-sisa"></div><div class="stat-note" id="d-sisa-note"></div><div class="pay-progress pay-progress--hero" aria-hidden="true"><span id="d-bar"></span></div><div class="stat-note" id="d-pct"></div></div>
        <div class="grid grid-2">
            <div class="stat stat--compact"><div class="stat-label">Total Tagihan</div><div class="stat-value" id="d-due"></div></div>
            <div class="stat stat--compact"><div class="stat-label">Total Terbayar</div><div class="stat-value is-masuk" id="d-paid"></div></div>
        </div>
    </div>
</div>

<section class="card card-flush" id="hist-card" aria-labelledby="hist-title">
    <div class="card-head"><div><h2 id="hist-title">Riwayat Pembayaran Tagihan Ini</h2><div class="sub">Setiap pembayaran tercatat terpisah di menu Pembayaran; pembayaran yang dibatalkan tetap tampil sebagai jejak.</div></div></div>
    <div class="table-wrap detail-scroll" id="hist-wrap">
        <table class="table">
            <thead><tr>
                <th data-stack="title">Tanggal</th>
                <th>Nomor Pembayaran</th>
                <th>Rekening Sumber</th>
                <th class="num">Nominal</th>
                <th>Status</th>
            </tr></thead>
            <tbody id="hist-body"></tbody>
        </table>
    </div>
    <div class="empty" id="hist-empty" hidden>
        <div class="empty-icon"><?= icon('history') ?></div>
        <h3>Belum ada pembayaran</h3>
        <p>Pembayaran dicatat di menu Pembayaran dengan memilih tagihan ini.</p>
    </div>
</section>

<script type="application/json" id="inv-detail-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/detail-nav.js')) ?>" defer></script>
<script src="<?= e(asset('js/invoices-detail.js')) ?>" defer></script>
<?php $this->endSection(); ?>
