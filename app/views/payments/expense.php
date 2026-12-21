<?php
/**
 * Tambah Pengeluaran (uang keluar, nomor BK): sumber dana -> detail pengeluaran -> ringkasan saldo -> tanggal & keterangan -> simpan.
 * Mengurangi saldo kas/rekening sumber (saldo tidak boleh minus) dan tampil di daftar Pembayaran.
 * @var array $initial {rev, today, banks (id,label,type,saldo), categories, can_master}
 */
$this->set('title', 'Tambah Pengeluaran');
$this->set('heading', 'Tambah Pengeluaran');
$this->set('lead', 'Catat uang keluar dari kas atau rekening. Saldo sumber dana berkurang sebesar nominal pengeluaran dan tidak boleh menjadi minus.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection(); ?>

<form id="pay-form" novalidate autocomplete="off">
    <div class="alert alert-danger mb-4" id="form-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

    <!-- 1 & 2: Sumber dana + detail pengeluaran -->
    <section class="card mb-4">
        <div class="card-body">
            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">1</span><div><h3>Sumber Dana</h3><p>Pilih uang dikeluarkan dari <b>Kas</b> (tunai) atau <b>Rekening</b> bank. Saldo sumber dana berkurang sebesar nominal pengeluaran.</p></div></div>
                <div class="form-grid-3">
                    <div class="field" data-field="source_type">
                        <label class="label" for="f-type">Diambil Dari <span class="req" aria-hidden="true">*</span></label>
                        <select class="select" id="f-type">
                            <option value="">— Pilih Kas / Rekening —</option>
                            <option value="kas">Kas (tunai)</option>
                            <option value="bank">Rekening (bank)</option>
                        </select>
                        <span class="field-error" id="err-source_type"></span>
                    </div>
                    <div class="field span-2" data-field="account_id" id="f-bank-field" hidden>
                        <div class="label-row"><label class="label" for="f-bank" id="f-bank-label">Rekening <span class="req" aria-hidden="true">*</span></label><span id="qa-bank-slot"></span></div>
                        <select class="select" id="f-bank">
                            <option value="">— Pilih rekening —</option>
                            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>" data-type="<?= e($b['type']) ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
                        </select>
                        <span class="hint" id="f-bank-saldo"></span>
                        <span class="hint is-keluar" id="f-bank-empty" hidden>Belum ada sumber dana aktif untuk tipe ini.
                            <?php if ($initial['can_master']): ?><a class="cell-link" href="<?= e(url('/master-data') . '#rekening') ?>">Tambah di Master Data → Kas &amp; Rekening</a><?php else: ?>Minta Super Admin menambahkannya di Master Data.<?php endif; ?></span>
                        <span class="field-error" id="err-account_id"></span>
                    </div>
                </div>
            </div>

            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">2</span><div><h3>Detail Pengeluaran</h3><p>Isi kategori, nominal, dan uraian pengeluaran.</p></div></div>
                <div class="form-grid-3">
                    <div class="field" data-field="category">
                        <label class="label" for="f-category">Kategori Pengeluaran</label>
                        <input class="input" id="f-category" maxlength="60" list="f-cat-list" placeholder="Pilih atau ketik sendiri">
                        <datalist id="f-cat-list"><?php foreach ($initial['categories'] as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?></datalist>
                        <span class="field-error" id="err-category"></span>
                    </div>
                    <div class="field" data-field="amount">
                        <label class="label" for="f-amount">Nominal Pengeluaran <span class="req" aria-hidden="true">*</span></label>
                        <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="f-amount" data-money inputmode="numeric" placeholder="0"></div>
                        <span class="field-error" id="err-amount"></span>
                    </div>
                    <div class="field" data-field="party">
                        <label class="label" for="f-party">Kepada (penerima)</label>
                        <input class="input" id="f-party" maxlength="120" placeholder="Opsional">
                        <span class="field-error" id="err-party"></span>
                    </div>
                    <div class="field span-3" data-field="description">
                        <label class="label" for="f-desc">Uraian Pengeluaran <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="f-desc" maxlength="255" placeholder="Mis. Bayar listrik Desember 2026">
                        <span class="field-error" id="err-description"></span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <div class="pay-summary pay-summary--3 mb-4" id="summary" hidden aria-live="polite">
        <div class="pay-summary-row"><span>Saldo Saat Ini</span><b id="sm-saldo">Rp 0</b></div>
        <div class="pay-summary-row"><span>Pengeluaran Saat Ini</span><b class="is-keluar" id="sm-now">Rp 0</b></div>
        <div class="pay-summary-row"><span>Saldo Setelah Pengeluaran</span><b id="sm-after">Rp 0</b></div>
    </div>

    <!-- 3: tanggal & keterangan -->
    <section class="card">
        <div class="card-body">
            <div class="form-section form-section--stack">
                <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">3</span><div><h3>Tanggal &amp; Keterangan</h3><p>Tanggal uang dikeluarkan (tercetak pada bukti kas keluar) dan catatan opsional.</p></div></div>
                <div class="form-grid-3">
                    <div class="field">
                        <label class="label" for="f-code">Nomor Bukti</label>
                        <input class="input" id="f-code" value="Otomatis saat disimpan" readonly tabindex="-1">
                    </div>
                    <div class="field" data-field="date">
                        <label class="label" for="f-date">Tanggal Transaksi <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" type="date" id="f-date" value="<?= e($initial['today']) ?>" max="<?= e($initial['today']) ?>" min="2000-01-01" required>
                        <span class="field-error" id="err-date"></span>
                    </div>
                    <div class="field" data-field="ref_no">
                        <label class="label" for="f-ref">No. Referensi / Lampiran</label>
                        <input class="input" id="f-ref" maxlength="60" placeholder="Opsional, mis. nomor nota">
                        <span class="field-error" id="err-ref_no"></span>
                    </div>
                    <div class="field span-3" data-field="note">
                        <label class="label" for="f-note">Keterangan Tambahan <span class="muted">(opsional)</span></label>
                        <input class="input" id="f-note" maxlength="255" placeholder="Opsional">
                        <span class="field-error" id="err-note"></span>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-ghost" href="<?= e(url('/pembayaran')) ?>">Batal</a>
                <button type="submit" class="btn btn-primary btn-lg" id="btn-save"><?= icon('check') ?>Simpan Pengeluaran</button>
            </div>
        </div>
    </section>
</form>

<script type="application/json" id="exp-form-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<?php if (!empty($initial['can_master'])): ?><script src="<?= e(asset('js/quick-add.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/payments-expense.js')) ?>" defer></script>
<?php $this->endSection(); ?>
