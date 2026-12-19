<?php
/**
 * Tabel pembayaran enam kolom (dipakai Lembar Tagihan, Bukti Pembayaran, dan Laporan Pembayaran):
 * No | Tanggal | No Pembayaran | Bayar Melalui | Uraian | Nominal.
 * Satu baris = satu detail pembayaran yang benar-benar diterima (nominal dibayar, bukan nominal tagihan).
 *
 * @var array<int,array{date:string,code:?string,bank:?string,uraian:string,amount:int}> $lines urut sesuai cetak
 * @var int|null    $total      total yang ditampilkan (default: jumlah nominal baris)
 * @var string      $emptyText  teks bila tidak ada baris
 * @var string      $totalLabel label baris total
 */
$lines      = $lines ?? [];
$total      = $total ?? array_sum(array_column($lines, 'amount'));
$emptyText  = $emptyText ?? 'Belum ada pembayaran.';
$totalLabel = $totalLabel ?? 'Total Pembayaran';
?>
<table class="lap-table pay-table">
    <colgroup><col class="c-no"><col class="c-tgl"><col class="c-kode"><col class="c-via"><col class="c-ura"><col class="c-nom"></colgroup>
    <thead><tr><th class="ctr">No</th><th>Tanggal</th><th>No Pembayaran</th><th>Bayar Melalui</th><th>Uraian</th><th class="num">Nominal</th></tr></thead>
    <tbody>
    <?php if ($lines === []): ?>
        <tr><td colspan="6" class="empty-row"><?= e($emptyText) ?></td></tr>
    <?php else: foreach ($lines as $i => $l): ?>
        <tr>
            <td class="ctr"><?= $i + 1 ?></td>
            <td class="nowrap"><?= e(tanggal_dmy($l['date'])) ?></td>
            <td class="nowrap"><?= e((string) ($l['code'] ?: '—')) ?></td>
            <td><?= e((string) ($l['bank'] ?: '—')) ?></td>
            <td><?= e($l['uraian']) ?></td>
            <td class="num"><?= e(rupiah($l['amount'])) ?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
    <tfoot><tr><td colspan="5"><?= e($totalLabel) ?></td><td class="num"><?= e(rupiah($total)) ?></td></tr></tfoot>
</table>
