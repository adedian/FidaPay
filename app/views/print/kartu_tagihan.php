<?php
/**
 * Cetak Kartu Tagihan & Tarif per santri — satu kartu per halaman A4.
 * @var array  $cards   daftar kartu (RecapService::kartuOne/kartuAll)
 * @var int    $total   jumlah santri yang lolos filter
 * @var bool   $capped  true bila dipotong batas RecapService::KARTU_MAX
 * @var string $filter  ringkasan filter
 * @var array  $p       meta
 * @var string $by      nama pencetak
 */
use App\Models\PaymentCategory;
use App\Services\RecapService;

$one = count($cards) === 1;
$this->set('title', $one ? 'Kartu Tagihan — ' . $cards[0]['name'] : 'Kartu Tagihan Santri');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }
$school = (string) \App\Models\Setting::get('school_name', '');
$label  = static fn (string $s): string => RecapService::SANTRI_STATUSES[$s] ?? $s;

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => false, 'showRows' => false, 'p' => $p,
    'summary' => $one ? 'Kartu ' . $cards[0]['name'] : count($cards) . ' kartu (satu per halaman)',
]);
?>
<main class="print-area">
<?php if ($capped): ?>
    <p class="print-tip no-print">Hasil filter ada <?= e(angka($total)) ?> santri; yang dicetak hanya <?= e(angka(RecapService::KARTU_MAX)) ?> pertama. Persempit filter (kelas, status, nama) untuk mencetak sisanya.</p>
<?php endif; ?>
<?php if (!$cards): ?>
    <section class="sheet" aria-label="Kartu tagihan">
        <div class="lap bukti"><p class="lap-sub">Tidak ada santri yang cocok dengan filter ini.</p></div>
    </section>
<?php endif; ?>
<?php foreach ($cards as $c): $sum = $c['sum']; $fees = $c['fees']; $feeTotal = array_sum(array_column($fees, 'amount')); ?>
    <section class="sheet kartu" aria-label="Kartu tagihan <?= e($c['name']) ?>">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">KARTU TAGIHAN &amp; TARIF SANTRI</h1>
            <dl class="bukti-ident">
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($c['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($c['nis'] ?: $c['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e(trim($c['jenjang'] . ' ' . $c['kelas'])) ?><?= $c['student_status'] !== 'aktif' ? ' (' . e(ucfirst($c['student_status'])) . ')' : '' ?></dd></div>
                <?php if ($filter !== 'Semua data'): ?><div><dt>Filter</dt><dd>:</dd><dd class="v"><?= e($filter) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Tarif</h2>
            <table class="lap-table kartu-table kartu-tarif">
                <colgroup><col class="c-no"><col class="c-kat"><col class="c-ura"><col class="c-rp"></colgroup>
                <thead><tr><th>No</th><th>Kategori</th><th>Keterangan</th><th class="num">Tarif</th></tr></thead>
                <tbody>
                <?php if (!$fees): ?>
                    <tr><td colspan="4" class="empty-row">Belum ada tarif yang ditetapkan untuk santri ini.</td></tr>
                <?php endif; ?>
                <?php $n = 0; foreach ($fees as $code => $fee): $n++; ?>
                    <tr>
                        <td class="ctr"><?= $n ?></td>
                        <td><?= e(PaymentCategory::name((string) $code)) ?></td>
                        <td><?= e((string) ($fee['description'] ?? '')) !== '' ? e((string) $fee['description']) : '—' ?></td>
                        <td class="num"><?= e(rupiah($fee['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (count($fees) > 1): ?>
                <tfoot><tr><td colspan="3">TOTAL TARIF</td><td class="num"><?= e(rupiah($feeTotal)) ?></td></tr></tfoot>
                <?php endif; ?>
            </table>

            <h2 class="lap-h2">Tagihan</h2>
            <table class="lap-table kartu-table kartu-tagihan">
                <colgroup><col class="c-no"><col class="c-ket"><col class="c-tgl"><col class="c-rp"><col class="c-rp"><col class="c-rp"><col class="c-st"></colgroup>
                <thead><tr><th>No</th><th>Tagihan</th><th>Tanggal</th><th class="num">Tagihan</th><th class="num">Dibayar</th><th class="num">Sisa</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$c['invoices']): ?>
                    <tr><td colspan="7" class="empty-row">Belum ada tagihan<?= $filter !== 'Semua data' ? ' pada filter ini' : '' ?>.</td></tr>
                <?php endif; ?>
                <?php foreach ($c['invoices'] as $i => $r): ?>
                    <tr>
                        <td class="ctr"><?= $i + 1 ?></td>
                        <td><?= e($r['category_label']) ?><?= $r['detail'] !== '' && $r['detail'] !== $r['category_label'] ? ' — ' . e($r['detail']) : '' ?></td>
                        <td><?= e(tanggal_dmy($r['date'])) ?></td>
                        <td class="num"><?= e(rupiah($r['due'])) ?></td>
                        <td class="num"><?= e(rupiah($r['paid'])) ?></td>
                        <td class="num"><?= e(rupiah($r['sisa'])) ?></td>
                        <td><?= e($label($r['status'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($c['invoices']): ?>
                <tfoot><tr>
                    <td colspan="3">TOTAL</td>
                    <td class="num"><?= e(rupiah($sum['due'])) ?></td>
                    <td class="num"><?= e(rupiah($sum['paid'])) ?></td>
                    <td class="num"><?= e(rupiah($sum['sisa'])) ?></td>
                    <td><?= e($label($sum['status'])) ?></td>
                </tr></tfoot>
                <?php endif; ?>
            </table>

            <div class="bukti-sign">
                <div><p>Wali Santri</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>
            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
</main>
