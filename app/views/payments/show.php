<?php
/** @var array $initial {rev, payment, today, can_create, can_edit, can_delete} */
$pay = $initial['payment'];
$this->set('title', 'Pembayaran ' . $pay['code']);
$this->set('heading', 'Detail Pembayaran');
$this->set('lead', 'Komponen tagihan, sisa pembayaran, dan riwayat pembayaran/cicilan satu transaksi.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
    <a class="btn btn-secondary" href="<?= e(url('/print/pembayaran/' . $pay['id'])) ?>" id="act-print"><?= icon('printer') ?>Cetak Bukti</a>
    <?php if ($initial['can_edit']): ?><a class="btn btn-secondary" href="<?= e(url('/pembayaran/' . $pay['id'] . '/ubah')) ?>"><?= icon('pencil') ?>Ubah</a><?php endif; ?>
    <?php if ($initial['can_delete']): ?><button type="button" class="btn btn-secondary" id="act-delete"><?= icon('trash') ?>Hapus</button><?php endif; ?>
<?php $this->endSection(); ?>

<div class="alert alert-danger" id="gone" role="alert" hidden><?= icon('circle-alert') ?><div>Transaksi ini telah dihapus oleh pengguna lain. Mengalihkan ke daftar pembayaran…</div></div>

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
                <div><dt>NIS / ID Santri</dt><dd id="d-nis"></dd></div>
                <div><dt>Jenjang &amp; Kelas</dt><dd id="d-kelas"></dd></div>
                <div><dt>Kategori</dt><dd id="d-cats"></dd></div>
                <div class="span-2"><dt>Keterangan</dt><dd id="d-notes"></dd></div>
            </dl>
        </div>
    </section>
    <div class="detail-side">
        <div class="stat stat--hero"><div class="stat-label"><?= icon('wallet') ?>Sisa Pembayaran</div><div class="stat-value" id="d-sisa"></div><div class="stat-note" id="d-sisa-note"></div><div class="pay-progress pay-progress--hero" aria-hidden="true"><span id="d-bar"></span></div><div class="stat-note" id="d-pct"></div></div>
        <div class="grid grid-2">
            <div class="stat stat--compact"><div class="stat-label">Total Tagihan</div><div class="stat-value" id="d-due"></div></div>
            <div class="stat stat--compact"><div class="stat-label">Dibayarkan</div><div class="stat-value is-masuk" id="d-paid"></div></div>
        </div>
    </div>
</div>

<section class="card card-flush mb-4" aria-labelledby="items-title">
    <div class="card-head"><div><h2 id="items-title">Komponen Pembayaran</h2><div class="sub">Catat pembayaran/cicilan pada tiap komponen sampai lunas.</div></div></div>
    <div class="table-wrap" id="items-wrap">
        <table class="table table-stack pay-table">
            <thead><tr>
                <th data-stack="title">Kategori</th>
                <th>Keterangan</th>
                <th class="num">Tagihan</th>
                <th class="num">Dibayar</th>
                <th class="num">Sisa</th>
                <th>Status</th>
                <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody id="items-body"></tbody>
            <tfoot><tr><td colspan="2" class="td-title">Total</td><td class="num" id="t-due"></td><td class="num" id="t-paid"></td><td class="num" id="t-sisa"></td><td colspan="2"></td></tr></tfoot>
        </table>
    </div>
</section>

<section class="card card-flush" aria-labelledby="hist-title">
    <div class="card-head"><div><h2 id="hist-title">Riwayat Pembayaran</h2><div class="sub">Setiap pembayaran/cicilan tercatat terpisah; tidak pernah menimpa catatan sebelumnya.</div></div></div>
    <div class="table-wrap" id="hist-wrap">
        <table class="table table-stack">
            <thead><tr>
                <th data-stack="title">Tanggal</th>
                <th>Komponen</th>
                <th class="num">Nominal</th>
                <th data-stack="full">Catatan</th>
                <th>Dicatat oleh</th>
                <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody id="hist-body"></tbody>
        </table>
    </div>
    <div class="empty" id="hist-empty" hidden>
        <div class="empty-icon"><?= icon('history') ?></div>
        <h3>Belum ada pembayaran tercatat</h3>
        <p>Klik “Catat Pembayaran” pada komponen untuk mencatat pembayaran atau cicilan.</p>
    </div>
</section>

<!-- Dialog: catat pembayaran / cicilan -->
<dialog class="modal modal-lg" id="inst-dialog" aria-labelledby="inst-title">
    <form id="inst-form" novalidate>
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('banknote') ?></span>
            <div><h2 id="inst-title">Catat Pembayaran</h2><div class="muted small" id="inst-sub"></div></div>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="inst-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="preview" id="inst-info" role="status"><span>Sisa tagihan</span><b id="inst-sisa"></b></div>
            <div class="form-grid mt-4">
                <div class="field" data-field="paid_at">
                    <label class="label" for="inst-date">Tanggal Pembayaran <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="inst-date" max="<?= e($initial['today']) ?>" min="2000-01-01" required>
                    <span class="field-error" id="err-paid_at"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="inst-amount">Nominal Dibayarkan <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input input--money" id="inst-amount" data-money placeholder="0" required></div>
                    <div class="chips"><button type="button" class="chip" id="inst-full">Lunasi sisa</button></div>
                    <span class="field-error" id="err-amount"></span>
                </div>
                <div class="field span-2" data-field="note">
                    <label class="label" for="inst-note">Catatan <span class="muted">(opsional)</span></label>
                    <input class="input" id="inst-note" maxlength="255" placeholder="Mis. cicilan ke-2, transfer, dsb.">
                    <span class="field-error" id="err-note"></span>
                </div>
            </div>
            <div class="preview mt-4" id="inst-after" hidden role="status"><span>Sisa setelah pembayaran ini</span><b id="inst-after-v"></b></div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="inst-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="inst-save">Simpan Pembayaran</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="pay-detail-data"><?= json_for_script($initial + ['months' => bulan_list()]) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-detail.js')) ?>" defer></script>
<?php $this->endSection(); ?>
