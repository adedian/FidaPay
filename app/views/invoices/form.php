<?php
/**
 * Form Tagihan (tambah & ubah) — form dinamis: kategori dipilih dulu, lalu kolom isian menyesuaikan kategori itu.
 * Tagihan hanya mencatat KEWAJIBAN santri; pembayaran dicatat di menu Pembayaran.
 * @var array $initial {mode, rev, today, month, year, student, invoice, months, categories, category_meta}
 */
$edit = $initial['mode'] === 'edit';
$inv  = $initial['invoice'];
$this->set('title', $edit ? 'Ubah Tagihan' : 'Tambah Tagihan');
$this->set('heading', $edit ? 'Ubah Tagihan' : 'Tambah Tagihan');
$this->set('lead', $edit
    ? 'Perbarui tagihan ' . $inv['code'] . '. Santri dan kategori tidak dapat diubah; pembayaran dikelola di menu Pembayaran.'
    : 'Pilih santri dan kategori; kolom isian menyesuaikan kategori. Tagihan hanya mencatat kewajiban, bukan uang yang diterima.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$years = range((int) $initial['year'] - 5, (int) $initial['year'] + 2);
$typeIcons = ['spp' => 'graduation-cap', 'antar_jemput' => 'car', 'lainnya' => 'package'];
?>

<form class="card" id="inv-form" novalidate autocomplete="off">
    <div class="card-body">
        <div class="alert alert-danger" id="form-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

        <!-- 1. Santri -->
        <div class="form-section form-section--stack">
            <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">1</span><div><h3>Santri</h3><p>Santri diambil dari Master Santri; NIS terisi otomatis.</p></div></div>
            <div class="form-grid-3">
                <div class="field span-2" data-field="student_id">
                    <label class="label" for="f-student">Nama Santri <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="text" id="f-student" placeholder="Cari nama, kelas, NIS, atau ID santri…"<?= $edit ? ' readonly' : ' autofocus' ?>>
                    <span class="field-error" id="err-student_id"></span>
                </div>
                <div class="field">
                    <label class="label" for="f-nis">NIS</label>
                    <input class="input" id="f-nis" readonly placeholder="Otomatis" tabindex="-1">
                </div>
                <div class="field">
                    <label class="label" for="f-kelas">Jenjang &amp; Kelas</label>
                    <input class="input" id="f-kelas" readonly placeholder="Otomatis" tabindex="-1">
                </div>
                <div class="span-3" id="arrears-box" hidden>
                    <div class="alert alert-warning" role="status"><?= icon('triangle-alert') ?><div id="arrears-text"></div></div>
                </div>
            </div>
        </div>

        <!-- 2. Kategori -->
        <div class="form-section form-section--stack">
            <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">2</span><div><h3>Kategori Tagihan</h3><p><?= $edit ? 'Kategori tidak dapat diubah. Hapus tagihan lalu buat ulang bila salah kategori.' : 'Kolom isian di bawah menyesuaikan kategori yang dipilih.' ?></p></div></div>
            <div class="field" data-field="category">
                <div class="label-row"><span class="label" id="cat-label">Kategori</span><span id="qa-cat-slot"></span></div>
                <div class="pay-cats" id="cat-tiles" role="radiogroup" aria-labelledby="cat-label">
                    <?php foreach ($initial['categories'] as $k => $label):
                        $cm = $initial['category_meta'][$k] ?? ['type' => 'lainnya', 'hint' => '']; ?>
                        <button type="button" class="pay-cat" data-cat="<?= e($k) ?>" data-ft="<?= e($cm['type']) ?>" role="radio" aria-checked="false">
                            <span class="pay-cat-ico"><?= icon($typeIcons[$cm['type']] ?? 'receipt') ?></span>
                            <span class="pay-cat-txt"><b><?= e($label) ?></b><small><?= e((string) $cm['hint']) ?></small></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <span class="field-error" id="err-category"></span>
            </div>
        </div>

        <!-- 3. Detail tagihan (berubah menurut kategori) -->
        <div class="form-section form-section--stack" id="detail-section" hidden>
            <div class="form-section-head pay-step"><span class="pay-step-no" aria-hidden="true">3</span><div><h3 id="detail-title">Detail Tagihan</h3><p>Nominal terisi otomatis dari tarif santri bila ada; dapat diubah.</p></div></div>
            <div class="form-grid-3">
                <div class="field span-3" data-field="description" id="g-desc" hidden>
                    <div class="label-row"><label class="label" for="f-desc"><span id="l-desc">Nama / Jenis Tagihan</span> <span class="req" id="r-desc" aria-hidden="true">*</span></label><span id="qa-desc-slot"></span></div>
                    <input class="input" id="f-desc" maxlength="150" list="desc-list" placeholder="Contoh: Biaya kegiatan">
                    <datalist id="desc-list"></datalist>
                    <span class="field-error" id="err-description"></span>
                </div>
                <div class="field" data-field="period_month" id="g-month" hidden>
                    <label class="label" for="f-month"><span id="l-month">Bulan</span> <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="f-month">
                        <?php foreach ($initial['months'] as $n => $b): ?><option value="<?= $n ?>"><?= e($b) ?></option><?php endforeach; ?>
                    </select>
                    <span class="field-error" id="err-period_month"></span>
                </div>
                <div class="field" data-field="period_year" id="g-year" hidden>
                    <label class="label" for="f-year">Tahun <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="f-year">
                        <?php foreach ($years as $y): ?><option value="<?= $y ?>"><?= $y ?></option><?php endforeach; ?>
                    </select>
                    <span class="field-error" id="err-period_year"></span>
                </div>
                <div class="field" data-field="amount_due">
                    <label class="label" for="f-amount">Nominal Tagihan <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input input--money" id="f-amount" data-money placeholder="0"></div>
                    <span class="hint" id="fee-hint" hidden></span>
                    <span class="field-error" id="err-amount_due"></span>
                </div>
                <div class="field" data-field="payment_date">
                    <label class="label" for="f-date">Tanggal Tagihan <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="f-date" value="<?= e($edit ? $inv['date'] : $initial['today']) ?>" min="2000-01-01" required<?= $edit && $inv['siblings'] > 0 ? ' readonly' : '' ?>>
                    <span class="field-error" id="err-payment_date"></span>
                </div>
                <div class="field" data-field="due_date">
                    <label class="label" for="f-due">Jatuh Tempo <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="f-due" min="2000-01-01" required>
                    <span class="field-error" id="err-due_date"></span>
                </div>
                <div class="field span-3" data-field="notes">
                    <label class="label" for="f-notes">Keterangan <span class="muted">(opsional)</span></label>
                    <input class="input" id="f-notes" maxlength="255" placeholder="Catatan untuk tagihan ini">
                    <span class="field-error" id="err-notes"></span>
                </div>
                <div class="span-3" id="dup-box" hidden>
                    <div class="alert alert-danger" role="alert"><?= icon('circle-alert') ?><div id="dup-text"></div></div>
                </div>
            </div>
            <?php if ($edit && $inv['paid'] > 0): ?>
                <p class="hint">Tagihan ini sudah dibayar <b><?= e(rupiah($inv['paid'])) ?></b>; nominal tagihan tidak boleh lebih kecil dari angka tersebut.</p>
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= e(url($edit ? '/tagihan/' . $inv['id'] : '/tagihan')) ?>">Batal</a>
            <?php if (!$edit): ?><button type="button" class="btn btn-secondary" id="btn-reset">Reset</button><?php endif; ?>
            <button type="submit" class="btn btn-primary btn-lg" id="btn-save"><?= icon('check') ?><?= $edit ? 'Simpan Perubahan' : 'Simpan Tagihan' ?></button>
        </div>
    </div>
</form>

<script type="application/json" id="inv-form-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-common.js')) ?>" defer></script>
<?php if (!empty($initial['can_master']) && !$edit): ?><script src="<?= e(asset('js/quick-add.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/invoices-form.js')) ?>" defer></script>
<?php $this->endSection(); ?>
