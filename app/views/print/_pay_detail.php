<?php
/**
 * Tabel "Detail Pembayaran" pada bukti: No | Uraian Pembayaran | Nominal. Satu baris = satu tagihan yang benar-benar dibayar
 * pada transaksi itu; nominal = yang dibayarkan (bukan total tagihan); baris terakhir = Total Dibayar.
 *
 * @var array<int,array{uraian:string,amount:int,note?:?string}> $lines
 * @var int    $total
 * @var string $totalLabel
 */
$lines      = $lines ?? [];
$total      = $total ?? array_sum(array_column($lines, 'amount'));
$totalLabel = $totalLabel ?? 'Total Dibayar';
?>
<table class="lap-table pay-table pay-detail">
    <colgroup><col class="c-no"><col class="c-ura"><col class="c-nom"></colgroup>
    <thead><tr><th class="ctr">No</th><th>Uraian Pembayaran</th><th class="num">Nominal</th></tr></thead>
    <tbody>
    <?php if ($lines === []): ?>
        <tr><td colspan="3" class="empty-row">Tidak ada rincian.</td></tr>
    <?php else: foreach ($lines as $i => $l): ?>
        <tr>
            <td class="ctr"><?= $i + 1 ?></td>
            <td><?= e($l['uraian']) ?><?php if (!empty($l['note'])): ?><small class="pay-note"><?= e($l['note']) ?></small><?php endif; ?></td>
            <td class="num"><?= e(rupiah($l['amount'])) ?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
    <tfoot><tr><td colspan="2"><?= e($totalLabel) ?></td><td class="num"><?= e(rupiah($total)) ?></td></tr></tfoot>
</table>
