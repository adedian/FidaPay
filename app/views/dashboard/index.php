<?php
/** @var array $initial  {summary, activity} */
$user  = auth_user();
$first = strtok((string) $user['name'], ' ') ?: (string) $user['name'];
$sum   = $initial['summary'];
$t     = $sum['totals'];

$this->set('title', 'Dashboard');
$this->set('heading', salam() . ', ' . $first);
$this->set('lead', 'Ringkasan tabungan seluruh santri. Data diperbarui otomatis.');

$this->section('topbar'); ?>
<span class="sync" data-sync><span class="sync-dot"></span><span class="sync-label">Terhubung</span></span>
<?php $this->endSection();

$this->section('actions');
if (can('savings.create') && nav_ready('/tabungan/tambah') && feature_enabled('tabungan')): ?>
    <a class="btn btn-primary" href="<?= e(url('/tabungan/tambah')) ?>"><?= icon('plus') ?>Tambah Tabungan</a>
<?php endif;
$this->endSection(); ?>

<div class="dash-stats">
    <div class="stat stat--hero" data-stat-card="saldo">
        <div class="stat-label"><?= icon('wallet') ?>Total Saldo</div>
        <div class="stat-value" data-stat="saldo"><?= rupiah_html($t['saldo']) ?></div>
        <div class="stat-note" data-note="saldo"><?= e(number_format($sum['santri'], 0, ',', '.')) ?> santri aktif</div>
        <div class="stat-note" data-note="alumni">Alumni (terpisah): <?= e(number_format($sum['alumni']['alumni'], 0, ',', '.')) ?> orang • <?= e(rupiah($sum['alumni']['saldo'])) ?></div>
    </div>
    <div class="stat" data-stat-card="masuk">
        <div class="stat-label"><?= icon('arrow-down-left') ?>Total Masuk</div>
        <div class="stat-value is-masuk" data-stat="masuk"><?= rupiah_html($t['masuk']) ?></div>
        <div class="stat-note">Semua periode</div>
    </div>
    <div class="stat" data-stat-card="keluar">
        <div class="stat-label"><?= icon('arrow-up-right') ?>Total Keluar</div>
        <div class="stat-value is-keluar" data-stat="keluar"><?= rupiah_html($t['keluar']) ?></div>
        <div class="stat-note"><span data-note="transaksi"><?= e(number_format($t['transaksi'], 0, ',', '.')) ?></span> transaksi tercatat</div>
    </div>
    <div class="stat" data-stat-card="santri">
        <div class="stat-label"><?= icon('users') ?>Jumlah Santri</div>
        <div class="stat-value" data-stat="santri"><?= e(number_format($sum['santri'], 0, ',', '.')) ?></div>
        <div class="stat-note" data-note="jenjang"><?= e(implode(' • ', array_map(static fn (array $j): string => $j['jenjang'] . ' ' . $j['santri'], $sum['jenjang']))) ?></div>
    </div>
</div>

<?php if (can('students.view') && can('savings.view') && feature_enabled('tabungan')): ?>
<section class="card dash-search" aria-labelledby="ds-title">
    <div class="dash-search-head">
        <span class="dash-search-badge"><?= icon('search') ?></span>
        <div>
            <h2 id="ds-title">Cari Santri</h2>
            <p class="muted">Ketik nama, ID, NIS, atau kelas — klik hasilnya untuk langsung membuka detail dan riwayat tabungan santri.</p>
        </div>
    </div>
    <div class="input-icon dash-search-field">
        <?= icon('search') ?>
        <input class="input" type="search" id="ds-q" placeholder="Cari berdasarkan nama atau ID santri…" maxlength="100" aria-label="Cari santri">
    </div>
</section>
<?php endif; ?>

<section class="cls" id="cls-section" aria-labelledby="cls-title">
    <div class="cls-head">
        <div>
            <h2 id="cls-title">Saldo Tabungan Setiap Kelas</h2>
            <p class="muted" id="cls-sub" aria-live="polite"></p>
        </div>
    </div>

    <form class="cls-filter" id="cls-filter" autocomplete="off" novalidate>
        <div class="field">
            <label class="label" for="cf-jenjang">Jenjang</label>
            <select class="select" id="cf-jenjang"><option value="">Semua</option></select>
        </div>
        <div class="field">
            <label class="label" for="cf-period">Periode</label>
            <select class="select" id="cf-period">
                <option value="day">Hari</option><option value="month">Bulan</option><option value="year">Tahun</option>
            </select>
        </div>
        <div class="field" data-for="day">
            <label class="label" for="cf-date">Tanggal</label>
            <input class="input" type="date" id="cf-date" min="2000-01-01" max="2100-12-31">
        </div>
        <div class="field" data-for="month">
            <label class="label" for="cf-month">Bulan</label>
            <select class="select" id="cf-month">
                <?php foreach (bulan_list() as $n => $b): ?><option value="<?= $n ?>"><?= e($b) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-for="month year">
            <label class="label" for="cf-year">Tahun</label>
            <select class="select" id="cf-year"></select>
        </div>
        <div class="cls-filter-actions">
            <button type="submit" class="btn btn-primary" id="cf-apply"><?= icon('filter') ?>Tampilkan</button>
            <button type="button" class="btn btn-secondary" id="cf-reset">Reset</button>
        </div>
    </form>

    <div id="cls-body" class="cls-body" aria-live="polite" aria-busy="false"></div>
</section>

<div class="dash-row">
    <section class="card" aria-labelledby="activity-title">
        <div class="card-head">
            <div>
                <h2 id="activity-title">Aktivitas Tabungan</h2>
                <div class="sub" id="activity-sub" aria-live="polite"></div>
            </div>
            <div class="cluster">
                <div class="segmented" role="group" aria-label="Rentang waktu" id="range-switch">
                    <button type="button" data-range="day" aria-pressed="false">Hari</button>
                    <button type="button" data-range="week" aria-pressed="true">Minggu</button>
                    <button type="button" data-range="month" aria-pressed="false">Bulan</button>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" id="view-toggle" aria-pressed="false">
                    <?= icon('table') ?><span>Tabel</span>
                </button>
            </div>
        </div>
        <div class="card-body">
            <div id="chart-legend"></div>
            <div class="chart-frame mt-4" id="chart-frame">
                <div id="chart"></div>
                <div id="chart-table" hidden></div>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="jenjang-title">
        <div class="card-head"><div><h2 id="jenjang-title">Saldo per Jenjang</h2><div class="sub">Porsi dari total saldo</div></div></div>
        <div class="card-body" id="jenjang-list"></div>
    </section>
</div>

<section class="card card-flush dash-block" aria-labelledby="recent-title">
    <div class="card-head">
        <div><h2 id="recent-title">Transaksi Terbaru</h2><div class="sub">10 transaksi terakhir yang dicatat</div></div>
        <?php if (nav_ready('/tabungan') && feature_enabled('tabungan')): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/tabungan')) ?>">Lihat semua<?= icon('chevron-right') ?></a>
        <?php endif; ?>
    </div>
    <div class="table-wrap" id="recent-wrap">
        <table class="table table-stack">
            <thead><tr>
                <th>Tanggal</th><th data-stack="title">Santri</th><th>Kelas</th><th>Mutasi</th><th class="num">Nominal</th><th data-stack="full">Keterangan</th>
            </tr></thead>
            <tbody id="recent-body"></tbody>
        </table>
    </div>
    <div class="empty" id="recent-empty" hidden>
        <div class="empty-icon"><?= icon('inbox') ?></div>
        <h3>Belum ada transaksi</h3>
        <p>Belum terdapat data transaksi tabungan.</p>
    </div>
</section>

<script type="application/json" id="dash-data"><?= json_for_script($initial) ?></script>
<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/table.js')) ?>" defer></script>
<script src="<?= e(asset('js/chart.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard-classes.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard.js')) ?>" defer></script>
<script src="<?= e(asset('js/dashboard-search.js')) ?>" defer></script>
<?php $this->endSection(); ?>
