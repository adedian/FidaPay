<?php
/**
 * Rekap Tagihan Santri.
 * @var array  $data       RecapService::santri()
 * @var array  $categories kode => nama
 * @var array  $years      int[]
 * @var bool   $canExport
 * @var string $query      query string filter aktif
 * @var string $detailQs   query string filter tagihan yang diteruskan ke halaman detail santri
 */
use App\Services\RecapService;

$this->set('title', 'Rekap Tagihan Santri');
$this->set('heading', 'Rekap Tagihan Santri');
$this->set('lead', 'Total tagihan, pembayaran, dan sisa setiap santri. Klik nama santri untuk melihat rincian tagihannya.');
$f = $data['filters'];
$t = $data['totals'];
$qs = $query !== '' ? '?' . $query : '';
$qsAnd = $query !== '' ? '&' . $query : '';

$this->section('actions'); ?>
<a class="btn btn-secondary" href="<?= e(url('/print/rekap-tagihan') . $qs) ?>" target="_blank" rel="noopener"><?= icon('printer') ?>Cetak Semua</a>
<a class="btn btn-secondary" href="<?= e(url('/print/kartu-tagihan') . $qs) ?>" target="_blank" rel="noopener" title="Satu kartu tagihan &amp; tarif per santri, satu kartu per halaman"><?= icon('file-text') ?>Cetak Kartu</a>
<?php if ($canExport): ?>
<div class="dropdown" data-dropdown>
    <button type="button" class="btn btn-primary" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false"><?= icon('download') ?>Ekspor<?= icon('chevron-down') ?></button>
    <div class="dropdown-menu" data-dropdown-menu role="menu" hidden>
        <div class="dropdown-head"><b>Ekspor sesuai filter</b><span>Berkas mengikuti filter di halaman ini</span></div>
        <a class="dropdown-item" role="menuitem" href="<?= e(url('/rekap/tagihan/export') . '?format=xlsx' . $qsAnd) ?>"><?= icon('file-chart') ?>Excel (.xlsx)</a>
        <a class="dropdown-item" role="menuitem" href="<?= e(url('/rekap/tagihan/export') . '?format=pdf' . $qsAnd) ?>"><?= icon('file-text') ?>PDF</a>
    </div>
</div>
<?php endif;
$this->endSection();

$this->partial('recap/_filters', ['f' => $f, 'action' => url('/rekap/tagihan'), 'categories' => $categories, 'statuses' => RecapService::SANTRI_STATUSES, 'years' => $years, 'santri' => true, 'jenis' => []]);
?>

<div class="grid grid-4 hist-stats" aria-label="Ringkasan sesuai filter">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('users') ?>Total Santri</div><div class="stat-value"><?= e(angka($t['santri'])) ?></div><div class="stat-note"><?= e(angka($t['tanpa_tagihan'])) ?> belum punya tagihan</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('file-text') ?>Total Tagihan</div><div class="stat-value"><?= e(rupiah($t['due'])) ?></div><div class="stat-note"><?= e(angka($t['n'])) ?> tagihan</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Pembayaran Diterima</div><div class="stat-value is-masuk"><?= e(rupiah($t['paid'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('wallet') ?>Total Sisa</div><div class="stat-value"><?= e(rupiah($t['sisa'])) ?></div></div>
</div>
<div class="grid grid-3 hist-stats mt-3" aria-label="Ringkasan status">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('triangle-alert') ?>Santri Belum Lunas</div><div class="stat-value"><?= e(angka($t['santri_belum_lunas'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('circle-check') ?>Tagihan Lunas</div><div class="stat-value"><?= e(angka($t['tagihan_lunas'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('circle-x') ?>Tagihan Belum Dibayar</div><div class="stat-value"><?= e(angka($t['tagihan_belum_bayar'])) ?></div><div class="stat-note"><?= e(angka($t['tagihan_sebagian'])) ?> dibayar sebagian</div></div>
</div>

<section class="card card-flush mt-4" aria-label="Daftar rekap tagihan santri">
    <div class="table-wrap">
        <table class="table table-stack recap-table">
            <thead><tr>
                <th class="col-no">No</th>
                <th>Nama Santri</th>
                <th>NIS</th>
                <th class="num">Total Tagihan</th>
                <th class="num">Total Dibayar</th>
                <th class="num">Sisa</th>
                <th>Status</th>
                <th class="col-actions"><span class="sr-only">Aksi</span></th>
            </tr></thead>
            <tbody>
            <?php if (!$data['rows']): ?>
                <tr class="recap-emptyrow"><td colspan="8" class="recap-empty" data-label="">Tidak ada santri yang cocok dengan filter ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($data['rows'] as $i => $r):
                $detail = url('/rekap/tagihan/' . $r['id']) . ($detailQs !== '' ? '?' . $detailQs : ''); ?>
                <tr>
                    <td class="col-no" data-label="No"><?= $i + 1 ?></td>
                    <td class="recap-name td-title" data-label=""><a class="cell-main link" href="<?= e($detail) ?>"><?= e($r['name']) ?></a>
                        <div class="cell-sub"><?= e(trim($r['jenjang'] . ' ' . $r['kelas'])) ?><?= $r['student_status'] !== 'aktif' ? ' • ' . e(ucfirst($r['student_status'])) : '' ?></div></td>
                    <td data-label="NIS"><?= e($r['nis'] ?: $r['code']) ?></td>
                    <td class="num amt" data-label="Total Tagihan"><?= e(rupiah($r['due'])) ?></td>
                    <td class="num amt" data-label="Total Dibayar"><?= e(rupiah($r['paid'])) ?></td>
                    <td class="num amt" data-label="Sisa"><?= e(rupiah($r['sisa'])) ?></td>
                    <td data-label="Status"><?= RecapService::statusBadge($r['status']) ?></td>
                    <td class="col-actions td-actions" data-label="">
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('/print/kartu-tagihan/' . $r['id']) . ($detailQs !== '' ? '?' . $detailQs : '')) ?>" target="_blank" rel="noopener" title="Cetak kartu tagihan &amp; tarif <?= e($r['name']) ?>"><?= icon('printer') ?>Kartu</a>
                        <a class="btn btn-ghost btn-sm" href="<?= e($detail) ?>">Rincian</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($data['rows']): ?>
            <tfoot><tr class="recap-total">
                <td colspan="3" class="td-title" data-label="">Total (<?= e(angka($t['santri'])) ?> santri)</td>
                <td class="num amt" data-label="Total Tagihan"><?= e(rupiah($t['due'])) ?></td>
                <td class="num amt" data-label="Total Dibayar"><?= e(rupiah($t['paid'])) ?></td>
                <td class="num amt" data-label="Sisa"><?= e(rupiah($t['sisa'])) ?></td>
                <td colspan="2" class="recap-fill" data-label=""></td>
            </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
<p class="recap-note">Total dibayar hanya menghitung pembayaran yang masih berlaku. Santri aktif tanpa tagihan tetap tampil dengan nilai nol; filter kategori/periode hanya menampilkan santri yang punya tagihan pada filter itu.</p>

<?php $this->section('scripts'); ?>
<script src="<?= e(asset('js/combobox.js')) ?>" defer></script>
<script src="<?= e(asset('js/recap.js')) ?>" defer></script>
<?php $this->endSection(); ?>
