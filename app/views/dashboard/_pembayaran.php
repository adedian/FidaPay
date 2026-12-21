<?php
/**
 * Dashboard Pembayaran (dipakai saat Tabungan OFF maupun ON). Isi diisi dari data DB nyata oleh assets/js/dashboard-payments.js.
 * @var array $initial
 */
$per = $initial['pembayaran']['period'];
$years = range((int) date('Y') + 1, max(2020, (int) date('Y') - 6));
?>
<section class="pd" id="pd-root" aria-labelledby="pd-title">
    <h2 class="sr-only" id="pd-title">Dashboard Pembayaran</h2>

    <section class="pd-acc" aria-labelledby="pacc-title">
        <div class="card-head pd-acc-head">
            <div><h2 id="pacc-title">Kas &amp; Rekening — Saldo</h2><div class="sub">Saldo = saldo awal + pembayaran santri (yang dibatalkan tidak dihitung) + pemasukan − pengeluaran + penyesuaian saldo. Rinciannya ada di menu Pembayaran</div></div>
            <?php if (can('master.manage')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/master-data') . '#rekening') ?>">Kelola kas &amp; rekening<?= icon('chevron-right') ?></a><?php endif; ?>
        </div>
        <div class="pd-acc-grid">
            <div class="stat stat--hero pd-acc-total">
                <div class="stat-label"><?= icon('wallet') ?>Total Saldo Kas &amp; Rekening</div>
                <div class="stat-value" id="pacc-total">–</div>
                <div class="stat-note" id="pacc-note">&nbsp;</div>
            </div>
            <div class="pd-acc-list" id="pacc-list" aria-live="polite"></div>
        </div>
    </section>

    <form class="cls-filter pd-filter" id="pd-filter" autocomplete="off" novalidate data-autofilter>
        <div class="field">
            <label class="label" for="pf-period">Periode tagihan</label>
            <select class="select" id="pf-period">
                <option value="month">Bulan</option><option value="year">Tahun</option><option value="range">Rentang tanggal</option><option value="all">Semua</option>
            </select>
        </div>
        <div class="field" data-for="month">
            <label class="label" for="pf-month">Bulan</label>
            <select class="select" id="pf-month">
                <?php foreach (bulan_list() as $n => $b): ?><option value="<?= $n ?>"><?= e($b) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-for="month year">
            <label class="label" for="pf-year">Tahun</label>
            <select class="select" id="pf-year">
                <?php foreach ($years as $y): ?><option value="<?= $y ?>"><?= $y ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field" data-for="range">
            <label class="label" for="pf-from">Dari tanggal</label>
            <input class="input" type="date" id="pf-from" min="2000-01-01" max="2100-12-31">
        </div>
        <div class="field" data-for="range">
            <label class="label" for="pf-to">Sampai tanggal</label>
            <input class="input" type="date" id="pf-to" min="2000-01-01" max="2100-12-31">
        </div>
        <div class="cls-filter-actions">
            <button type="submit" class="btn btn-primary" id="pf-apply" data-apply><?= icon('filter') ?>Tampilkan</button>
            <button type="button" class="btn btn-secondary" id="pf-reset">Reset</button>
        </div>
    </form>
    <p class="muted pd-period" id="pd-period" aria-live="polite"></p>
    <div class="alert alert-danger" id="pd-error" role="alert" hidden><?= icon('circle-alert') ?><div></div></div>

    <div class="pd-stats" id="pd-stats" aria-busy="false">
        <?php foreach ([
            ['tagihan',     'Total Tagihan',             'file-text',    ''],
            ['diterima',    'Total Pembayaran Diterima', 'circle-check', 'is-masuk'],
            ['sisa',        'Total Sisa Tagihan',        'wallet',       'is-keluar'],
            ['santri',      'Jumlah Santri',             'users',        ''],
            ['belum_bayar', 'Belum Dibayar',             'circle-x',     ''],
            ['belum_lunas', 'Belum Lunas',               'triangle-alert', ''],
            ['lunas',       'Lunas',                     'circle-check', ''],
        ] as [$k, $label, $ico, $cls]): ?>
        <div class="stat pd-stat pd-stat--<?= e($k) ?>" data-pd-card="<?= e($k) ?>">
            <div class="stat-label"><?= icon($ico) ?><?= e($label) ?></div>
            <div class="stat-value <?= e($cls) ?>" data-pd="<?= e($k) ?>">–</div>
            <div class="stat-note" data-pd-note="<?= e($k) ?>">&nbsp;</div>
        </div>
        <?php endforeach; ?>
    </div>

    <nav class="pd-quick" aria-label="Navigasi cepat">
        <?php if (can('payments.create')): ?>
        <a class="pd-quick-link" href="<?= e(url('/tagihan/tambah')) ?>"><span class="pd-quick-ico"><?= icon('file-text') ?></span><span><b>Tambah Tagihan</b><small>Buat tagihan baru</small></span></a>
        <a class="pd-quick-link" href="<?= e(url('/pembayaran/tambah')) ?>"><span class="pd-quick-ico"><?= icon('wallet') ?></span><span><b>Pembayaran Baru</b><small>Catat uang masuk</small></span></a>
        <?php endif; ?>
        <a class="pd-quick-link" href="<?= e(url('/tagihan')) ?>"><span class="pd-quick-ico"><?= icon('list-checks') ?></span><span><b>Daftar Tagihan</b><small>Semua tagihan santri</small></span></a>
        <a class="pd-quick-link" href="<?= e(url('/pembayaran')) ?>"><span class="pd-quick-ico"><?= icon('history') ?></span><span><b>Riwayat Pembayaran</b><small>Transaksi tercatat</small></span></a>
        <?php if (can('master.manage')): ?>
        <a class="pd-quick-link" href="<?= e(url('/master-data')) ?>"><span class="pd-quick-ico"><?= icon('database') ?></span><span><b>Master Data</b><small>Tarif, kategori, rekening</small></span></a>
        <?php endif; ?>
    </nav>

    <div class="pd-grid">
        <section class="card" aria-labelledby="pc1-title">
            <div class="card-head"><div><h2 id="pc1-title">Pembayaran per Bulan</h2><div class="sub" id="pc1-sub">Uang yang diterima menurut tanggal pembayaran</div></div></div>
            <div class="card-body"><div id="pc1-legend"></div><div class="chart-frame mt-4" id="pc1-frame"><div id="pc1"></div></div></div>
        </section>
        <section class="card" aria-labelledby="pc2-title">
            <div class="card-head"><div><h2 id="pc2-title">Tagihan vs Pembayaran</h2><div class="sub" id="pc2-sub">Tagihan dibuat dan yang sudah terbayar, menurut tanggal tagihan</div></div></div>
            <div class="card-body"><div id="pc2-legend"></div><div class="chart-frame mt-4" id="pc2-frame"><div id="pc2"></div></div></div>
        </section>
    </div>

    <div class="pd-grid">
        <section class="card" aria-labelledby="pk-title">
            <div class="card-head"><div><h2 id="pk-title">Per Kategori</h2><div class="sub">SPP, Antar Jemput, Lain-lain — tagihan dan yang sudah terbayar</div></div></div>
            <div class="card-body" id="pd-cats"></div>
        </section>
        <section class="card" aria-labelledby="pdist-title">
            <div class="card-head"><div><h2 id="pdist-title">Distribusi Pembayaran</h2><div class="sub">Porsi pembayaran diterima menurut kategori dan rekening sumber</div></div></div>
            <div class="card-body" id="pd-dist"></div>
        </section>
    </div>

    <section class="card card-flush dash-block" aria-labelledby="pinv-title">
        <div class="card-head">
            <div><h2 id="pinv-title">Ringkasan Tagihan</h2><div class="sub" id="pinv-sub">5 tagihan teratas pada periode terpilih</div></div>
            <div class="segmented" role="group" aria-label="Status tagihan" id="pinv-switch">
                <button type="button" data-st="terbaru" aria-pressed="true">Terbaru</button>
                <button type="button" data-st="belum_bayar" aria-pressed="false">Belum Dibayar</button>
                <button type="button" data-st="belum_lunas" aria-pressed="false">Belum Lunas</button>
                <button type="button" data-st="lunas" aria-pressed="false">Lunas</button>
            </div>
        </div>
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr><th>Tanggal</th><th data-stack="title">Santri</th><th>Tagihan</th><th class="num">Nominal</th><th class="num">Terbayar</th><th class="num">Sisa</th><th>Status</th></tr></thead>
                <tbody id="pinv-body"></tbody>
            </table>
        </div>
        <div class="empty" id="pinv-empty" hidden>
            <div class="empty-icon"><?= icon('inbox') ?></div>
            <h3>Belum ada tagihan</h3>
            <p>Tidak ada tagihan dengan status ini pada periode terpilih.</p>
        </div>
        <div class="pd-more"><a class="btn btn-ghost btn-sm" id="pinv-more" href="<?= e(url('/tagihan')) ?>">Lihat semua tagihan<?= icon('chevron-right') ?></a></div>
    </section>

    <section class="card card-flush dash-block" aria-labelledby="prec-title">
        <div class="card-head">
            <div><h2 id="prec-title">Riwayat Pembayaran Terbaru</h2><div class="sub">8 pembayaran terakhir yang berhasil dicatat</div></div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/pembayaran')) ?>">Lihat semua<?= icon('chevron-right') ?></a>
        </div>
        <div class="table-wrap">
            <table class="table table-stack">
                <thead><tr><th>Tanggal</th><th data-stack="title">Santri</th><th>Kategori</th><th class="num">Nominal</th><th>Rekening Sumber</th><th class="col-actions" data-stack="actions"><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody id="prec-body"></tbody>
            </table>
        </div>
        <div class="empty" id="prec-empty" hidden>
            <div class="empty-icon"><?= icon('inbox') ?></div>
            <h3>Belum ada pembayaran</h3>
            <p>Pembayaran yang dicatat akan tampil di sini.</p>
        </div>
    </section>
</section>
