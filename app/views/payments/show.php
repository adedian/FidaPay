<?php
/** @var array $initial {rev, receipt, can_create, can_void, category_meta} */
$r = $initial['receipt'];
$this->set('title', 'Pembayaran ' . $r['code']);
$this->set('heading', 'Detail Pembayaran');
$this->set('lead', 'Rincian tagihan yang dibayar pada transaksi ini beserta sisa setelah pembayaran.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
    <a class="btn btn-secondary" href="<?= e(url('/print/pembayaran/' . $r['id'])) ?>" id="act-print"><?= icon('printer') ?>Cetak Bukti</a>
    <?php if ($initial['can_void']): ?><button type="button" class="btn btn-secondary" id="act-void"><?= icon('circle-x') ?>Batalkan Pembayaran</button><?php endif; ?>
    <?php if (!empty($initial['can_delete'])): ?><button type="button" class="btn btn-secondary btn-danger-ghost" id="act-delete"><?= icon('trash') ?>Hapus Transaksi</button><?php endif; ?>
<?php $this->endSection(); ?>

<div class="alert alert-danger mb-4" id="void-banner" role="status" hidden><?= icon('circle-x') ?><div id="void-text"></div></div>

<div class="detail-top mb-4" id="detail-top">
    <section class="card" aria-labelledby="ident-title">
        <div class="card-head">
            <div><h2 id="ident-title">Identitas Transaksi</h2><div class="sub" id="d-created"></div></div>
            <span id="d-status"></span>
        </div>
        <div class="card-body">
            <dl class="profile-list">
                <div><dt>Nomor Transaksi</dt><dd id="d-code"></dd></div>
                <div><dt>Tanggal Pembayaran</dt><dd id="d-date"></dd></div>
                <div><dt>Nama Santri</dt><dd id="d-student"></dd></div>
                <div><dt>NIS</dt><dd id="d-nis"></dd></div>
                <div><dt>Jenjang &amp; Kelas</dt><dd id="d-kelas"></dd></div>
                <div><dt>Rekening Tujuan</dt><dd id="d-bank"></dd></div>
                <div class="span-2"><dt>Keterangan</dt><dd id="d-notes"></dd></div>
            </dl>
        </div>
    </section>
    <div class="detail-side">
        <div class="stat stat--hero"><div class="stat-label"><?= icon('banknote') ?>Total Pembayaran</div><div class="stat-value" id="d-total"></div><div class="stat-note" id="d-total-note"></div></div>
        <p class="hint">Pembayaran ini menambah saldo rekening tujuan dan tercatat satu kali pada daftar transaksi menu Pembayaran. Dibatalkan atau dihapus, saldo dan sisa tagihan ikut diperbarui.</p>
    </div>
</div>

<section class="card card-flush" id="det-card" aria-labelledby="det-title">
    <div class="card-head"><div><h2 id="det-title">Rincian Tagihan yang Dibayar</h2><div class="sub">Sisa setelah pembayaran dihitung pada saat transaksi ini dicatat.</div></div></div>
    <div class="table-wrap detail-scroll" id="det-scroll">
        <table class="table pay-list">
            <thead><tr>
                <th data-stack="title">Nomor Tagihan</th>
                <th>Kategori</th>
                <th data-stack="full">Keterangan</th>
                <th class="num">Total Tagihan</th>
                <th class="num">Dibayar</th>
                <th class="num">Sisa Setelah Bayar</th>
                <th>Status Tagihan</th>
            </tr></thead>
            <tbody id="det-body"></tbody>
        </table>
    </div>
</section>

<!-- Dialog: batalkan pembayaran -->
<dialog class="modal" id="void-dialog" aria-labelledby="void-title">
    <form id="void-form" novalidate>
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('circle-x') ?></span>
            <div><h2 id="void-title">Batalkan pembayaran?</h2><div class="muted small">Sisa tagihan dikembalikan. Catatan transaksi tetap tersimpan sebagai jejak audit.</div></div>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="void-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="field" data-field="reason">
                <label class="label" for="void-reason">Alasan pembatalan <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="void-reason" maxlength="255" placeholder="Contoh: salah input nominal" required>
                <span class="field-error" id="err-reason"></span>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="void-cancel">Kembali</button>
            <button type="submit" class="btn btn-danger" id="void-save">Batalkan Pembayaran</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="pay-detail-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/detail-nav.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-detail.js')) ?>" defer></script>
<?php $this->endSection(); ?>
