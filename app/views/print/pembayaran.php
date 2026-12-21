<?php
/**
 * Bukti Pembayaran — satu transaksi pembayaran santri: informasi pembayaran (nomor, tanggal DIBAYAR, rekening),
 * identitas santri, Detail Pembayaran (tagihan apa saja yang dibayar & nominal yang benar-benar dibayarkan), tanda tangan.
 * Semua data dibaca dari transaksi yang tersimpan di database (Receipt::find).
 * @var array  $receipt hasil Receipt::find()
 * @var bool   $meta    sertakan waktu cetak
 * @var string $by      nama pencetak
 */
$this->set('title', 'Bukti Pembayaran — ' . $receipt['code']);
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$void = $receipt['status'] === 'batal';

// Bayar melalui: kas (tunai) atau rekening bank beserta nomornya
$bank = $receipt['bank'];
$via = '—';
if ($bank !== null) {
    $via = $bank['type'] === 'kas'
        ? $bank['name'] . ' (Kas / tunai)'
        : $bank['name'] . implode('', array_map(static fn ($x) => ' — ' . $x, array_filter([(string) $bank['bank'], (string) $bank['number']]))) . ($bank['holder'] ? ' a.n. ' . $bank['holder'] : '');
}

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => [], 'showDates' => false, 'showRows' => false,
    'p' => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => $meta],
    'summary' => $receipt['code'] . ' • ' . count($receipt['details']) . ' tagihan',
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Bukti pembayaran <?= e($receipt['code']) ?>">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">BUKTI PEMBAYARAN</h1>
            <p class="lap-sub">No. <b><?= e($receipt['code']) ?></b></p>

            <h2 class="lap-h2">Informasi Pembayaran</h2>
            <dl class="bukti-ident">
                <div><dt>No. Pembayaran</dt><dd>:</dd><dd class="v"><?= e($receipt['code']) ?></dd></div>
                <div><dt>Dibayar</dt><dd>:</dd><dd class="v"><?= e(tanggal_dmy($receipt['date'])) ?></dd></div>
                <div><dt>Bayar Melalui</dt><dd>:</dd><dd class="v"><?= e($via) ?></dd></div>
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($receipt['student']['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($receipt['student']['nis'] ?: $receipt['student']['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e(str_starts_with(mb_strtolower((string) $receipt['kelas']), mb_strtolower((string) $receipt['jenjang'])) ? $receipt['kelas'] : trim($receipt['jenjang'] . ' ' . $receipt['kelas'])) ?></dd></div>
                <?php if (!empty($receipt['notes'])): ?><div><dt>Keterangan</dt><dd>:</dd><dd class="v"><?= e($receipt['notes']) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Detail Pembayaran</h2>
            <?php
            // Satu tagihan yang dibayar = satu baris. Nominal = yang dibayarkan pada transaksi ini; bila sebagian, sisa tagihan dicatat di bawah uraian.
            $lines = array_map(static fn (array $d): array => [
                'uraian' => $d['uraian'],
                'amount' => $d['amount'],
                'note'   => (!$void && $d['sisa_after'] !== null && $d['sisa_after'] > 0) ? 'Dibayar sebagian — sisa tagihan ' . rupiah($d['sisa_after']) : null,
            ], $receipt['details']);
            $this->partial('print/_pay_detail', ['lines' => $lines, 'total' => $void ? 0 : $receipt['total'], 'totalLabel' => 'Total Dibayar']);
            ?>

            <p class="bukti-state <?= $void ? 'is-belum' : 'is-lunas' ?>">
                <?= $void ? 'DIBATALKAN — ' . e((string) $receipt['void_reason']) : 'PEMBAYARAN DITERIMA — ' . e(rupiah($receipt['total'])) ?>
            </p>

            <div class="bukti-sign">
                <div><p>Wali Santri</p><span class="line"></span></div>
                <div><p>Penerima</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($meta): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
