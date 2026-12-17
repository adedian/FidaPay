<?php
/**
 * Form Pembayaran (tambah & ubah) — form dinamis: kategori dipilih dulu, lalu hanya field kategori itu yang tampil.
 * Komponen ditambahkan ke daftar (bisa banyak untuk satu santri), lalu seluruhnya disimpan dalam satu transaksi.
 * @var array $initial {mode, rev, today, month, year, student, payment, months, categories}
 */
$edit = $initial['mode'] === 'edit';
$this->set('title', $edit ? 'Ubah Pembayaran' : 'Tambah Pembayaran');
$this->set('heading', $edit ? 'Ubah Pembayaran' : 'Tambah Pembayaran');
$this->set('lead', $edit
    ? 'Perbarui data transaksi ' . $initial['payment']['code'] . '. Riwayat pembayaran/cicilan dikelola di halaman detail.'
    : 'Pilih santri, lalu tambahkan komponen pembayaran: SPP, antar jemput, dan/atau lain-lain.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$years = range((int) $initial['year'] - 5, (int) $initial['year'] + 2);

/** Kelompok field nominal yang sama di ketiga kategori: Tagihan, Dibayarkan, Sisa (otomatis), Status (otomatis). */
$moneyFields = static function (string $p): void { ?>
    <div class="pay-money span-3">
    <div class="field" data-field="amount_due">
        <label class="label" for="<?= $p ?>-due">Nominal Tagihan <span class="req" aria-hidden="true">*</span></label>
        <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input input--money" id="<?= $p ?>-due" data-k="amount_due" data-money placeholder="0"></div>
        <span class="field-error"></span>
    </div>
    <div class="field" data-field="amount_paid">
        <label class="label" for="<?= $p ?>-paid">Nominal Dibayarkan</label>
        <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input input--money" id="<?= $p ?>-paid" data-k="amount_paid" data-money placeholder="0"></div>
        <div class="chips" role="group" aria-label="Pilihan cepat nominal dibayarkan">
            <button type="button" class="chip" data-pay-all>Bayar penuh</button>
            <button type="button" class="chip" data-pay-none>Belum bayar</button>
        </div>
        <span class="hint" data-k-hint hidden></span>
        <span class="field-error"></span>
    </div>
    <div class="field">
        <span class="label" id="<?= $p ?>-sisa-l">Sisa Pembayaran</span>
        <output class="pay-calc" id="<?= $p ?>-sisa" data-k-sisa aria-labelledby="<?= $p ?>-sisa-l">Rp 0</output>
    </div>
    <div class="field">
        <span class="label" id="<?= $p ?>-status-l">Status Pembayaran</span>
        <span class="pay-calc pay-calc--status" id="<?= $p ?>-status" data-k-status aria-labelledby="<?= $p ?>-status-l" role="status"></span>
    </div>
    </div>
<?php };

$periodFields = static function (string $p) use ($initial, $years): void { ?>
    <div class="field" data-field="period_month">
        <label class="label" for="<?= $p ?>-month">Periode / Bulan <span class="req" aria-hidden="true">*</span></label>
        <select class="select" id="<?= $p ?>-month" data-k="period_month">
            <?php foreach ($initial['months'] as $n => $b): ?><option value="<?= $n ?>"><?= e($b) ?></option><?php endforeach; ?>
        </select>
        <span class="field-error"></span>
    </div>
    <div class="field" data-field="period_year">
        <label class="label" for="<?= $p ?>-year">Tahun <span class="req" aria-hidden="true">*</span></label>
        <select class="select" id="<?= $p ?>-year" data-k="period_year">
            <?php foreach ($years as $y): ?><option value="<?= $y ?>"><?= $y ?></option><?php endforeach; ?>
        </select>
        <span class="field-error"></span>
    </div>
<?php };

$notesField = static function (string $p): void { ?>
    <div class="field span-3" data-field="notes">
        <label class="label" for="<?= $p ?>-notes">Keterangan <span class="muted">(opsional)</span></label>
        <input class="input" id="<?= $p ?>-notes" data-k="notes" maxlength="255" placeholder="Catatan untuk komponen ini">
        <span class="field-error"></span>
    </div>
<?php }; ?>

<form class="card" id="pay-form" novalidate autocomplete="off">
    <div class="card-body">
        <div class="alert alert-danger" id="form-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

        <!-- 1. Identitas pembayaran -->
        <div class="form-section form-section--stack">
            <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">1</span><div><h3>Identitas Pembayaran</h3><p>Santri diambil dari data master santri.</p></div></div>
            <div class="form-grid-3">
                <div class="field" data-field="payment_date">
                    <label class="label" for="f-date">Tanggal Pembayaran <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="f-date" value="<?= e($edit ? $initial['payment']['date'] : $initial['today']) ?>" max="<?= e($initial['today']) ?>" min="2000-01-01" required>
                    <span class="field-error" id="err-payment_date"></span>
                </div>
                <div class="field span-2" data-field="student_id">
                    <label class="label" for="f-student">Nama Santri <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="text" id="f-student" placeholder="Cari nama, kelas, NIS, atau ID santri…"<?= $edit ? ' readonly' : ' autofocus' ?>>
                    <span class="field-error" id="err-student_id"></span>
                </div>
                <div class="field">
                    <label class="label" for="f-nis">NIS / ID Santri</label>
                    <input class="input" id="f-nis" readonly placeholder="Otomatis" tabindex="-1">
                </div>
                <div class="field">
                    <label class="label" for="f-kelas">Jenjang &amp; Kelas</label>
                    <input class="input" id="f-kelas" readonly placeholder="Otomatis" tabindex="-1">
                </div>
                <div class="field">
                    <label class="label" for="f-arrears">Tunggakan saat ini</label>
                    <input class="input" id="f-arrears" readonly placeholder="Otomatis" tabindex="-1">
                </div>
                <div class="field span-3" data-field="notes">
                    <label class="label" for="f-notes">Keterangan Tambahan <span class="muted">(opsional)</span></label>
                    <input class="input" id="f-notes" maxlength="255" placeholder="Mis. dibayar oleh wali santri">
                    <span class="field-error" id="err-notes"></span>
                </div>
                <div class="span-3" id="arrears-box" hidden>
                    <div class="alert alert-warning" role="status"><?= icon('triangle-alert') ?><div id="arrears-text"></div></div>
                </div>
            </div>
        </div>

        <!-- 2. Komposer komponen: form dinamis menurut kategori -->
        <div class="form-section form-section--stack">
            <div class="form-section-head pay-step">
                <span class="pay-step-no" aria-hidden="true">2</span>
                <div>
                    <h3>Komponen Pembayaran</h3>
                    <p>Pilih kategori; kolom isian menyesuaikan. Klik <b>Tambah Pembayaran</b> untuk memasukkannya ke daftar — ulangi untuk komponen lain milik santri yang sama.</p>
                </div>
            </div>

            <div class="field" data-field="category">
                <span class="label" id="cat-label">Kategori Pembayaran</span>
                <div class="pay-cats" id="cat-tiles" role="radiogroup" aria-labelledby="cat-label">
                    <?php $catIcons = ['spp' => 'graduation-cap', 'antar_jemput' => 'car', 'lainnya' => 'package'];
                    $catHints = ['spp' => 'Tagihan bulanan', 'antar_jemput' => 'Layanan transport', 'lainnya' => 'Seragam, buku, dll.'];
                    foreach ($initial['categories'] as $k => $label): ?>
                        <button type="button" class="pay-cat" data-cat="<?= e($k) ?>" role="radio" aria-checked="false">
                            <span class="pay-cat-ico"><?= icon($catIcons[$k] ?? 'receipt') ?></span>
                            <span class="pay-cat-txt"><b><?= e($label) ?></b><small><?= e($catHints[$k] ?? '') ?></small></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <label class="sr-only" for="f-category">Kategori Pembayaran</label>
                <select class="select pay-cat-select" id="f-category" tabindex="-1">
                    <option value="">Pilih kategori pembayaran…</option>
                    <?php foreach ($initial['categories'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </div>

            <div class="pay-composer" id="composer" data-cat="" hidden>
                <div class="pay-composer-head" id="composer-head"></div>

                <!-- SPP -->
                <div class="pay-panel" data-pay-panel="spp" hidden>
                    <div class="form-grid-3">
                        <?php $periodFields('spp'); ?>
                        <?php $moneyFields('spp'); ?>
                        <?php $notesField('spp'); ?>
                    </div>
                </div>

                <!-- Antar Jemput -->
                <div class="pay-panel" data-pay-panel="antar_jemput" hidden>
                    <div class="form-grid-3">
                        <div class="field span-3" data-field="description">
                            <label class="label" for="aj-desc">Jenis / Keterangan Antar Jemput <span class="req" aria-hidden="true">*</span></label>
                            <input class="input" id="aj-desc" data-k="description" maxlength="150" list="aj-desc-list" placeholder="Contoh: Antar-Jemput, Jemput saja, Rute Barat">
                            <datalist id="aj-desc-list"><option value="Antar-Jemput"><option value="Antar saja"><option value="Jemput saja"></datalist>
                            <span class="field-error"></span>
                        </div>
                        <?php $periodFields('aj'); ?>
                        <?php $moneyFields('aj'); ?>
                        <?php $notesField('aj'); ?>
                    </div>
                </div>

                <!-- Lain-lain -->
                <div class="pay-panel" data-pay-panel="lainnya" hidden>
                    <div class="form-grid-3">
                        <div class="field span-3" data-field="description">
                            <label class="label" for="ln-desc">Nama / Jenis Pembayaran <span class="req" aria-hidden="true">*</span></label>
                            <input class="input" id="ln-desc" data-k="description" maxlength="150" list="ln-desc-list" placeholder="Contoh: Biaya kegiatan">
                            <datalist id="ln-desc-list"><option value="Biaya kegiatan"><option value="Biaya perlengkapan"><option value="Biaya pendaftaran"><option value="Biaya administrasi"><option value="Biaya lainnya"></datalist>
                            <span class="field-error"></span>
                        </div>
                        <?php $moneyFields('ln'); ?>
                        <?php $notesField('ln'); ?>
                    </div>
                </div>

                <div class="pay-composer-actions">
                    <button type="button" class="btn btn-primary" id="btn-add"><?= icon('plus') ?><span>Tambah Pembayaran</span></button>
                    <button type="button" class="btn btn-ghost" id="btn-cancel-edit" hidden>Batal ubah</button>
                </div>
            </div>
        </div>

        <!-- 3. Daftar komponen + ringkasan -->
        <div class="form-section form-section--stack">
            <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">3</span><div><h3>Daftar Komponen Pembayaran</h3><p id="items-hint">Belum ada komponen. Seluruh komponen disimpan bersama dalam satu transaksi.</p></div></div>

            <div class="field" data-field="items"><span class="field-error" id="err-items"></span></div>

            <div class="empty pay-empty" id="items-empty">
                <div class="empty-icon"><?= icon('receipt') ?></div>
                <h3>Belum ada komponen</h3>
                <p>Pilih kategori di atas lalu klik Tambah Pembayaran.</p>
            </div>

            <div class="table-wrap" id="items-wrap" hidden>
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
                    <tfoot><tr>
                        <td colspan="2" class="td-title">Total</td>
                        <td class="num" id="t-due"></td><td class="num" id="t-paid"></td><td class="num" id="t-sisa"></td><td colspan="2"></td>
                    </tr></tfoot>
                </table>
            </div>

            <div class="pay-summary" id="pay-summary" aria-label="Ringkasan transaksi" hidden>
                <div class="pay-summary-row"><span>Total Tagihan</span><b id="sum-due">Rp 0</b></div>
                <div class="pay-summary-row"><span>Total Dibayarkan</span><b id="sum-paid" class="is-masuk">Rp 0</b></div>
                <div class="pay-summary-row is-total"><span>Total Sisa</span><b id="sum-sisa">Rp 0</b></div>
                <div class="pay-summary-status" id="sum-status"></div>
                <div class="pay-progress" aria-hidden="true"><span id="sum-bar"></span></div>
            </div>
            <?php if ($edit): ?>
                <p class="hint">Komponen baru yang diberi pembayaran awal dicatat bertanggal hari ini. Nominal dibayar pada komponen yang sudah tersimpan mengikuti riwayat pembayaran (halaman detail); komponen yang sudah memiliki pembayaran tidak dapat dihapus.</p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= e(url($edit ? '/pembayaran/' . $initial['payment']['id'] : '/pembayaran')) ?>">Batal</a>
            <?php if (!$edit): ?><button type="button" class="btn btn-secondary" id="btn-reset">Reset</button><?php endif; ?>
            <button type="submit" class="btn btn-primary btn-lg" id="btn-save"><?= icon('check') ?><?= $edit ? 'Simpan Perubahan' : 'Simpan Transaksi' ?></button>
        </div>
    </div>
</form>

<script type="application/json" id="pay-form-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-form.js')) ?>" defer></script>
<?php $this->endSection(); ?>
