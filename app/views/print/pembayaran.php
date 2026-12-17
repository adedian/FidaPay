<?php
/**
 * Bukti Pembayaran — satu transaksi: identitas, komponen (tagihan/dibayar/sisa/status), riwayat pembayaran, tanda tangan.
 * @var array  $payment hasil Payment::find()
 * @var bool   $meta    sertakan waktu cetak
 * @var string $by      nama pencetak
 */
use App\Models\Payment;
use App\Services\PrintService as P;

$this->set('title', 'Bukti Pembayaran — ' . $payment['code']);
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$t = $payment['totals'];
$st = Payment::STATUSES[$t['status']];

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => [], 'showDates' => false, 'showRows' => false,
    'p' => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => $meta],
    'summary' => $payment['code'] . ' • ' . count($payment['items']) . ' komponen',
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Bukti pembayaran <?= e($payment['code']) ?>">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">BUKTI PEMBAYARAN</h1>
            <p class="lap-sub">No. <b><?= e($payment['code']) ?></b></p>

            <dl class="bukti-ident">
                <div><dt>Tanggal</dt><dd>:</dd><dd class="v"><?= e(tanggal_id($payment['date'])) ?></dd></div>
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($payment['student']['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($payment['student']['nis'] ?: $payment['student']['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e($payment['jenjang'] . ' ' . $payment['kelas']) ?></dd></div>
                <?php if (!empty($payment['notes'])): ?><div><dt>Keterangan</dt><dd>:</dd><dd class="v"><?= e($payment['notes']) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Rincian Pembayaran</h2>
            <table class="lap-table">
                <thead><tr><th>No</th><th>Kategori</th><th>Keterangan</th><th class="num">Tagihan</th><th class="num">Dibayar</th><th class="num">Sisa</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($payment['items'] as $i => $it): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($it['category_label']) ?></td>
                        <td><?= e($it['detail']) ?><?php if (!empty($it['notes'])): ?><br><small><?= e($it['notes']) ?></small><?php endif; ?></td>
                        <td class="num"><?= e(P::num($it['due'])) ?></td>
                        <td class="num"><?= e(P::num($it['paid'])) ?></td>
                        <td class="num"><?= e(P::num($it['sisa'])) ?></td>
                        <td><?= e(Payment::STATUSES[$it['status']]) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="3">Total</td><td class="num"><?= e(P::num($t['due'])) ?></td><td class="num"><?= e(P::num($t['paid'])) ?></td><td class="num"><?= e(P::num($t['sisa'])) ?></td><td><?= e($st) ?></td></tr></tfoot>
            </table>

            <h2 class="lap-h2">Riwayat Pembayaran</h2>
            <table class="lap-table">
                <thead><tr><th>No</th><th>Tanggal</th><th>Komponen</th><th class="num">Nominal</th><th>Catatan</th></tr></thead>
                <tbody>
                <?php foreach ($payment['installments'] as $i => $n): ?>
                    <tr><td><?= $i + 1 ?></td><td><?= e(tanggal_id($n['paid_at'], true)) ?></td><td><?= e($n['item_label']) ?></td><td class="num"><?= e(P::num($n['amount'])) ?></td><td><?= e((string) $n['note']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$payment['installments']): ?><tr><td colspan="5" class="empty-row">Belum ada pembayaran tercatat.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($payment['installments']): ?><tfoot><tr><td colspan="3">Total dibayarkan</td><td class="num"><?= e(P::num($t['paid'])) ?></td><td></td></tr></tfoot><?php endif; ?>
            </table>

            <p class="bukti-state <?= $t['status'] === 'lunas' ? 'is-lunas' : 'is-belum' ?>">
                <?= $t['status'] === 'lunas' ? 'LUNAS' : e(mb_strtoupper($st)) . ' — sisa ' . e(rupiah($t['sisa'])) ?>
            </p>

            <div class="bukti-sign">
                <div><p>Wali Santri</p><span class="line"></span></div>
                <div><p>Penerima</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($meta): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
