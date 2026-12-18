<?php
/**
 * Lembar Tagihan — satu tagihan: identitas, rincian kewajiban, sisa, riwayat pembayaran aktif, tanda tangan.
 * @var array  $invoice hasil Invoice::find()
 * @var bool   $meta    sertakan waktu cetak
 * @var string $by      nama pencetak
 */
use App\Services\PrintService as P;

$this->set('title', 'Tagihan — ' . $invoice['code']);
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$stateLabel = ['belum_bayar' => 'BELUM DIBAYAR', 'belum_lunas' => 'BELUM LUNAS', 'lunas' => 'LUNAS'][$invoice['status']] ?? '';
$active = array_values(array_filter($invoice['history'], static fn (array $h): bool => !$h['voided']));

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => [], 'showDates' => false, 'showRows' => false,
    'p' => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => $meta],
    'summary' => $invoice['code'] . ' • ' . $invoice['student'],
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Tagihan <?= e($invoice['code']) ?>">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">TAGIHAN PEMBAYARAN</h1>
            <p class="lap-sub">No. <b><?= e($invoice['code']) ?></b></p>

            <dl class="bukti-ident">
                <div><dt>Tanggal Tagihan</dt><dd>:</dd><dd class="v"><?= e(tanggal_id($invoice['date'])) ?></dd></div>
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($invoice['student']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($invoice['nis'] ?: $invoice['student_code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e($invoice['jenjang'] . ' ' . $invoice['kelas']) ?></dd></div>
                <?php if (!empty($invoice['due_date'])): ?><div><dt>Jatuh Tempo</dt><dd>:</dd><dd class="v"><?= e(tanggal_id($invoice['due_date'])) ?></dd></div><?php endif; ?>
                <?php if (!empty($invoice['notes'])): ?><div><dt>Catatan</dt><dd>:</dd><dd class="v"><?= e($invoice['notes']) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Rincian Tagihan</h2>
            <table class="lap-table">
                <thead><tr><th>Kategori</th><th>Keterangan</th><th class="num">Total Tagihan</th><th class="num">Terbayar</th><th class="num">Sisa</th></tr></thead>
                <tbody>
                    <tr>
                        <td><?= e($invoice['category_label']) ?></td>
                        <td><?= e($invoice['detail']) ?></td>
                        <td class="num"><?= e(P::num($invoice['due'])) ?></td>
                        <td class="num"><?= e(P::num($invoice['paid'])) ?></td>
                        <td class="num"><?= e(P::num($invoice['sisa'])) ?></td>
                    </tr>
                </tbody>
            </table>

            <?php if ($active): ?>
            <h2 class="lap-h2">Riwayat Pembayaran</h2>
            <table class="lap-table">
                <thead><tr><th>No</th><th>Tanggal</th><th>No. Pembayaran</th><th>Sumber</th><th class="num">Nominal</th></tr></thead>
                <tbody>
                <?php foreach ($active as $i => $h): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e(tanggal_id($h['paid_at'])) ?></td>
                        <td><?= e((string) ($h['receipt_code'] ?? '—')) ?></td>
                        <td><?= e((string) ($h['bank'] ?? '—')) ?></td>
                        <td class="num"><?= e(P::num($h['amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="4">Total terbayar</td><td class="num"><?= e(P::num($invoice['paid'])) ?></td></tr></tfoot>
            </table>
            <?php endif; ?>

            <p class="bukti-state <?= $invoice['status'] === 'lunas' ? 'is-lunas' : 'is-belum' ?>">
                <?= e($stateLabel) ?><?= $invoice['sisa'] > 0 ? ' — SISA TAGIHAN ' . e(rupiah($invoice['sisa'])) : '' ?>
            </p>

            <div class="bukti-sign">
                <div><p>Wali Santri</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($meta): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
