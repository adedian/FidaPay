<?php
/**
 * Cetak Rekap Tarif Transaksi (A4 lanskap).
 * @var array  $data   RecapService::tarif()
 * @var string $filter ringkasan filter
 * @var array  $p      meta
 * @var string $by     nama pencetak
 */
$this->set('title', 'Rekap Tarif Transaksi');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }
$school = (string) \App\Models\Setting::get('school_name', '');
$t = $data['totals'];

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => false, 'showRows' => false, 'p' => $p, 'paper' => 'A4 lanskap',
    'summary' => $t['tarif'] . ' tarif • ' . rupiah($t['due']),
]);
?>
<main class="print-area">
    <section class="sheet sheet--wide" aria-label="Rekap tarif transaksi">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">REKAP TARIF TRANSAKSI</h1>
            <p class="lap-sub">Filter: <b><?= e($filter) ?></b></p>

            <table class="lap-table rekap-tarif-table">
                <colgroup><col class="c-no"><col class="c-jenis"><col class="c-nom"><col class="c-n"><col class="c-n"><col class="c-n"><col class="c-rp"><col class="c-rp"><col class="c-rp"></colgroup>
                <thead><tr>
                    <th>No</th><th>Kategori / Jenis Tarif</th><th class="num">Nominal Tarif</th>
                    <th class="num">Santri Bertarif</th><th class="num">Santri Ditagih</th><th class="num">Jumlah Tagihan</th>
                    <th class="num">Total Tagihan</th><th class="num">Total Terbayar</th><th class="num">Total Sisa</th>
                </tr></thead>
                <?php if (!$data['groups']): ?>
                <tbody><tr><td colspan="9" class="empty-row">Tidak ada data tarif atau tagihan pada filter ini.</td></tr></tbody>
                <?php endif; ?>
                <?php $i = 0; foreach ($data['groups'] as $g): ?>
                <tbody>
                    <tr class="grp"><td colspan="9"><?= e($g['name']) ?></td></tr>
                    <?php foreach ($g['rows'] as $r): ?>
                    <tr>
                        <td class="ctr"><?= ++$i ?></td>
                        <td><?= e($r['label']) ?></td>
                        <td class="num"><?= e(rupiah($r['tarif'])) ?></td>
                        <td class="num"><?= e(angka($r['santri_tarif'])) ?></td>
                        <td class="num"><?= e(angka($r['santri_ditagih'])) ?></td>
                        <td class="num"><?= e(angka($r['n'])) ?></td>
                        <td class="num"><?= e(rupiah($r['due'])) ?></td>
                        <td class="num"><?= e(rupiah($r['paid'])) ?></td>
                        <td class="num"><?= e(rupiah($r['sisa'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="sub">
                        <td colspan="3">Subtotal <?= e($g['name']) ?></td>
                        <td class="num"><?= e(angka($g['santri_tarif'])) ?></td>
                        <td class="num"><?= e(angka($g['santri_ditagih'])) ?></td>
                        <td class="num"><?= e(angka($g['n'])) ?></td>
                        <td class="num"><?= e(rupiah($g['due'])) ?></td>
                        <td class="num"><?= e(rupiah($g['paid'])) ?></td>
                        <td class="num"><?= e(rupiah($g['sisa'])) ?></td>
                    </tr>
                </tbody>
                <?php endforeach; ?>
                <?php if ($data['groups']): ?>
                <tfoot><tr>
                    <td colspan="3">TOTAL KESELURUHAN</td>
                    <td class="num"><?= e(angka($t['santri_tarif'])) ?></td>
                    <td class="num"><?= e(angka($t['santri_ditagih'])) ?></td>
                    <td class="num"><?= e(angka($t['n'])) ?></td>
                    <td class="num"><?= e(rupiah($t['due'])) ?></td>
                    <td class="num"><?= e(rupiah($t['paid'])) ?></td>
                    <td class="num"><?= e(rupiah($t['sisa'])) ?></td>
                </tr></tfoot>
                <?php endif; ?>
            </table>
            <p class="lap-meta">Nominal tarif = nominal pada tagihan yang sudah dibuat. Total terbayar hanya menghitung pembayaran yang masih berlaku.</p>

            <div class="bukti-sign">
                <div><p>Mengetahui</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>
            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
