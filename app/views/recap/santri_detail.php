<?php
/**
 * Rincian tagihan satu santri.
 * @var array  $d         RecapService::santriDetail()
 * @var string $query     query string filter aktif
 * @var string $backQs    query string untuk tombol kembali
 */
use App\Services\RecapService;

$s = $d['student'];
$sum = $d['sum'];
$this->set('title', 'Rekap Tagihan — ' . $s['name']);
$this->set('heading', $s['name']);
$this->set('lead', 'Rincian tagihan, pembayaran, dan sisa. NIS ' . ($s['nis'] ?: $s['code']) . ' • ' . trim($s['jenjang'] . ' ' . $s['kelas']));
$this->set('back', ['url' => '/rekap/tagihan' . ($backQs !== '' ? '?' . $backQs : ''), 'label' => 'Rekap Tagihan Santri']);
$qs = $query !== '' ? '?' . $query : '';

$this->section('actions'); ?>
<a class="btn btn-secondary" href="<?= e(url('/print/rekap-tagihan/' . $s['id']) . $qs) ?>" target="_blank" rel="noopener"><?= icon('printer') ?>Cetak Rekap</a>
<a class="btn btn-primary" href="<?= e(url('/print/kartu-tagihan/' . $s['id']) . $qs) ?>" target="_blank" rel="noopener"><?= icon('file-text') ?>Cetak Kartu</a>
<?php $this->endSection(); ?>

<div class="grid grid-4 hist-stats" aria-label="Ringkasan santri">
    <div class="stat stat--compact"><div class="stat-label"><?= icon('file-text') ?>Total Tagihan</div><div class="stat-value"><?= e(rupiah($sum['due'])) ?></div><div class="stat-note"><?= e(angka($sum['n'])) ?> tagihan</div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('arrow-down-left') ?>Total Dibayar</div><div class="stat-value is-masuk"><?= e(rupiah($sum['paid'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('wallet') ?>Sisa</div><div class="stat-value"><?= e(rupiah($sum['sisa'])) ?></div></div>
    <div class="stat stat--compact"><div class="stat-label"><?= icon('list-checks') ?>Status</div><div class="stat-value stat-value--badge"><?= RecapService::statusBadge($sum['status']) ?></div></div>
</div>

<section class="card card-flush mt-4" aria-label="Rincian tagihan santri">
    <div class="table-wrap">
        <table class="table table-stack recap-table">
            <thead><tr>
                <th>Kategori</th>
                <th>Keterangan</th>
                <th>No. Tagihan</th>
                <th class="num">Tagihan</th>
                <th class="num">Dibayar</th>
                <th class="num">Sisa</th>
                <th>Status</th>
            </tr></thead>
            <tbody>
            <?php if (!$d['invoices']): ?>
                <tr class="recap-emptyrow"><td colspan="7" class="recap-empty" data-label="">Belum ada tagihan untuk santri ini<?= $query !== '' ? ' pada filter yang dipilih' : '' ?>.</td></tr>
            <?php endif; ?>
            <?php foreach ($d['invoices'] as $r): ?>
                <tr>
                    <td data-label="Kategori"><span class="badge badge-outline"><?= e($r['category_label']) ?></span></td>
                    <td class="recap-name td-title" data-label=""><?= e($r['detail'] !== '' ? $r['detail'] : $r['category_label']) ?></td>
                    <td data-label="No. Tagihan"><a class="link" href="<?= e(url('/tagihan/' . $r['id'])) ?>"><?= e($r['code']) ?></a><div class="cell-sub"><?= e(tanggal_dmy($r['date'])) ?></div></td>
                    <td class="num amt" data-label="Tagihan"><?= e(rupiah($r['due'])) ?></td>
                    <td class="num amt" data-label="Dibayar"><?= e(rupiah($r['paid'])) ?></td>
                    <td class="num amt" data-label="Sisa"><?= e(rupiah($r['sisa'])) ?></td>
                    <td data-label="Status"><?= RecapService::statusBadge($r['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($d['invoices']): ?>
            <tfoot><tr class="recap-total">
                <td colspan="3" class="td-title" data-label="">Total</td>
                <td class="num amt" data-label="Tagihan"><?= e(rupiah($sum['due'])) ?></td>
                <td class="num amt" data-label="Dibayar"><?= e(rupiah($sum['paid'])) ?></td>
                <td class="num amt" data-label="Sisa"><?= e(rupiah($sum['sisa'])) ?></td>
                <td class="recap-fill" data-label=""></td>
            </tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>
