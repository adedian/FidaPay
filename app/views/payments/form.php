<?php
/**
 * Tambah Pembayaran (uang masuk). Dua jenis:
 *  - Pembayaran Tagihan Santri: rekening tujuan -> santri -> pilih tagihan -> detail pembayaran -> ringkasan -> simpan (nomor BYR).
 *  - Pemasukan Lain: uang masuk bukan dari tagihan santri (donasi, dll.; nomor BM).
 * Keduanya menambah saldo rekening tujuan dan tampil di daftar Pembayaran.
 * @var array $initial {rev, today, mode, banks, categories_in, ready, student, preselect, category_meta, can_master}
 */
$this->set('title', 'Tambah Pembayaran');
$this->set('heading', 'Tambah Pembayaran');
$this->set('lead', 'Catat uang masuk: pembayaran tagihan santri (sisa tagihan terhitung otomatis) atau pemasukan lain. Saldo rekening tujuan bertambah sebesar nominal yang diterima.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection(); ?>

<div class="mb-4" id="mode-switch">
    <div class="segmented" role="group" aria-label="Jenis pembayaran">
        <button type="button" id="mode-santri" data-mode="santri" aria-pressed="true"><?= icon('receipt') ?> Pembayaran Tagihan Santri</button>
        <button type="button" id="mode-lain" data-mode="lain" aria-pressed="false"><?= icon('banknote') ?> Pemasukan Lain</button>
    </div>
</div>

<form id="pay-form" novalidate autocomplete="off">
    <div class="alert alert-danger mb-4" id="form-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

    <!-- 1 & 2: Rekening sumber + santri -->
    <section class="card mb-4">
        <div class="card-body">
            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">1</span><div><h3>Rekening Tujuan</h3><p>Pilih uang diterima lewat <b>Kas</b> (tunai) atau <b>Rekening</b> bank. Saldo rekening tujuan bertambah sebesar nominal yang dibayarkan.</p></div></div>
                <div class="form-grid-3">
                    <div class="field" data-field="source_type">
                        <label class="label" for="f-type">Diterima Melalui <span class="req" aria-hidden="true">*</span></label>
                        <select class="select" id="f-type">
                            <option value="">— Pilih Kas / Rekening —</option>
                            <option value="kas">Kas (tunai)</option>
                            <option value="bank">Rekening (bank)</option>
                        </select>
                        <span class="field-error" id="err-source_type"></span>
                    </div>
                    <div class="field span-2" data-field="bank_account_id" id="f-bank-field" hidden>
                        <div class="label-row"><label class="label" for="f-bank" id="f-bank-label">Rekening <span class="req" aria-hidden="true">*</span></label><span id="qa-bank-slot"></span></div>
                        <select class="select" id="f-bank">
                            <option value="">— Pilih rekening —</option>
                            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>" data-type="<?= e($b['type']) ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
                        </select>
                        <span class="hint is-keluar" id="f-bank-empty" hidden>Belum ada sumber dana aktif untuk tipe ini.
                            <?php if ($initial['can_master']): ?><a class="cell-link" href="<?= e(url('/master-data') . '#rekening') ?>">Tambah di Master Data → Kas &amp; Rekening</a><?php else: ?>Minta Super Admin menambahkannya di Master Data.<?php endif; ?></span>
                        <span class="field-error" id="err-bank_account_id"></span>
                    </div>
                </div>
            </div>

            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">2</span><div><h3>Santri</h3><p>Pilih santri; tagihan yang belum lunas dimuat otomatis.</p></div></div>
                <div class="form-grid-3">
                    <div class="field span-2" data-field="student_id">
                        <label class="label" for="f-student">Nama Santri <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" type="text" id="f-student" placeholder="Cari nama, kelas, NIS, atau ID santri…">
                        <span class="field-error" id="err-student_id"></span>
                    </div>
                    <div class="field">
                        <label class="label" for="f-nis">NIS</label>
                        <input class="input" id="f-nis" readonly placeholder="Otomatis" tabindex="-1">
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 3: Tagihan santri -->
    <section class="card card-flush mb-4" id="inv-card" aria-labelledby="inv-title" hidden>
        <div class="card-head pay-step">
            <span class="pay-step-no" aria-hidden="true">3</span>
            <div><h2 id="inv-title">TAGIHAN SANTRI</h2><div class="sub">Centang tagihan yang dibayar. Hanya tagihan dengan sisa yang tampil; tagihan lunas tidak dapat dibayar lagi.</div></div>
        </div>
        <div class="field-error mx-4" id="err-lines"></div>
        <div class="table-wrap" id="inv-wrap">
            <table class="table table-stack pay-list">
                <thead><tr>
                    <th class="pay-check"><input type="checkbox" id="chk-all" aria-label="Pilih semua tagihan"></th>
                    <th data-stack="title">Nomor Tagihan</th>
                    <th>Kategori</th>
                    <th data-stack="full">Keterangan</th>
                    <th>Jatuh Tempo</th>
                    <th class="num">Total Tagihan</th>
                    <th class="num">Sudah Dibayar</th>
                    <th class="num">Sisa Tagihan</th>
                </tr></thead>
                <tbody id="inv-body"></tbody>
            </table>
        </div>
        <div class="empty" id="inv-empty" hidden>
            <div class="empty-icon"><?= icon('circle-check') ?></div>
            <h3>Tidak ada tagihan yang belum lunas</h3>
            <p>Santri ini tidak memiliki tagihan dengan sisa. Buat tagihan baru di menu Tagihan bila diperlukan.</p>
            <a class="btn btn-secondary" id="inv-cta" href="<?= e(url('/tagihan/tambah')) ?>"><?= icon('plus') ?>Tambah Tagihan</a>
        </div>
    </section>

    <!-- 4: Detail pembayaran -->
    <section class="card card-flush mb-4" id="det-card" aria-labelledby="det-title" hidden>
        <div class="card-head pay-step">
            <span class="pay-step-no" aria-hidden="true">4</span>
            <div><h2 id="det-title">DETAIL PEMBAYARAN</h2><div class="sub">Nominal terisi sebesar sisa tagihan; ubah bila santri membayar sebagian (cicilan).</div></div>
        </div>
        <div class="table-wrap detail-scroll" id="det-scroll">
            <table class="table pay-list">
                <thead><tr>
                    <th>Tagihan</th>
                    <th class="num">Sisa Tagihan</th>
                    <th class="num">Nominal Dibayar</th>
                    <th class="num">Sisa Setelah Bayar</th>
                    <th class="col-actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="det-body"></tbody>
            </table>
        </div>
        <div class="empty empty--inline" id="det-empty" hidden>
            <p class="muted">Belum ada tagihan di detail pembayaran. Tekan <b>Tambah</b> untuk memilih tagihan yang dibayar.</p>
        </div>
    </section>

    <div class="pay-summary pay-summary--5 mb-4" id="summary" hidden aria-live="polite">
        <div class="pay-summary-row"><span>Total Tagihan Dipilih</span><b id="sm-due">Rp 0</b></div>
        <div class="pay-summary-row"><span>Sudah Dibayar Sebelumnya</span><b id="sm-prev">Rp 0</b></div>
        <div class="pay-summary-row"><span>Total Sisa</span><b id="sm-sisa">Rp 0</b></div>
        <div class="pay-summary-row"><span>Total Pembayaran Saat Ini</span><b class="is-masuk" id="sm-now">Rp 0</b></div>
        <div class="pay-summary-row"><span>Total Sisa Setelah Pembayaran</span><b id="sm-after">Rp 0</b></div>
    </div>

    <!-- 5: tanggal & keterangan -->
    <section class="card" id="fin-card" hidden>
        <div class="card-body">
            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">5</span><div><h3>Tanggal &amp; Keterangan</h3><p>Tanggal uang diterima (tercetak sebagai <b>Dibayar</b> pada bukti pembayaran) dan catatan opsional.</p></div></div>
                <div class="form-grid-3">
                    <div class="field">
                        <label class="label" for="f-code">Nomor Bukti</label>
                        <input class="input" id="f-code" value="Otomatis saat disimpan" readonly tabindex="-1">
                    </div>
                    <div class="field" data-field="payment_date">
                        <label class="label" for="f-date">Tanggal Pembayaran <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" type="date" id="f-date" value="<?= e($initial['today']) ?>" max="<?= e($initial['today']) ?>" min="2000-01-01" required>
                        <span class="field-error" id="err-payment_date"></span>
                    </div>
                    <div class="field" data-field="notes">
                        <label class="label" for="f-notes">Keterangan Tambahan <span class="muted">(opsional)</span></label>
                        <input class="input" id="f-notes" maxlength="255" placeholder="Contoh: dibayar tunai oleh wali santri">
                        <span class="field-error" id="err-notes"></span>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-ghost" href="<?= e(url('/pembayaran')) ?>">Batal</a>
                <button type="submit" class="btn btn-primary btn-lg" id="btn-save"><?= icon('check') ?>Simpan Pembayaran</button>
            </div>
        </div>
    </section>
</form>


<!-- ============ Pemasukan Lain (uang masuk bukan dari tagihan santri) ============ -->
<form id="in-form" novalidate autocomplete="off" hidden>
    <div class="alert alert-danger mb-4" id="in-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
    <?php if (empty($initial['ready'])): ?>
    <div class="alert alert-warning mb-4" role="status"><?= icon('triangle-alert') ?><div>Pemasukan lain butuh migrasi database 014. Jalankan <b>php tools/migrate.php</b>, lalu muat ulang halaman.</div></div>
    <?php endif; ?>
    <section class="card">
        <div class="card-body">
            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true"><?= icon('banknote') ?></span><div><h3>Pemasukan Lain</h3><p>Uang masuk yang <b>bukan</b> pembayaran tagihan santri, mis. donasi atau bantuan. Untuk uang dari santri, gunakan <b>Pembayaran Tagihan Santri</b> agar sisa tagihan ikut berkurang.</p></div></div>
                <div class="form-grid-3">
                    <div class="field">
                        <label class="label" for="in-code">Nomor Bukti</label>
                        <input class="input" id="in-code" value="Otomatis saat disimpan" readonly tabindex="-1">
                    </div>
                    <div class="field" data-field="date">
                        <label class="label" for="in-date">Tanggal Transaksi <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" type="date" id="in-date" value="<?= e($initial['today']) ?>" max="<?= e($initial['today']) ?>" min="2000-01-01">
                        <span class="field-error" id="in-err-date"></span>
                    </div>
                    <div class="field" data-field="account_id">
                        <label class="label" for="in-account">Rekening Tujuan <span class="req" aria-hidden="true">*</span></label>
                        <select class="select" id="in-account">
                            <option value="">— Pilih kas / rekening —</option>
                            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
                        </select>
                        <span class="field-error" id="in-err-account_id"></span>
                    </div>
                    <div class="field" data-field="category">
                        <label class="label" for="in-category">Kategori Pembayaran</label>
                        <input class="input" id="in-category" maxlength="60" list="in-cat-list" placeholder="Pilih atau ketik sendiri">
                        <datalist id="in-cat-list"><?php foreach ($initial['categories_in'] as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
                        <span class="field-error" id="in-err-category"></span>
                    </div>
                    <div class="field" data-field="party">
                        <label class="label" for="in-party">Dari (sumber dana)</label>
                        <input class="input" id="in-party" maxlength="120" placeholder="Opsional">
                        <span class="field-error" id="in-err-party"></span>
                    </div>
                    <div class="field" data-field="amount">
                        <label class="label" for="in-amount">Nominal <span class="req" aria-hidden="true">*</span></label>
                        <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="in-amount" data-money inputmode="numeric" placeholder="0"></div>
                        <span class="field-error" id="in-err-amount"></span>
                    </div>
                    <div class="field span-2" data-field="description">
                        <label class="label" for="in-desc">Uraian Pembayaran <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="in-desc" maxlength="255" placeholder="Mis. Donasi alumni angkatan 2015">
                        <span class="field-error" id="in-err-description"></span>
                    </div>
                    <div class="field" data-field="ref_no">
                        <label class="label" for="in-ref">No. Referensi / Lampiran</label>
                        <input class="input" id="in-ref" maxlength="60" placeholder="Opsional, mis. nomor kuitansi">
                        <span class="field-error" id="in-err-ref_no"></span>
                    </div>
                    <div class="field span-3" data-field="note">
                        <label class="label" for="in-note">Keterangan Tambahan <span class="muted">(opsional)</span></label>
                        <input class="input" id="in-note" maxlength="255" placeholder="Catatan tambahan">
                        <span class="field-error" id="in-err-note"></span>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-ghost" href="<?= e(url('/pembayaran')) ?>">Batal</a>
                <button type="submit" class="btn btn-primary btn-lg" id="in-save"><?= icon('check') ?>Simpan Pembayaran</button>
            </div>
        </div>
    </section>
</form>

<script type="application/json" id="pay-form-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/detail-nav.js')) ?>" defer></script>
<?php if (!empty($initial['can_master'])): ?><script src="<?= e(asset('js/quick-add.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/payments-form.js')) ?>" defer></script>
<?php $this->endSection(); ?>
