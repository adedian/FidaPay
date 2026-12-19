<?php
/**
 * Rekap Tarif Transaksi.
 * @var array $data       RecapService::tarif()
 * @var array $categories kode => nama
 * @var array $years      int[]
 * @var array $jenis      string[]
 * @var bool  $canExport
 * @var string $query     query string filter aktif (untuk cetak/ekspor)
 */
$this->set('title', 'Rekap Tarif Transaksi');
$this->set('heading', 'Rekap Tarif Transaksi');
$this->set('lead', 'Jumlah santri, tagihan, dan pembayaran untuk setiap tarif (SPP, Antar Jemput, Lain-lain), dihitung langsung dari data tagihan dan pembayaran.');
$f = $data['filters'];
$t = $data['totals'];
$qs = $query !== '' ? '?' . $query : '';
$qsAnd = $query !== '' ? '&' . $query : '';

$this->section('actions'); ?>
<a class="btn btn-secondary" href="<?= e(url('/print/rekap-tarif') . $qs) ?>" target="_blank" rel="noopener"><?= icon('printer') ?>Cetak</a>
<?php if ($canExport): ?>
<div class="dropdown" data-dropdown>
    <button type="button" class="btn btn-primary" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false"><?= icon('download') ?>Ekspor<?= icon('chevron-down') ?></button>
    <div class="dropdown-menu" data-dropdown-menu role="menu" hidden>
        <div class="dropdown-head"><b>Ekspor sesuai filter</b><span>Berkas mengikuti filter di halaman ini</span></div>
        <a class="dropdown-item" role="menuitem" href="<?= e(url('/rekap/tarif/export') . '?format=xlsx' . $qsAnd) ?>"><?= icon('file-chart') ?>Excel (.xlsx)</a>
        <a class="dropdown-item" role="menuitem" href="<?= e(url('/rekap/tarif/export') . '?format=pdf' . $qsAnd) ?>"><?= icon('file-text') ?>PDF</a>
    </div>
</div>
<?php endif;
$this->endSection();

$this->partial('recap/_filters', ['f' => $f, 'action' => url('/rekap/tarif'), 'categories' => $categories, 'statuses' => \App\Models\Invoice::STATUSES, 'years' => $years, 'santri' => false, 'jenis' => $jenis]);
?>

<div class="grid grid-4 hist-stats" aria-label="Ringkasan sesuai filter">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('tag') ?>Jumlah Tarif</div><div class="stat-value"><?= e(angka($t['tarif'])) ?></div><div class="stat-note"><?= e(angka($t['santri_ditagih'])) ?> santri ditagih</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('file-text') ?>Total Tagihan</div><div class="stat-value"><?= e(rupiah($t['due'])) ?></div><div class="stat-note"><?= e(angka($t['n'])) ?> tagihan</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Total Terbayar</div><div class="stat-value is-masuk"><?= e(rupiah($t['paid'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('wallet') ?>Total Sisa</div><div class="stat-value"><?= e(rupiah($t['sisa'])) ?></div></div>
</div>

<section class="card card-flush mt-4" aria-label="Rekap tarif">
    <div class="table-wrap">
        <table class="table table-stack recap-table">
            <thead><tr>
                <th>Jenis / Nama Tarif</th>
                <th class="num">Nominal Tarif</th>
                <th class="num">Santri Bertarif</th>
                <th class="num">Santri Ditagih</th>
                <th class="num">Jumlah Tagihan</th>
                <th class="num">Total Tagihan</th>
                <th class="num">Total Terbayar</th>
                <th class="num">Total Sisa</th>
            </tr></thead>
            <?php if (!$data['groups']): ?>
            <tbody><tr class="recap-emptyrow"><td colspan="8" class="recap-empty" data-label="">Belum ada data tarif atau tagihan untuk filter ini.</td></tr></tbody>
            <?php endif; ?>
            <?php foreach ($data['groups'] as $g): ?>
            <tbody>
                <tr class="recap-group"><th colspan="8"><?= e($g['name']) ?></th></tr>
                <?php foreach ($g['rows'] as $r): ?>
                <tr>
                    <td class="recap-name td-title" data-label=""><?= e($r['label']) ?><?php if ($r['n'] === 0 && $r['santri_tarif'] === 0): ?> <span class="badge badge-muted">Belum dipakai</span><?php endif; ?></td>
                    <td class="num amt" data-label="Nominal Tarif"><?= e(rupiah($r['tarif'])) ?></td>
                    <td class="num" data-label="Santri Bertarif"><?= e(angka($r['santri_tarif'])) ?></td>
                    <td class="num" data-label="Santri Ditagih"><?= e(angka($r['santri_ditagih'])) ?></td>
                    <td class="num" data-label="Jumlah Tagihan"><?= e(angka($r['n'])) ?></td>
                    <td class="num amt" data-label="Total Tagihan"><?= e(rupiah($r['due'])) ?></td>
                    <td class="num amt" data-label="Total Terbayar"><?= e(rupiah($r['paid'])) ?></td>
                    <td class="num amt" data-label="Total Sisa"><?= e(rupiah($r['sisa'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr class="recap-subtotal">
                    <td colspan="2" class="td-title" data-label="">Subtotal <?= e($g['name']) ?></td>
                    <td class="num" data-label="Santri Bertarif"><?= e(angka($g['santri_tarif'])) ?></td>
                    <td class="num" data-label="Santri Ditagih"><?= e(angka($g['santri_ditagih'])) ?></td>
                    <td class="num" data-label="Jumlah Tagihan"><?= e(angka($g['n'])) ?></td>
                    <td class="num amt" data-label="Total Tagihan"><?= e(rupiah($g['due'])) ?></td>
                    <td class="num amt" data-label="Total Terbayar"><?= e(rupiah($g['paid'])) ?></td>
                    <td class="num amt" data-label="Total Sisa"><?= e(rupiah($g['sisa'])) ?></td>
                </tr>
            </tbody>
            <?php endforeach; ?>
            <?php if ($data['groups']): ?>
            <tfoot><tr class="recap-total">
                <td colspan="2" class="td-title" data-label="">Total Keseluruhan</td>
                <td class="num" data-label="Santri Bertarif"><?= e(angka($t['santri_tarif'])) ?></td>
                <td class="num" data-label="Santri Ditagih"><?= e(angka($t['santri_ditagih'])) ?></td>
                <td class="num" data-label="Jumlah Tagihan"><?= e(angka($t['n'])) ?></td>
                <td class="num amt" data-label="Total Tagihan"><?= e(rupiah($t['due'])) ?></td>
                <td class="num amt" data-label="Total Terbayar"><?= e(rupiah($t['paid'])) ?></td>
                <td class="num amt" data-label="Total Sisa"><?= e(rupiah($t['sisa'])) ?></td>
            </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
<p class="recap-note">
    <b>Nominal tarif</b> adalah nominal pada tagihan yang sudah dibuat; mengubah tarif di Master Data tidak mengubah tagihan lama.
    <b>Santri Bertarif</b> = santri aktif yang memiliki tarif tersebut di Data Santri; <b>Santri Ditagih</b> = santri yang sudah punya tagihan dengan tarif itu.
    Total terbayar hanya menghitung pembayaran yang masih berlaku (pembatalan/penghapusan tidak ikut).
</p>

<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/recap.js')) ?>" defer></script>
<?php $this->endSection(); ?>
