<?php
/** @var array $initial hasil MutationService::pageData(): rows, summary, accounts, banks, categories, types, filters, can_* */
$this->set('title', 'Pembayaran');
$this->set('heading', 'Pembayaran');
$this->set('lead', 'Semua uang masuk (pembayaran santri & pemasukan lain) dan uang keluar per kas/rekening dalam satu daftar, dihitung dari saldo awal.');
$this->set('bodyClass', 'mut-fit');   // layar lebar: halaman diam, hanya baris tabel yang bergulir (konsep Mutasi Bank di Cashflow MRB)

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
<?php if ($initial['can_create']): ?>
    <a class="btn btn-secondary" id="btn-out" href="<?= e(url('/pembayaran/pengeluaran/tambah')) ?>"><?= icon('arrow-up-right') ?>Tambah Pengeluaran</a>
    <a class="btn btn-primary" id="btn-in" href="<?= e(url('/pembayaran/tambah')) ?>"><?= icon('plus') ?>Tambah Pembayaran</a>
<?php endif;
$this->endSection(); ?>

<section class="mut-accounts" id="mut-accounts" aria-label="Saldo kas dan rekening"></section>

<form class="toolbar mut-filters mut-pin" id="filters" role="search" autocomplete="off">
    <div class="field field-grow">
        <label class="label" for="f-q">Cari</label>
        <div class="input-icon">
            <?= icon('search') ?>
            <input class="input" type="search" id="f-q" placeholder="Uraian, nama santri, NIS, nomor bukti…" maxlength="100">
        </div>
    </div>
    <div class="field">
        <label class="label" for="f-account">Rekening</label>
        <select class="select" id="f-account">
            <option value="">Semua</option>
            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-type">Jenis Transaksi</label>
        <select class="select" id="f-type">
            <option value="">Semua</option>
            <?php foreach ($initial['types'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-from">Dari</label>
        <input class="input" type="date" id="f-from" max="<?= e($initial['today']) ?>">
    </div>
    <div class="field">
        <label class="label" for="f-to">Sampai</label>
        <input class="input" type="date" id="f-to" max="<?= e($initial['today']) ?>">
    </div>
    <div class="mut-apply">
        <button type="button" class="btn btn-secondary" id="f-reset">Reset</button>
    </div>
    <details class="mut-adv" id="f-adv">
        <summary class="btn btn-ghost btn-sm"><?= icon('filter') ?><span>Filter lanjutan</span><span class="badge badge-gold" id="f-count" hidden></span></summary>
        <div class="mut-adv-body">
            <div class="field">
                <label class="label" for="f-code">Nomor Bukti</label>
                <input class="input" type="search" id="f-code" placeholder="Mis. BYR-2026, BK-202612" maxlength="40">
            </div>
            <div class="field">
                <label class="label" for="f-category">Kategori</label>
                <select class="select" id="f-category">
                    <option value="">Semua</option>
                    <?php
                    $groups = [];
                    foreach ($initial['categories']['filter'] as $c) { $groups[$c['group']][] = $c; }
                    foreach ($groups as $g => $items): ?>
                    <optgroup label="<?= e($g) ?>"><?php foreach ($items as $c): ?><option value="<?= e($c['value']) ?>"><?= e($c['label']) ?></option><?php endforeach; ?></optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label class="label" for="f-status">Status</label>
                <select class="select" id="f-status">
                    <option value="semua">Semua (termasuk dibatalkan)</option>
                    <option value="aktif">Berhasil (dihitung ke saldo)</option>
                    <option value="batal">Dibatalkan</option>
                </select>
            </div>
            <div class="chips" role="group" aria-label="Rentang tanggal cepat">
                <button type="button" class="chip" data-range="today">Hari ini</button>
                <button type="button" class="chip" data-range="week">7 hari</button>
                <button type="button" class="chip" data-range="month">Bulan ini</button>
            </div>
        </div>
    </details>
</form>

<section class="card card-flush mut-results" id="mut-results" aria-label="Daftar transaksi">
    <div class="mut-head">
        <div class="mut-head-title">
            <h2>Daftar Transaksi</h2>
            <div class="pay-sum" id="mut-sum" aria-live="polite"></div>
        </div>
        <div class="mut-tools">
            <span class="mut-selbar">
                <span class="mut-sel-count" id="sel-count" aria-live="polite"></span>
                <button type="button" class="mut-sel-clear" id="sel-clear" hidden>Hapus pilihan</button>
                <a class="btn btn-secondary btn-sm" id="btn-print-sel" href="#" aria-disabled="true" title="Centang baris pada tabel, lalu cetak baris yang dipilih"><?= icon('printer') ?>Cetak Detail</a>
            </span>
            <a class="btn btn-secondary btn-sm" id="btn-print-mut" href="<?= e(url('/print/transaksi')) ?>" title="Pratinjau cetak daftar transaksi sesuai filter yang sedang dipakai"><?= icon('printer') ?>Cetak</a>
            <a class="btn btn-secondary btn-sm" id="btn-print-report" href="<?= e(url('/print/laporan-pembayaran')) ?>" title="Laporan enam kolom: pembayaran santri yang diterima, sesuai filter yang sedang dipakai"><?= icon('printer') ?>Laporan Pembayaran</a>
            <?php if ($initial['can_export']): ?>
            <a class="btn btn-secondary btn-sm" id="btn-export-xlsx" href="<?= e(url('/api/payments/export?format=xlsx')) ?>" title="Unduh sesuai filter yang sedang dipakai"><?= icon('download') ?>Excel</a>
            <a class="btn btn-secondary btn-sm" id="btn-export-pdf" href="<?= e(url('/api/payments/export?format=pdf')) ?>" title="Unduh sesuai filter yang sedang dipakai"><?= icon('download') ?>PDF</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-wrap" id="table-wrap">
        <table class="table table-stack mut-list">
            <thead id="thead"><tr>
                <th class="c-no" data-stack="check"><input type="checkbox" id="sel-all" class="mut-check" aria-label="Pilih semua baris di halaman ini"><span class="c-no-h">No.</span></th>
                <th class="c-tgl" data-stack="title"><button type="button" class="th-sort" id="sort-date" title="Urutkan menurut tanggal"><span>Tanggal</span></button></th>
                <th class="c-code">Nomor Bukti</th>
                <th class="c-jenis">Jenis Transaksi</th>
                <th class="c-acc">Rekening</th>
                <th class="c-desc" data-stack="full">Uraian</th>
                <th class="num c-deb" title="Uang masuk">Pemasukan</th>
                <th class="num c-kre" title="Uang keluar">Pengeluaran</th>
                <th class="num c-sal" title="Saldo rekening pada baris itu">Saldo</th>
                <th class="col-actions c-act" data-stack="actions">Aksi</th>
            </tr></thead>
            <tbody id="tbody"></tbody>
        </table>
    </div>
    <div class="empty" id="empty" hidden>
        <div class="empty-icon"><?= icon('inbox') ?></div>
        <h3 id="empty-title">Belum ada transaksi</h3>
        <p id="empty-text">Isi saldo awal rekening di Master Data, lalu catat pembayaran santri atau pengeluaran di sini.</p>
    </div>
    <div class="pagination" id="pager"></div>
</section>

<!-- ============ Dialog: tambah pengeluaran / ubah transaksi kas ============ -->
<dialog class="modal" id="mut-dialog" aria-labelledby="mut-title">
    <form id="mut-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('arrow-up-right') ?></span>
            <h2 id="mut-title">Tambah Pengeluaran</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="mut-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field" data-field="code">
                    <label class="label" for="mut-code">Nomor Bukti</label>
                    <input class="input" id="mut-code" value="Otomatis saat disimpan" readonly tabindex="-1">
                </div>
                <div class="field" data-field="date">
                    <label class="label" for="mut-date">Tanggal Transaksi <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="mut-date" name="date" max="<?= e($initial['today']) ?>">
                    <span class="field-error" id="mut-err-date"></span>
                </div>
                <div class="field span-2" data-field="account_id">
                    <label class="label" for="mut-account" id="mut-account-label">Rekening Sumber <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="mut-account" name="account_id">
                        <option value="">Pilih rekening…</option>
                        <?php foreach ($initial['active_banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
                    </select>
                    <span class="hint" id="mut-saldo"></span>
                    <span class="field-error" id="mut-err-account_id"></span>
                </div>
                <div class="field" data-field="category">
                    <label class="label" for="mut-category" id="mut-category-label">Kategori Pengeluaran</label>
                    <input class="input" id="mut-category" name="category" maxlength="60" list="mut-cat-list" placeholder="Pilih atau ketik sendiri">
                    <datalist id="mut-cat-list"></datalist>
                    <span class="field-error" id="mut-err-category"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="mut-amount" id="mut-amount-label">Nominal Pengeluaran <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="mut-amount" name="amount" data-money inputmode="numeric" placeholder="0"></div>
                    <span class="field-error" id="mut-err-amount"></span>
                </div>
                <div class="field span-2" data-field="description">
                    <label class="label" for="mut-desc" id="mut-desc-label">Uraian Pengeluaran <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="mut-desc" name="description" maxlength="255" placeholder="Mis. Bayar listrik Desember 2026">
                    <span class="field-error" id="mut-err-description"></span>
                </div>
                <div class="field" data-field="party">
                    <label class="label" for="mut-party" id="mut-party-label">Kepada (penerima)</label>
                    <input class="input" id="mut-party" name="party" maxlength="120" placeholder="Opsional">
                    <span class="field-error" id="mut-err-party"></span>
                </div>
                <div class="field" data-field="ref_no">
                    <label class="label" for="mut-ref">No. Referensi / Lampiran</label>
                    <input class="input" id="mut-ref" name="ref_no" maxlength="60" placeholder="Opsional, mis. nomor nota">
                    <span class="field-error" id="mut-err-ref_no"></span>
                </div>
                <div class="field span-2" data-field="note">
                    <label class="label" for="mut-note">Keterangan Tambahan</label>
                    <input class="input" id="mut-note" name="note" maxlength="255" placeholder="Opsional">
                    <span class="field-error" id="mut-err-note"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="mut-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="mut-save">Simpan Pengeluaran</button>
        </div>
    </form>
</dialog>

<!-- ============ Dialog: detail transaksi kas/bank (BM / BK) ============ -->
<dialog class="modal" id="dt-dialog" aria-labelledby="dt-title">
    <div class="modal-head">
        <span class="modal-icon" aria-hidden="true" id="dt-icon"><?= icon('receipt') ?></span>
        <div><h2 id="dt-title">Detail Transaksi</h2><div class="muted small" id="dt-sub"></div></div>
    </div>
    <div class="modal-body">
        <div class="alert alert-danger" id="dt-void" role="status" hidden><?= icon('circle-x') ?><div></div></div>
        <dl class="profile-list" id="dt-list"></dl>
    </div>
    <div class="modal-foot">
        <button type="button" class="btn btn-secondary" id="dt-close">Tutup</button>
        <a class="btn btn-secondary" id="dt-print" href="#"><?= icon('printer') ?>Cetak Bukti</a>
    </div>
</dialog>

<!-- ============ Dialog: batalkan ============ -->
<dialog class="modal" id="mv-dialog" aria-labelledby="mv-title">
    <form id="mv-form" novalidate>
        <div class="modal-head">
            <span class="modal-icon is-danger" aria-hidden="true"><?= icon('circle-x') ?></span>
            <div><h2 id="mv-title">Batalkan transaksi?</h2><div class="muted small">Tidak dihitung lagi ke saldo. Catatannya tetap tersimpan sebagai jejak audit.</div></div>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="mv-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <p class="muted" id="mv-info"></p>
            <div class="field" data-field="reason">
                <label class="label" for="mv-reason">Alasan pembatalan <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="mv-reason" maxlength="255" placeholder="Contoh: salah input nominal">
                <span class="field-error" id="mv-err-reason"></span>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="mv-cancel">Kembali</button>
            <button type="submit" class="btn btn-danger" id="mv-save">Batalkan Transaksi</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="mut-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/payments-list.js')) ?>" defer></script>
<?php $this->endSection(); ?>
