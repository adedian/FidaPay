<?php
/**
 * Master Data (khusus Super Admin).
 * @var array $initial  hasil MasterDataService::overview(): rev, categories, presets, types, fees, classes, max_amount
 */
$this->set('title', 'Master Data');
$this->set('heading', 'Master Data');
$this->set('lead', 'Data acuan yang dipakai di seluruh sistem: tarif tagihan santri, kategori pembayaran, dan jenis/nama item. Hanya Super Admin yang dapat membuka halaman ini.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$tabs = [
    'tarif'    => ['Tarif Santri',        'wallet'],
    'kategori' => ['Kategori Pembayaran', 'tag'],
    'jenis'    => ['Jenis & Nama Item',   'list'],
    'lain'     => ['Data Lainnya',        'layers'],
];
$links = [
    ['/santri',          'users',         'Data Santri',        'Tambah, ubah, dan nonaktifkan santri; tarif per santri juga bisa diatur dari sini.'],
    ['/santri/kenaikan', 'trending-up',   'Kenaikan Kelas',     'Proses kenaikan kelas dan kelulusan per tahun ajaran.'],
    ['/pengguna',        'user-round',    'Pengguna',           'Akun operator, admin, dan super admin beserta perannya.'],
    ['/pengaturan',      'settings',      'Identitas Lembaga',  'Nama dan logo lembaga yang tampil di sidebar dan halaman login.'],
    ['/audit',           'scroll-text',   'Audit Log',          'Riwayat perubahan, termasuk perubahan Master Data.'],
];
?>

<div class="tabs" role="tablist" aria-label="Jenis master data" id="tabs">
    <?php foreach ($tabs as $key => [$label, $ico]): ?>
        <button type="button" class="tab" role="tab" id="tab-<?= e($key) ?>" data-tab="<?= e($key) ?>" aria-controls="panel-<?= e($key) ?>" aria-selected="false" tabindex="-1">
            <?= icon($ico) ?><span><?= e($label) ?></span>
        </button>
    <?php endforeach; ?>
</div>

<!-- ============ Tarif Santri ============ -->
<section class="tab-panel" id="panel-tarif" role="tabpanel" aria-labelledby="tab-tarif" hidden>
    <details class="card fee-bulk" id="bulk-card">
        <summary><?= icon('layers') ?><span><b>Atur tarif massal</b><small>Terapkan satu tarif ke semua santri aktif di jenjang/kelas tertentu sekaligus.</small></span><?= icon('chevron-down', 'fee-bulk-chev') ?></summary>
        <form id="bulk-form" novalidate autocomplete="off">
            <div class="alert alert-danger" id="bulk-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid fee-bulk-grid">
                <div class="field" data-field="category">
                    <label class="label" for="bk-category">Kategori <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="bk-category"></select>
                    <span class="field-error" id="bk-err-category"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="bk-amount">Nominal tarif <span class="req" aria-hidden="true">*</span></label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="bk-amount" data-money placeholder="0"></div>
                    <span class="field-error" id="bk-err-amount"></span>
                </div>
                <div class="field span-2" data-field="description" id="bk-desc-field" hidden>
                    <label class="label" for="bk-desc">Jenis / nama <span class="muted">(opsional)</span></label>
                    <input class="input" id="bk-desc" maxlength="150" autocomplete="off">
                    <span class="field-error" id="bk-err-description"></span>
                </div>
                <div class="field" data-field="jenjang">
                    <label class="label" for="bk-jenjang">Jenjang</label>
                    <select class="select" id="bk-jenjang"><option value="">Semua jenjang</option><option value="TK">TK</option><option value="SD">SD</option></select>
                </div>
                <div class="field" data-field="kelas">
                    <label class="label" for="bk-kelas">Kelas</label>
                    <select class="select" id="bk-kelas"><option value="">Semua kelas</option></select>
                </div>
                <div class="field span-2" data-field="mode">
                    <span class="label" id="bk-mode-l">Santri yang dikenai</span>
                    <div class="fee-radio" role="radiogroup" aria-labelledby="bk-mode-l">
                        <label><input type="radio" name="bk-mode" value="all" checked> <span>Semua santri aktif — <b>timpa</b> tarif yang sudah ada</span></label>
                        <label><input type="radio" name="bk-mode" value="empty"> <span>Hanya santri yang <b>belum</b> punya tarif kategori ini</span></label>
                    </div>
                </div>
            </div>
            <div class="fee-bulk-foot">
                <button type="submit" class="btn btn-primary" id="bk-apply"><?= icon('check') ?>Terapkan</button>
            </div>
        </form>
    </details>

    <form class="toolbar" id="fee-filters" role="search" autocomplete="off">
        <div class="field field-grow">
            <label class="label" for="ff-q">Cari santri</label>
            <div class="input-icon"><?= icon('search') ?><input class="input" type="search" id="ff-q" placeholder="Nama, kelas, atau ID" maxlength="100"></div>
        </div>
        <div class="field">
            <label class="label" for="ff-jenjang">Jenjang</label>
            <select class="select" id="ff-jenjang"><option value="">Semua</option><option value="TK">TK</option><option value="SD">SD</option></select>
        </div>
        <div class="field">
            <label class="label" for="ff-kelas">Kelas</label>
            <select class="select" id="ff-kelas"><option value="">Semua</option></select>
        </div>
        <div class="field">
            <label class="label" for="ff-status">Status</label>
            <select class="select" id="ff-status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option><option value="semua">Semua</option></select>
        </div>
        <div class="field field-md">
            <label class="label" for="ff-missing">Tampilkan</label>
            <select class="select" id="ff-missing"><option value="">Semua santri</option></select>
        </div>
        <div class="toolbar-actions"><button type="button" class="btn btn-ghost" id="ff-reset">Atur ulang</button></div>
    </form>

    <section class="card card-flush" aria-label="Tarif tagihan per santri">
        <div class="table-wrap" id="fee-wrap">
            <table class="table table-stack fee-table">
                <thead id="fee-thead"><tr>
                    <th data-sort="code">ID</th>
                    <th data-sort="name" data-stack="title">Nama</th>
                    <th data-sort="kelas">Jenjang / Kelas</th>
                </tr></thead>
                <tbody id="fee-tbody"></tbody>
            </table>
        </div>
        <div class="empty" id="fee-empty" hidden>
            <div class="empty-icon"><?= icon('users') ?></div>
            <h3 id="fee-empty-title">Tidak ada santri</h3>
            <p id="fee-empty-text">Coba ubah kata kunci atau filter pencarian.</p>
        </div>
        <div class="fee-savebar" id="fee-savebar" role="region" aria-label="Perubahan tarif" hidden>
            <span id="fee-dirty-text"></span>
            <span class="fee-savebar-actions">
                <button type="button" class="btn btn-secondary" id="fee-discard">Batalkan</button>
                <button type="button" class="btn btn-primary" id="fee-save"><?= icon('check') ?>Simpan Tarif</button>
            </span>
        </div>
        <div class="pagination" id="fee-pager"></div>
    </section>
    <p class="hint fee-note">Tarif hanya mengisi nominal otomatis pada transaksi <b>berikutnya</b>; tagihan yang sudah tercatat tidak berubah. Kolom kosong = santri belum punya tarif (nominal baku kategori dipakai bila ada).</p>
</section>

<!-- ============ Kategori Pembayaran ============ -->
<section class="tab-panel" id="panel-kategori" role="tabpanel" aria-labelledby="tab-kategori" hidden>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">SPP, Antar Jemput, dan Lain-lain adalah kategori bawaan sistem. Tambahkan kategori lain bila diperlukan (mis. Uang Gedung, Kegiatan).</p>
        <button type="button" class="btn btn-primary" id="cat-add"><?= icon('plus') ?>Tambah Kategori</button>
    </div>
    <section class="card card-flush" aria-label="Daftar kategori pembayaran">
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th data-stack="title">Kategori</th>
                    <th>Bentuk Isian</th>
                    <th class="num">Nominal Baku</th>
                    <th class="num">Santri Bertarif</th>
                    <th class="num">Tagihan Aktif</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="cat-tbody"></tbody>
            </table>
        </div>
    </section>
</section>

<!-- ============ Jenis & Nama Item ============ -->
<section class="tab-panel" id="panel-jenis" role="tabpanel" aria-labelledby="tab-jenis" hidden>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Daftar pilihan jenis/nama yang muncul sebagai saran di form Pembayaran, misalnya jenis antar jemput atau nama biaya lain-lain. Nominal baku bersifat opsional dan mengisi tagihan otomatis.</p>
        <button type="button" class="btn btn-primary" id="pre-add"><?= icon('plus') ?>Tambah Jenis/Nama</button>
    </div>
    <form class="toolbar" id="pre-filters" autocomplete="off">
        <div class="field">
            <label class="label" for="pf-category">Kategori</label>
            <select class="select" id="pf-category"><option value="">Semua kategori</option></select>
        </div>
    </form>
    <section class="card card-flush" aria-label="Daftar jenis dan nama item">
        <div class="table-wrap" id="pre-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th>Kategori</th>
                    <th data-stack="title">Jenis / Nama</th>
                    <th class="num">Nominal Baku</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="pre-tbody"></tbody>
            </table>
        </div>
        <div class="empty" id="pre-empty" hidden>
            <div class="empty-icon"><?= icon('list') ?></div>
            <h3>Belum ada jenis/nama</h3>
            <p>Tambahkan pilihan agar pengisian form Pembayaran lebih cepat dan seragam.</p>
        </div>
    </section>
</section>

<!-- ============ Data Lainnya ============ -->
<section class="tab-panel" id="panel-lain" role="tabpanel" aria-labelledby="tab-lain" hidden>
    <p class="muted master-bar-text">Data acuan lain sudah memiliki halaman sendiri. Pintasan di bawah membantu berpindah dengan cepat.</p>
    <div class="master-cards">
        <?php foreach ($links as [$path, $ico, $label, $desc]): ?>
            <a class="master-card" href="<?= e(url($path)) ?>">
                <span class="master-card-ico"><?= icon($ico) ?></span>
                <span class="master-card-txt"><b><?= e($label) ?></b><small><?= e($desc) ?></small></span>
                <?= icon('chevron-right', 'master-card-go') ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- ============ Dialog: kategori ============ -->
<dialog class="modal modal-lg" id="cat-dialog" aria-labelledby="cd-title">
    <form id="cat-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('tag') ?></span>
            <h2 id="cd-title">Tambah Kategori</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="cd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field span-2" data-field="name">
                    <label class="label" for="cd-name">Nama Kategori <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="cd-name" name="name" maxlength="60" required>
                    <span class="field-error" id="cd-err-name"></span>
                </div>
                <div class="field span-2" data-field="type">
                    <label class="label" for="cd-type">Bentuk Isian di Form Pembayaran <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="cd-type" name="type">
                        <option value="">Pilih bentuk isian</option>
                        <?php foreach ($initial['types'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                    <span class="hint" id="cd-type-hint">Menentukan kolom yang tampil saat kategori ini dipilih. Tidak dapat diubah setelah kategori dibuat.</span>
                    <span class="field-error" id="cd-err-type"></span>
                </div>
                <div class="field" data-field="default_amount">
                    <label class="label" for="cd-amount">Nominal Baku</label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="cd-amount" name="default_amount" data-money placeholder="0"></div>
                    <span class="hint">Dipakai bila santri belum punya tarif. Kosongkan bila tidak ada.</span>
                    <span class="field-error" id="cd-err-default_amount"></span>
                </div>
                <div class="field" data-field="sort_order">
                    <label class="label" for="cd-sort">Urutan Tampil</label>
                    <input class="input" id="cd-sort" name="sort_order" inputmode="numeric" maxlength="3" placeholder="otomatis">
                    <span class="hint">Angka kecil tampil lebih dulu.</span>
                    <span class="field-error" id="cd-err-sort_order"></span>
                </div>
                <div class="field span-2" data-field="hint">
                    <label class="label" for="cd-hint">Keterangan Singkat</label>
                    <input class="input" id="cd-hint" name="hint" maxlength="80" placeholder="Mis. Tagihan bulanan">
                    <span class="field-error" id="cd-err-hint"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="cd-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="cd-save">Simpan</button>
        </div>
    </form>
</dialog>

<!-- ============ Dialog: jenis / nama item ============ -->
<dialog class="modal modal-lg" id="pre-dialog" aria-labelledby="pd-title">
    <form id="pre-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('list') ?></span>
            <h2 id="pd-title">Tambah Jenis/Nama</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="pd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field span-2" data-field="category_code">
                    <label class="label" for="pd-category">Kategori <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="pd-category" name="category_code"></select>
                    <span class="field-error" id="pd-err-category_code"></span>
                </div>
                <div class="field span-2" data-field="name">
                    <label class="label" for="pd-name">Jenis / Nama <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="pd-name" name="name" maxlength="150" required placeholder="Mis. Antar saja, Biaya kegiatan">
                    <span class="field-error" id="pd-err-name"></span>
                </div>
                <div class="field" data-field="amount">
                    <label class="label" for="pd-amount">Nominal Baku</label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="pd-amount" name="amount" data-money placeholder="0"></div>
                    <span class="hint">Opsional. Mengisi tagihan otomatis saat dipilih.</span>
                    <span class="field-error" id="pd-err-amount"></span>
                </div>
                <div class="field" data-field="sort_order">
                    <label class="label" for="pd-sort">Urutan Tampil</label>
                    <input class="input" id="pd-sort" name="sort_order" inputmode="numeric" maxlength="3" placeholder="otomatis">
                    <span class="field-error" id="pd-err-sort_order"></span>
                </div>
                <div class="field span-2" data-field="is_active" id="pd-status-field" hidden>
                    <label class="label" for="pd-status">Status</label>
                    <select class="select" id="pd-status" name="is_active"><option value="1">Aktif — tampil sebagai saran</option><option value="0">Nonaktif — disembunyikan</option></select>
                    <span class="field-error" id="pd-err-is_active"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="pd-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="pd-save">Simpan</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="master-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/fees-ui.js')) ?>" defer></script>
<script src="<?= e(asset('js/master.js')) ?>" defer></script>
<?php $this->endSection(); ?>
