<?php
/** @var array $initial hasil MutationService::pageData(): rows, summary, accounts, banks, categories, filters, can_* */
$this->set('title', 'Mutasi');
$this->set('heading', 'Mutasi');
$this->set('lead', 'Pemasukan dan pengeluaran tiap kas/rekening, dimulai dari saldo awal. Pembayaran santri masuk otomatis; pemasukan/pengeluaran lain dicatat di sini.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions'); ?>
    <a class="btn btn-secondary" id="btn-print-mut" href="<?= e(url('/print/mutasi')) ?>" title="Pratinjau cetak sesuai filter yang sedang dipakai"><?= icon('printer') ?>Cetak</a>
<?php if ($initial['can_export']): ?>
    <a class="btn btn-secondary" id="btn-export-xlsx" href="<?= e(url('/api/mutations/export?format=xlsx')) ?>" title="Unduh sesuai filter yang sedang dipakai"><?= icon('download') ?>Excel</a>
    <a class="btn btn-secondary" id="btn-export-pdf" href="<?= e(url('/api/mutations/export?format=pdf')) ?>" title="Unduh sesuai filter yang sedang dipakai"><?= icon('download') ?>PDF</a>
<?php endif; ?>
<?php if ($initial['can_create'] && $initial['ready']): ?>
    <button type="button" class="btn btn-secondary" id="btn-out"><?= icon('arrow-up-right') ?>Pengeluaran</button>
    <button type="button" class="btn btn-primary" id="btn-in"><?= icon('arrow-down-left') ?>Pemasukan</button>
<?php endif;
$this->endSection(); ?>

<?php if (!$initial['ready']): ?>
<div class="alert alert-warning mb-4" role="status"><?= icon('triangle-alert') ?><div>Fitur ini butuh migrasi database 014. Jalankan <b>php tools/migrate.php</b> (atau impor <b>database/migrations/014_mutasi_kas_bank.sql</b> lewat phpMyAdmin), lalu muat ulang halaman.</div></div>
<?php endif; ?>

<section class="mut-accounts" id="mut-accounts" aria-label="Saldo kas dan rekening"></section>

<form class="toolbar" id="filters" role="search" autocomplete="off">
    <div class="field field-grow">
        <label class="label" for="f-q">Cari</label>
        <div class="input-icon">
            <?= icon('search') ?>
            <input class="input" type="search" id="f-q" placeholder="Keterangan, pihak, no. bukti, atau no. referensi" maxlength="100">
        </div>
    </div>
    <div class="field">
        <label class="label" for="f-account">Kas / Rekening</label>
        <select class="select" id="f-account">
            <option value="">Semua</option>
            <?php foreach ($initial['banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-dir">Jenis</label>
        <select class="select" id="f-dir">
            <option value="">Masuk &amp; Keluar</option>
            <option value="in">Masuk</option>
            <option value="out">Keluar</option>
        </select>
    </div>
    <button type="button" class="btn btn-secondary toolbar-toggle" id="f-toggle" aria-expanded="false" aria-controls="f-more">
        <?= icon('filter') ?><span>Filter lainnya</span><span class="badge badge-gold" id="f-count" hidden></span>
    </button>
    <div class="toolbar-more" id="f-more">
    <div class="field">
        <label class="label" for="f-src">Sumber</label>
        <select class="select" id="f-src">
            <option value="">Semua</option>
            <option value="pay">Pembayaran santri</option>
            <option value="mut">Pemasukan / pengeluaran</option>
            <option value="adj">Penyesuaian saldo</option>
        </select>
    </div>
    <div class="field">
        <label class="label" for="f-category">Kategori</label>
        <select class="select" id="f-category">
            <option value="">Semua</option>
            <?php foreach ($initial['categories']['filter'] as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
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

<div class="grid grid-4 hist-stats" aria-label="Ringkasan sesuai filter">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('wallet') ?><span id="s-open-label">Saldo Awal</span></div><div class="stat-value" id="s-open"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Total Masuk</div><div class="stat-value is-masuk" id="s-in"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-up-right') ?>Total Keluar</div><div class="stat-value is-keluar" id="s-out"></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('banknote') ?><span id="s-close-label">Saldo Akhir</span></div><div class="stat-value" id="s-close"></div></div>
</div>

<section class="card card-flush mt-4" aria-label="Daftar mutasi">
    <div class="table-wrap" id="table-wrap">
        <table class="table table-stack mut-list">
            <thead id="thead"><tr>
                <th data-stack="title">Tanggal</th>
                <th>No. Bukti</th>
                <th>Kas / Rekening</th>
                <th data-stack="full">Keterangan</th>
                <th class="num">Masuk</th>
                <th class="num">Keluar</th>
                <th class="num">Saldo Akhir</th>
                <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody id="tbody"></tbody>
        </table>
    </div>
    <div class="empty" id="empty" hidden>
        <div class="empty-icon"><?= icon('inbox') ?></div>
        <h3 id="empty-title">Belum ada mutasi</h3>
        <p id="empty-text">Isi saldo awal kas/rekening di Master Data, lalu catat pemasukan dan pengeluaran di sini.</p>
    </div>
    <div class="pagination" id="pager"></div>
</section>

<!-- ============ Dialog: catat / ubah pemasukan & pengeluaran ============ -->
<dialog class="modal" id="mut-dialog" aria-labelledby="mut-title">
    <form id="mut-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('arrow-down-left') ?></span>
            <h2 id="mut-title">Catat Pemasukan</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="mut-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field span-2" data-field="account_id">
                    <label class="label" for="mut-account">Kas / Rekening <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="mut-account" name="account_id">
                        <option value="">Pilih kas / rekening…</option>
                        <?php foreach ($initial['active_banks'] as $b): ?><option value="<?= (int) $b['id'] ?>"><?= e($b['label']) ?></option><?php endforeach; ?>
                    </select>
                    <span class="hint" id="mut-saldo"></span>
                    <span class="field-error" id="mut-err-account_id"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="mut-amount">Nominal <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="mut-amount" name="amount" data-money inputmode="numeric" placeholder="0"></div>
                    <span class="field-error" id="mut-err-amount"></span>
                </div>
                <div class="field" data-field="date">
                    <label class="label" for="mut-date">Tanggal <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" type="date" id="mut-date" name="date" max="<?= e($initial['today']) ?>">
                    <span class="field-error" id="mut-err-date"></span>
                </div>
                <div class="field span-2" data-field="description">
                    <label class="label" for="mut-desc">Keterangan <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="mut-desc" name="description" maxlength="255" placeholder="Mis. Donasi alumni angkatan 2015">
                    <span class="field-error" id="mut-err-description"></span>
                </div>
                <div class="field" data-field="category">
                    <label class="label" for="mut-category">Kategori</label>
                    <input class="input" id="mut-category" name="category" maxlength="60" list="mut-cat-list" placeholder="Pilih atau ketik sendiri">
                    <datalist id="mut-cat-list"></datalist>
                    <span class="field-error" id="mut-err-category"></span>
                </div>
                <div class="field" data-field="party">
                    <label class="label" for="mut-party" id="mut-party-label">Dari</label>
                    <input class="input" id="mut-party" name="party" maxlength="120" placeholder="Opsional">
                    <span class="field-error" id="mut-err-party"></span>
                </div>
                <div class="field" data-field="ref_no">
                    <label class="label" for="mut-ref">No. Referensi / Lampiran</label>
                    <input class="input" id="mut-ref" name="ref_no" maxlength="60" placeholder="Opsional, mis. nomor kuitansi">
                    <span class="field-error" id="mut-err-ref_no"></span>
                </div>
                <div class="field" data-field="note">
                    <label class="label" for="mut-note">Catatan</label>
                    <input class="input" id="mut-note" name="note" maxlength="255" placeholder="Opsional">
                    <span class="field-error" id="mut-err-note"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="mut-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="mut-save">Simpan</button>
        </div>
    </form>
</dialog>

<!-- ============ Dialog: batalkan ============ -->
<dialog class="modal" id="mv-dialog" aria-labelledby="mv-title">
    <form id="mv-form" novalidate>
        <div class="modal-head">
            <span class="modal-icon is-danger" aria-hidden="true"><?= icon('circle-x') ?></span>
            <div><h2 id="mv-title">Batalkan mutasi?</h2><div class="muted small">Tidak dihitung lagi ke saldo. Catatannya tetap tersimpan sebagai jejak audit.</div></div>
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
            <button type="submit" class="btn btn-danger" id="mv-save">Batalkan Mutasi</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="mut-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/mutations.js')) ?>" defer></script>
<?php $this->endSection(); ?>
