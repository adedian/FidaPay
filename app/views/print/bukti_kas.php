<?php
/**
 * Bukti Pemasukan (BM) / Bukti Pengeluaran (BK) — satu transaksi kas/bank non-santri dari menu Pembayaran.
 * @var array      $m       Mutation::find()
 * @var array|null $account BankAccount::find()
 * @var bool       $meta    sertakan waktu cetak
 * @var string     $by      nama pencetak
 */
$masuk = $m['direction'] === 'in';
$title = $masuk ? 'BUKTI PEMASUKAN' : 'BUKTI PENGELUARAN';
$this->set('title', ($masuk ? 'Bukti Pemasukan — ' : 'Bukti Pengeluaran — ') . $m['code']);
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$void = $m['voided_at'] !== null;
$via = $m['account_name'];
if ($account !== null && $account['type'] !== 'kas') {
    $via .= implode('', array_map(static fn ($x) => ' — ' . $x, array_filter([(string) $account['bank_name'], (string) $account['account_number']]))) . ($account['account_holder'] ? ' a.n. ' . $account['account_holder'] : '');
} elseif ($account !== null) {
    $via .= ' (Kas / tunai)';
}

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => [], 'showDates' => false, 'showRows' => false,
    'p' => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => $meta],
    'summary' => $m['code'] . ' • ' . rupiah($m['amount']),
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="<?= e($title) ?> <?= e($m['code']) ?>">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title"><?= e($title) ?></h1>
            <p class="lap-sub">No. <b><?= e($m['code']) ?></b></p>

            <h2 class="lap-h2">Informasi Transaksi</h2>
            <dl class="bukti-ident">
                <div><dt>Nomor Bukti</dt><dd>:</dd><dd class="v"><?= e($m['code']) ?></dd></div>
                <div><dt>Tanggal</dt><dd>:</dd><dd class="v"><?= e(tanggal_dmy($m['date'])) ?></dd></div>
                <div><dt><?= $masuk ? 'Rekening Tujuan' : 'Rekening Sumber' ?></dt><dd>:</dd><dd class="v"><?= e($via) ?></dd></div>
                <div><dt>Jenis Transaksi</dt><dd>:</dd><dd class="v"><?= $masuk ? 'Pemasukan Lain' : 'Pengeluaran' ?></dd></div>
                <?php if (!empty($m['category'])): ?><div><dt>Kategori</dt><dd>:</dd><dd class="v"><?= e($m['category']) ?></dd></div><?php endif; ?>
                <?php if (!empty($m['party'])): ?><div><dt><?= $masuk ? 'Diterima dari' : 'Dibayarkan kepada' ?></dt><dd>:</dd><dd class="v"><?= e($m['party']) ?></dd></div><?php endif; ?>
                <?php if (!empty($m['ref_no'])): ?><div><dt>No. Referensi</dt><dd>:</dd><dd class="v"><?= e($m['ref_no']) ?></dd></div><?php endif; ?>
                <?php if (!empty($m['note'])): ?><div><dt>Keterangan</dt><dd>:</dd><dd class="v"><?= e($m['note']) ?></dd></div><?php endif; ?>
            </dl>

            <h2 class="lap-h2">Rincian</h2>
            <?php $this->partial('print/_pay_detail', [
                'lines' => [['uraian' => $m['description'], 'amount' => $m['amount']]],
                'total' => $void ? 0 : $m['amount'],
                'totalLabel' => $masuk ? 'Total Diterima' : 'Total Dikeluarkan',
            ]); ?>

            <p class="bukti-state <?= $void ? 'is-belum' : 'is-lunas' ?>">
                <?= $void ? 'DIBATALKAN — ' . e((string) $m['void_reason']) : ($masuk ? 'PEMASUKAN DITERIMA — ' : 'PENGELUARAN DIBAYARKAN — ') . e(rupiah($m['amount'])) ?>
            </p>

            <div class="bukti-sign">
                <div><p><?= $masuk ? 'Penyetor' : 'Penerima' ?></p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($meta): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
