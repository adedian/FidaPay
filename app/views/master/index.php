<?php
/**
 * Master Data (khusus Super Admin).
 * @var array $initial  hasil MasterDataService::overview(): rev, categories, presets, types, fees, classes, max_amount
 */
$this->set('title', 'Master Data');
$this->set('heading', 'Master Data');
$this->set('lead', 'Data acuan yang dipakai di seluruh sistem: tarif tagihan santri, kategori pembayaran, jenis/nama item, jenjang, kelas, tahun ajaran, dan sumber dana pembayaran (kas atau rekening bank). Hanya Super Admin yang dapat membuka halaman ini.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$tabs = [
    'tarif'    => ['Tarif Santri',        'wallet'],
    'massal'   => ['Tarif Massal',        'layers'],
    'kategori' => ['Kategori Pembayaran', 'tag'],
    'jenis'    => ['Jenis & Nama Item',   'list'],
    'jenjang'  => ['Jenjang',             'graduation-cap'],
    'kelas'    => ['Kelas',               'users'],
    'tahun'    => ['Tahun Ajaran',        'calendar'],
    'rekening' => ['Kas & Rekening',      'banknote'],
    'lain'     => ['Data Lainnya',        'layers'],
];
$links = [
    ['/santri',          'users',         'Data Santri',        'Tambah, ubah, dan nonaktifkan santri; tarif per santri juga bisa diatur dari sini.'],
    ['/santri/kenaikan', 'trending-up',   'Kenaikan Kelas',     'Proses kenaikan kelas dan kelulusan; memakai jenjang dan tahun ajaran dari Master Data.'],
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
        <summary><?= icon('users') ?><span><b>Terapkan tarif ke banyak santri</b><small>Isi satu tarif ke semua santri aktif di jenjang/kelas tertentu sekaligus. Nominal tiap jenis diatur di tab Tarif Massal.</small></span><?= icon('chevron-down', 'fee-bulk-chev') ?></summary>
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
                    <select class="select" id="bk-jenjang"><?= jenjang_options('Semua jenjang') ?></select>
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
            <div class="input-icon"><?= icon('search') ?><input class="input" type="text" id="ff-q" placeholder="Nama, kelas, atau ID" maxlength="100"></div>
        </div>
        <div class="field">
            <label class="label" for="ff-jenjang">Jenjang</label>
            <select class="select" id="ff-jenjang"><?= jenjang_options('Semua') ?></select>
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

<!-- ============ Tarif Massal (jenis Antar Jemput & Lain-lain) ============ -->
<section class="tab-panel" id="panel-massal" role="tabpanel" aria-labelledby="tab-massal" hidden>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Atur nominal tarif <b>seluruh jenis</b> Antar Jemput dan Lain-lain dari satu tempat. Ubah angkanya langsung, lalu tekan <b>Simpan Perubahan</b>. Tarif baru dipakai pada <b>tagihan yang dibuat sesudahnya</b>; tagihan dan pembayaran yang sudah tercatat tidak berubah.</p>
        <button type="button" class="btn btn-secondary" id="tm-add"><?= icon('plus') ?>Tambah Jenis</button>
    </div>
    <div class="alert alert-danger" id="tm-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

    <?php foreach ([['antar_jemput', 'Tarif Antar Jemput', 'car', 'Setiap jenis layanan antar jemput beserta tarifnya.'], ['lainnya', 'Tarif Lain-lain', 'package', 'Biaya sekali bayar seperti kegiatan, perlengkapan, atau uang gedung.']] as [$tk, $tt, $ti, $td]): ?>
    <section class="card card-flush tm-card" id="tm-<?= e($tk) ?>" aria-labelledby="tm-<?= e($tk) ?>-h">
        <div class="card-head">
            <div class="tm-head"><span class="tm-ico"><?= icon($ti) ?></span><div><h2 id="tm-<?= e($tk) ?>-h"><?= e($tt) ?></h2><div class="sub"><?= e($td) ?> <span class="tm-count" data-tm-count="<?= e($tk) ?>"></span></div></div></div>
        </div>
        <div class="table-wrap">
            <table class="table table-stack tm-table">
                <thead><tr>
                    <th data-stack="title">Nama / Jenis</th>
                    <th>Keterangan</th>
                    <th class="num">Nominal Tarif</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody data-tm-body="<?= e($tk) ?>"></tbody>
            </table>
        </div>
        <div class="empty" data-tm-empty="<?= e($tk) ?>" hidden>
            <div class="empty-icon"><?= icon($ti) ?></div>
            <h3>Belum ada jenis</h3>
            <p>Tambahkan jenis agar tarifnya dapat diatur di sini dan dipilih saat membuat tagihan.</p>
        </div>
    </section>
    <?php endforeach; ?>

    <div class="fee-savebar tm-savebar" id="tm-savebar" role="region" aria-label="Perubahan tarif massal" hidden>
        <span id="tm-dirty-text"></span>
        <span class="fee-savebar-actions">
            <button type="button" class="btn btn-secondary" id="tm-discard">Batalkan</button>
            <button type="button" class="btn btn-primary" id="tm-save"><?= icon('check') ?>Simpan Perubahan</button>
        </span>
    </div>
    <p class="hint fee-note">Baris <b>Nominal dasar kategori</b> dipakai bila sebuah jenis belum punya nominal. Tarif khusus per santri (menu Tarif Santri) tetap diutamakan; saat menyimpan, Anda dapat memilih untuk ikut menyelaraskannya.</p>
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

<!-- ============ Jenjang ============ -->
<section class="tab-panel" id="panel-jenjang" role="tabpanel" aria-labelledby="tab-jenjang" hidden>
    <div class="alert alert-warning" id="lv-notready" role="status" hidden><?= icon('circle-alert') ?><div>Tabel jenjang belum tersedia di database ini. Jalankan migrasi <b>005_jenjang_tahun_ajaran</b> terlebih dahulu.</div></div>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Jenjang menentukan pilihan di Data Santri<?= feature_enabled('tabungan') ? ', Tabungan, dan laporan' : ', tagihan, dan pembayaran' ?>, serta urutan kelas saat Kenaikan Kelas. Setiap jenjang punya aturan kelas sendiri dan tujuan setelah kelas terakhir (jenjang berikutnya atau lulus).</p>
        <button type="button" class="btn btn-primary" id="lv-add"><?= icon('plus') ?>Tambah Jenjang</button>
    </div>
    <section class="card card-flush" aria-label="Daftar jenjang">
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th data-stack="title">Jenjang</th>
                    <th>Aturan Kelas</th>
                    <th>Setelah Kelas Terakhir</th>
                    <th class="num">Santri</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="lv-tbody"></tbody>
            </table>
        </div>
    </section>
</section>

<!-- ============ Kelas ============ -->
<section class="tab-panel" id="panel-kelas" role="tabpanel" aria-labelledby="tab-kelas" hidden>
    <div class="alert alert-warning" id="cl-notready" role="status" hidden><?= icon('circle-alert') ?><div>Tabel kelas belum tersedia di database ini. Jalankan migrasi <b>007_master_kelas</b> terlebih dahulu.</div></div>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Daftar kelas terbentuk dari aturan tiap <b>jenjang</b> (tingkat dan rombel). Di sini Anda mengatur wali kelas, kapasitas, dan status kelas. Kelas <b>nonaktif</b> tidak muncul sebagai pilihan untuk santri baru atau pindah kelas; santri yang sudah ada tetap tercatat.</p>
        <button type="button" class="btn btn-primary" id="cl-add"><?= icon('plus') ?>Tambah Kelas</button>
    </div>
    <div class="cluster master-bar" style="gap:var(--space-3);align-items:flex-end">
        <div class="field" style="min-width:12rem;margin:0">
            <label class="label" for="cl-filter">Jenjang</label>
            <select class="select" id="cl-filter"><?= jenjang_options('Semua jenjang') ?></select>
        </div>
    </div>
    <section class="card card-flush" aria-label="Daftar kelas">
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th data-stack="title">Kelas</th>
                    <th>Wali Kelas</th>
                    <th class="num">Santri Aktif</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="cl-tbody"></tbody>
            </table>
        </div>
    </section>
</section>

<!-- ============ Rekening ============ -->
<section class="tab-panel" id="panel-rekening" role="tabpanel" aria-labelledby="tab-rekening" hidden>
    <div class="alert alert-warning" id="ac-notready" role="status" hidden><?= icon('circle-alert') ?><div>Tabel rekening belum tersedia di database ini. Jalankan migrasi <b>008_tagihan_pembayaran_rekening</b> dan <b>010_tipe_kas_bank</b> terlebih dahulu.</div></div>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Daftar <b>sumber dana</b> yang dipilih saat mencatat Pembayaran: bertipe <b>Kas</b> (uang tunai) atau <b>Bank</b> (rekening). Isi <b>Saldo Awal</b> tiap kas/rekening di sini; saldo = saldo awal + pembayaran santri + pemasukan − pengeluaran (lihat menu <b>Pembayaran</b>). <b>Atur Saldo</b> dipakai untuk koreksi. Yang sudah dipakai tidak dapat dihapus, cukup dinonaktifkan.</p>
        <button type="button" class="btn btn-primary" id="ac-add"><?= icon('plus') ?>Tambah Kas / Rekening</button>
    </div>
    <section class="card card-flush" aria-label="Daftar rekening">
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th data-stack="title">Nama</th>
                    <th>Tipe</th>
                    <th>Bank &amp; No. Rekening</th>
                    <th>Atas Nama</th>
                    <th class="num">Saldo Awal</th>
                    <th class="num">Saldo</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="ac-tbody"></tbody>
            </table>
        </div>
    </section>
</section>

<!-- ============ Tahun Ajaran ============ -->
<section class="tab-panel" id="panel-tahun" role="tabpanel" aria-labelledby="tab-tahun" hidden>
    <div class="alert alert-warning" id="ay-notready" role="status" hidden><?= icon('circle-alert') ?><div>Tabel tahun ajaran belum tersedia di database ini. Jalankan migrasi <b>005_jenjang_tahun_ajaran</b> terlebih dahulu.</div></div>
    <div class="cluster-between master-bar">
        <p class="muted master-bar-text">Satu tahun ajaran berstatus <b>aktif</b> (sedang berjalan); itu menjadi pilihan awal di Kenaikan Kelas. Tahun ajaran tujuan kenaikan kelas otomatis terdaftar di sini.</p>
        <button type="button" class="btn btn-primary" id="ay-add"><?= icon('plus') ?>Tambah Tahun Ajaran</button>
    </div>
    <section class="card card-flush" aria-label="Daftar tahun ajaran">
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr>
                    <th data-stack="title">Tahun Ajaran</th>
                    <th>Periode</th>
                    <th class="num">Proses Kenaikan</th>
                    <th class="num">Alumni</th>
                    <th>Status</th>
                    <th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th>
                </tr></thead>
                <tbody id="ay-tbody"></tbody>
            </table>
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
                    <label class="label" for="pd-amount">Nominal Baku / Tarif</label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="pd-amount" name="amount" data-money placeholder="0"></div>
                    <span class="hint">Opsional. Mengisi tagihan otomatis saat dipilih.</span>
                    <span class="field-error" id="pd-err-amount"></span>
                </div>
                <div class="field" data-field="sort_order">
                    <label class="label" for="pd-sort">Urutan Tampil</label>
                    <input class="input" id="pd-sort" name="sort_order" inputmode="numeric" maxlength="3" placeholder="otomatis">
                    <span class="field-error" id="pd-err-sort_order"></span>
                </div>
                <div class="field span-2" data-field="note">
                    <label class="label" for="pd-note">Keterangan</label>
                    <input class="input" id="pd-note" name="note" maxlength="150" placeholder="Opsional, mis. Rute dalam kota">
                    <span class="field-error" id="pd-err-note"></span>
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

<!-- ============ Dialog: jenjang ============ -->
<dialog class="modal modal-lg" id="lv-dialog" aria-labelledby="lvd-title">
    <form id="lv-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('graduation-cap') ?></span>
            <h2 id="lvd-title">Tambah Jenjang</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="lvd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field" data-field="code">
                    <label class="label" for="lvd-code">Kode <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="lvd-code" name="code" maxlength="10" placeholder="Mis. SMP" style="text-transform:uppercase">
                    <span class="hint">Singkat (huruf/angka). Tidak dapat diubah setelah dibuat.</span>
                    <span class="field-error" id="lvd-err-code"></span>
                </div>
                <div class="field" data-field="name">
                    <label class="label" for="lvd-name">Nama Jenjang <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="lvd-name" name="name" maxlength="60" placeholder="Mis. Sekolah Menengah Pertama">
                    <span class="field-error" id="lvd-err-name"></span>
                </div>
                <div class="field span-2" data-field="kind">
                    <label class="label" for="lvd-kind">Bentuk Kelas <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="lvd-kind" name="kind">
                        <?php foreach ($initial['level_kinds'] as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                    <span class="field-error" id="lvd-err-kind"></span>
                </div>
                <div class="field span-2" data-field="grades">
                    <div id="lvd-angka-box">
                        <label class="label" for="lvd-grades">Jumlah Tingkat <span class="req" aria-hidden="true">*</span></label>
                        <input class="input" id="lvd-grades" name="grades" inputmode="numeric" maxlength="2" placeholder="6">
                        <span class="hint">Contoh: 6 untuk kelas 1–6.</span>
                    </div>
                    <div id="lvd-label-box" hidden>
                        <div class="form-grid">
                            <div class="field">
                                <label class="label" for="lvd-prefix">Awalan Nama Kelas</label>
                                <input class="input" id="lvd-prefix" maxlength="10" placeholder="Mis. TK" style="text-transform:uppercase">
                            </div>
                            <div class="field">
                                <label class="label" for="lvd-tiers">Tingkat (urut, dipisah koma) <span class="req" aria-hidden="true">*</span></label>
                                <input class="input" id="lvd-tiers" maxlength="80" placeholder="A, B, C">
                            </div>
                        </div>
                        <span class="hint">Dari tingkat terendah ke tertinggi. Awalan "TK" + tingkat "A, B, C" menjadi TK A, TK B, TK C. Awalan boleh dikosongkan.</span>
                    </div>
                    <span class="field-error" id="lvd-err-grades"></span>
                </div>
                <div class="field span-2" data-field="sections" id="lvd-sections-f">
                    <label class="label" for="lvd-sections">Rombel / Paralel</label>
                    <input class="input" id="lvd-sections" name="sections" maxlength="60" placeholder="A, B, C">
                    <span class="hint">Rombel yang tersedia pada setiap tingkat, mis. A, B, C menjadi 1A, 1B, 1C, 2A, … Kosong = bebas (rombel diketik saat mengisi kelas santri).</span>
                    <span class="field-error" id="lvd-err-sections"></span>
                </div>
                <div class="span-2 lv-preview" id="lvd-preview" aria-live="polite"></div>
                <div class="field span-2" data-field="next_code">
                    <label class="label" for="lvd-next">Setelah Kelas Terakhir</label>
                    <select class="select" id="lvd-next" name="next_code"></select>
                    <span class="hint">Tujuan santri yang naik dari kelas terakhir jenjang ini: pindah ke jenjang lain atau lulus menjadi alumni.</span>
                    <span class="field-error" id="lvd-err-next_code"></span>
                </div>
                <div class="field" data-field="print_name">
                    <label class="label" for="lvd-print">Nama pada Cetak Rekap</label>
                    <input class="input" id="lvd-print" name="print_name" maxlength="60" placeholder="Mis. TK / KB">
                    <span class="hint">Kosong = memakai kode jenjang.</span>
                    <span class="field-error" id="lvd-err-print_name"></span>
                </div>
                <div class="field" data-field="sort_order">
                    <label class="label" for="lvd-sort">Urutan Tampil</label>
                    <input class="input" id="lvd-sort" name="sort_order" inputmode="numeric" maxlength="3" placeholder="otomatis">
                    <span class="hint">Angka kecil tampil lebih dulu.</span>
                    <span class="field-error" id="lvd-err-sort_order"></span>
                </div>
                <div class="field span-2" data-field="is_active" id="lvd-status-field" hidden>
                    <label class="label" for="lvd-status">Status</label>
                    <select class="select" id="lvd-status" name="is_active"><option value="1">Aktif — dapat dipilih untuk data baru</option><option value="0">Nonaktif — disembunyikan dari pilihan baru</option></select>
                    <span class="field-error" id="lvd-err-is_active"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="lvd-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="lvd-save">Simpan</button>
        </div>
    </form>
</dialog>

<!-- ============ Dialog: kelas ============ -->
<dialog class="modal" id="cl-dialog" aria-labelledby="cld-title">
    <form id="cl-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('users') ?></span>
            <h2 id="cld-title">Tambah Kelas</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="cld-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field" data-field="jenjang">
                    <label class="label" for="cld-jenjang">Jenjang <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="cld-jenjang" name="jenjang"><?= jenjang_options('Pilih jenjang') ?></select>
                    <span class="field-error" id="cld-err-jenjang"></span>
                </div>
                <div class="field" data-field="kelas">
                    <label class="label" for="cld-kelas">Kelas <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="cld-kelas" name="kelas" maxlength="20" placeholder="Mis. 4A" style="text-transform:uppercase">
                    <span class="hint" id="cld-kelas-h">Harus sesuai aturan kelas jenjang tersebut.</span>
                    <span class="field-error" id="cld-err-kelas"></span>
                </div>
                <div class="field span-2" data-field="homeroom">
                    <label class="label" for="cld-homeroom">Wali Kelas</label>
                    <input class="input" id="cld-homeroom" name="homeroom" maxlength="100" placeholder="Nama wali kelas">
                    <span class="field-error" id="cld-err-homeroom"></span>
                </div>
                <div class="field" data-field="capacity">
                    <label class="label" for="cld-capacity">Kapasitas</label>
                    <input class="input" id="cld-capacity" name="capacity" inputmode="numeric" maxlength="3" placeholder="Tanpa batas">
                    <span class="hint">Jumlah santri maksimal; hanya penanda, tidak memblokir.</span>
                    <span class="field-error" id="cld-err-capacity"></span>
                </div>
                <div class="field" data-field="is_active">
                    <label class="label" for="cld-status">Status</label>
                    <select class="select" id="cld-status" name="is_active"><option value="1">Aktif — dapat dipilih</option><option value="0">Nonaktif — disembunyikan dari pilihan baru</option></select>
                    <span class="field-error" id="cld-err-is_active"></span>
                </div>
                <div class="field span-2" data-field="note">
                    <label class="label" for="cld-note">Catatan</label>
                    <input class="input" id="cld-note" name="note" maxlength="150" placeholder="Opsional">
                    <span class="field-error" id="cld-err-note"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="cld-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="cld-save">Simpan</button>
        </div>
    </form>
</dialog>

<?php $this->partial('partials/account-adjust-dialog', []); ?>

<!-- ============ Dialog: rekening ============ -->
<dialog class="modal" id="ac-dialog" aria-labelledby="acd-title">
    <form id="ac-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('banknote') ?></span>
            <h2 id="acd-title">Tambah Kas / Rekening</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="acd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field span-2" data-field="type">
                    <label class="label" for="acd-type">Tipe <span class="req" aria-hidden="true">*</span></label>
                    <select class="select" id="acd-type" name="type"><option value="bank">Bank — rekening bank</option><option value="kas">Kas — uang tunai</option></select>
                    <span class="field-error" id="acd-err-type"></span>
                </div>
                <div class="field span-2" data-field="name">
                    <label class="label" for="acd-name">Nama <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="acd-name" name="name" maxlength="80" placeholder="Mis. BSI Operasional atau Kas Tata Usaha">
                    <span class="field-error" id="acd-err-name"></span>
                </div>
                <div class="field" data-field="bank_name" data-bank-only>
                    <label class="label" for="acd-bank">Bank</label>
                    <input class="input" id="acd-bank" name="bank_name" maxlength="60" placeholder="Mis. BSI">
                    <span class="field-error" id="acd-err-bank_name"></span>
                </div>
                <div class="field" data-field="account_number" data-bank-only>
                    <label class="label" for="acd-number">No. Rekening</label>
                    <input class="input" id="acd-number" name="account_number" maxlength="40" inputmode="numeric" placeholder="Opsional">
                    <span class="field-error" id="acd-err-account_number"></span>
                </div>
                <div class="field span-2" data-field="account_holder">
                    <label class="label" for="acd-holder">Atas Nama / Penanggung Jawab</label>
                    <input class="input" id="acd-holder" name="account_holder" maxlength="100" placeholder="Opsional">
                    <span class="field-error" id="acd-err-account_holder"></span>
                </div>
                <div class="field" data-field="opening_balance">
                    <label class="label" for="acd-opening">Saldo Awal</label>
                    <div class="input-group"><span class="affix" aria-hidden="true">Rp</span><input class="input" id="acd-opening" name="opening_balance" data-money inputmode="numeric" placeholder="0"></div>
                    <span class="hint">Saldo sebelum ada mutasi tercatat. Saldo = saldo awal + pembayaran + pemasukan − pengeluaran.</span>
                    <span class="field-error" id="acd-err-opening_balance"></span>
                </div>
                <div class="field" data-field="opening_date">
                    <label class="label" for="acd-opening-date">Tanggal Saldo Awal</label>
                    <input class="input" type="date" id="acd-opening-date" name="opening_date">
                    <span class="field-error" id="acd-err-opening_date"></span>
                </div>
                <div class="field span-2" data-field="is_active">
                    <label class="label" for="acd-status">Status</label>
                    <select class="select" id="acd-status" name="is_active"><option value="1">Aktif — dapat dipilih di Pembayaran</option><option value="0">Nonaktif — disembunyikan dari pilihan baru</option></select>
                    <span class="field-error" id="acd-err-is_active"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="acd-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="acd-save">Simpan</button>
        </div>
    </form>
</dialog>

<!-- ============ Dialog: tahun ajaran ============ -->
<dialog class="modal" id="ay-dialog" aria-labelledby="ayd-title">
    <form id="ay-form" novalidate autocomplete="off">
        <div class="modal-head">
            <span class="modal-icon" aria-hidden="true"><?= icon('calendar') ?></span>
            <h2 id="ayd-title">Tambah Tahun Ajaran</h2>
        </div>
        <div class="modal-body">
            <div class="alert alert-danger" id="ayd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>
            <div class="form-grid">
                <div class="field span-2" data-field="start_year">
                    <label class="label" for="ayd-year">Tahun Mulai <span class="req" aria-hidden="true">*</span></label>
                    <input class="input" id="ayd-year" name="start_year" inputmode="numeric" maxlength="4" placeholder="Mis. 2026">
                    <span class="hint" id="ayd-year-h">Tahun ajaran = tahun mulai / tahun berikutnya (2026 → 2026/2027).</span>
                    <span class="field-error" id="ayd-err-start_year"></span>
                </div>
                <div class="field" data-field="start_date">
                    <label class="label" for="ayd-start">Tanggal Mulai</label>
                    <input class="input" type="date" id="ayd-start" name="start_date" min="2000-01-01" max="2100-12-31">
                    <span class="hint">Kosong = 1 Juli.</span>
                    <span class="field-error" id="ayd-err-start_date"></span>
                </div>
                <div class="field" data-field="end_date">
                    <label class="label" for="ayd-end">Tanggal Selesai</label>
                    <input class="input" type="date" id="ayd-end" name="end_date" min="2000-01-01" max="2100-12-31">
                    <span class="hint">Kosong = 30 Juni.</span>
                    <span class="field-error" id="ayd-err-end_date"></span>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" id="ayd-cancel">Batal</button>
            <button type="submit" class="btn btn-primary" id="ayd-save">Simpan</button>
        </div>
    </form>
</dialog>

<script type="application/json" id="master-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/fees-ui.js')) ?>" defer></script>
<script src="<?= e(asset('js/master.js')) ?>" defer></script>
<script src="<?= e(asset('js/master-academic.js')) ?>" defer></script>
<script src="<?= e(asset('js/account-adjust.js')) ?>" defer></script>
<script src="<?= e(asset('js/master-accounts.js')) ?>" defer></script>
<script src="<?= e(asset('js/master-tariff.js')) ?>" defer></script>
<?php $this->endSection(); ?>
