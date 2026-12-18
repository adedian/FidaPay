<?php
/**
 * Bukti Pembayaran — satu transaksi pembayaran: identitas, rekening sumber (informasi), rincian tagihan yang dibayar, tanda tangan.
 * @var array  $receipt hasil Receipt::find()
 * @var bool   $meta    sertakan waktu cetak
 * @var string $by      nama pencetak
 */
use App\Services\PrintService as P;

$this->set('title', 'Bukti Pembayaran — ' . $receipt['code']);
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$void = $receipt['status'] === 'batal';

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

            <dl class="bukti-ident">
                <div><dt>Tanggal</dt><dd>:</dd><dd class="v"><?= e(tanggal_id($receipt['date'])) ?></dd></div>
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($receipt['student']['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($receipt['student']['nis'] ?: $receipt['student']['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e($receipt['jenjang'] . ' ' . $receipt['kelas']) ?></dd></div>
                <?php if ($receipt['bank'] !== null): ?><div><dt>Sumber Pembayaran</dt><dd>:</dd><dd class="v"><?= e(($receipt['bank']['type'] === 'kas' ? 'Kas — ' : 'Rekening — ') . $receipt['bank']['name']) ?></dd></div><?php endif; ?>
                <?php if (!empty($receipt['notes'])): ?><div><dt>Keterangan</dt><dd>:</dd><dd class="v"><?= e($receipt['notes']) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Rincian Pembayaran</h2>
            <table class="lap-table">
                <thead><tr><th>No</th><th>Kategori</th><th>Keterangan</th><th class="num">Tagihan</th><th class="num">Dibayar</th><th class="num">Sisa Setelah Bayar</th></tr></thead>
                <tbody>
                <?php foreach ($receipt['details'] as $i => $d): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($d['category_label']) ?></td>
                        <td><?= e($d['detail']) ?><?php if (!empty($d['notes'])): ?><br><small><?= e($d['notes']) ?></small><?php endif; ?></td>
                        <td class="num"><?= e(P::num($d['due'])) ?></td>
                        <td class="num"><?= e(P::num($d['amount'])) ?></td>
                        <td class="num"><?= $d['sisa_after'] === null ? '—' : e(P::num($d['sisa_after'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4">Total pembayaran</td><td class="num"><?= e(P::num($receipt['total'])) ?></td><td></td></tr></tfoot>
            </table>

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
