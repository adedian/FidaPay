<?php
/**
 * Laporan Pembayaran — daftar pembayaran yang benar-benar diterima, enam kolom:
 * No | Tanggal | No Pembayaran | Bayar Melalui | Uraian | Nominal. Identitas santri tampil bila laporan per santri.
 * @var array       $f        filter (from, to, student_id, bank_id, category, q)
 * @var array       $lines    baris laporan (Receipt::reportLines)
 * @var bool        $over     data dipotong karena melebihi batas
 * @var array|null  $student  santri (laporan per santri)
 * @var string      $bankLabel nama kas/rekening terfilter ('' = semua)
 * @var string      $catLabel  nama kategori terfilter ('' = semua)
 * @var array       $p        from,to,rows,meta
 * @var string      $by       nama pencetak
 */
use App\Services\PrintService as P;

$this->set('title', 'Laporan Pembayaran');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$total  = array_sum(array_column($lines, 'amount'));
$trx    = count(array_unique(array_column($lines, 'receipt_id')));
$period = $p['from'] !== '' || $p['to'] !== ''
    ? ($p['from'] !== '' ? tanggal_dmy($p['from']) : 'awal') . ' s/d ' . ($p['to'] !== '' ? tanggal_dmy($p['to']) : tanggal_dmy(date('Y-m-d')))
    : 'Semua tanggal';

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => true, 'showRows' => false, 'p' => $p,
    'summary' => count($lines) . ' baris • ' . rupiah($total),
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Laporan pembayaran">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">LAPORAN PEMBAYARAN</h1>
            <p class="lap-sub">Periode: <b><?= e($period) ?></b></p>

            <dl class="bukti-ident">
                <?php if ($student !== null): ?>
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($student['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($student['nis'] ?: $student['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e($student['jenjang'] . ' ' . $student['kelas']) ?></dd></div>
                <?php endif; ?>
                <?php if ($bankLabel !== ''): ?><div><dt>Bayar Melalui</dt><dd>:</dd><dd class="v"><?= e($bankLabel) ?></dd></div><?php endif; ?>
                <?php if ($catLabel !== ''): ?><div><dt>Kategori</dt><dd>:</dd><dd class="v"><?= e($catLabel) ?></dd></div><?php endif; ?>
                <?php if (($f['q'] ?? '') !== ''): ?><div><dt>Pencarian</dt><dd>:</dd><dd class="v"><?= e($f['q']) ?></dd></div><?php endif; ?>
                <div><dt>Jumlah Transaksi</dt><dd>:</dd><dd class="v"><?= e((string) $trx) ?> transaksi (<?= e((string) count($lines)) ?> baris)</dd></div>
            </dl>

            <?php if ($over): ?><p class="print-draft no-print">Data melebihi batas cetak <?= e((string) \App\Models\Receipt::REPORT_LIMIT) ?> baris dan dipotong. Persempit rentang tanggal atau filter.</p><?php endif; ?>

            <h2 class="lap-h2">Rincian Pembayaran</h2>
            <?php $this->partial('print/_pay_table', ['lines' => $lines, 'total' => $total, 'emptyText' => 'Tidak ada pembayaran pada filter ini.', 'totalLabel' => 'Total Pembayaran']); ?>

            <div class="bukti-sign">
                <div><p>Mengetahui</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
