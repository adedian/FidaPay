<?php
/**
 * Daftar Transaksi Pembayaran — uang masuk & keluar per kas/rekening, urut lama → baru, dengan saldo berjalan.
 * @var array  $f         filter (account, type, status, category, code, q, from, to)
 * @var array  $rows      baris (Mutation::ledger)
 * @var bool   $over      data dipotong karena melebihi batas
 * @var array  $sum       opening, in, out, closing
 * @var string $bankLabel nama kas/rekening terfilter ('' = semua)
 * @var array  $p         from,to,rows,meta
 * @var string $by        nama pencetak
 */
$this->set('title', 'Daftar Transaksi Pembayaran');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$period = $p['from'] !== '' || $p['to'] !== ''
    ? ($p['from'] !== '' ? tanggal_dmy($p['from']) : 'awal') . ' s/d ' . ($p['to'] !== '' ? tanggal_dmy($p['to']) : tanggal_dmy(date('Y-m-d')))
    : 'Semua tanggal';
$typeLabel = \App\Models\Mutation::TYPES[$f['type']] ?? '';
$selected = !empty($f['sel']);
$filtered = $selected || $f['q'] !== '' || $f['code'] !== '' || $f['type'] !== '' || $f['category'] !== '' || $f['student_id'] > 0 || $f['status'] !== 'semua';

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => true, 'showRows' => false, 'p' => $p,
    'summary' => count($rows) . ' baris • saldo akhir ' . rupiah($sum['closing']),
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Daftar transaksi pembayaran">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">DAFTAR TRANSAKSI PEMBAYARAN</h1>
            <p class="lap-sub">Periode: <b><?= e($period) ?></b></p>

            <dl class="bukti-ident">
                <div><dt>Rekening</dt><dd>:</dd><dd class="v"><?= e($bankLabel !== '' ? $bankLabel : 'Semua kas & rekening') ?></dd></div>
                <?php if ($typeLabel !== ''): ?><div><dt>Jenis Transaksi</dt><dd>:</dd><dd class="v"><?= e($typeLabel) ?></dd></div><?php endif; ?>
                <?php if ($f['status'] !== 'semua'): ?><div><dt>Status</dt><dd>:</dd><dd class="v"><?= $f['status'] === 'batal' ? 'Dibatalkan' : 'Berhasil (dihitung ke saldo)' ?></dd></div><?php endif; ?>
                <?php if ($f['code'] !== ''): ?><div><dt>Nomor Bukti</dt><dd>:</dd><dd class="v"><?= e($f['code']) ?></dd></div><?php endif; ?>
                <?php if ($selected): ?><div><dt>Cetak Detail</dt><dd>:</dd><dd class="v"><?= count($rows) ?> baris yang dipilih</dd></div><?php endif; ?>
                <?php if ($f['q'] !== ''): ?><div><dt>Pencarian</dt><dd>:</dd><dd class="v"><?= e($f['q']) ?></dd></div><?php endif; ?>
            </dl>

            <?php if ($over): ?><p class="print-draft no-print">Data melebihi batas cetak dan dipotong. Persempit rentang tanggal atau filter.</p><?php endif; ?>

            <table class="lap-table mut-table">
                <colgroup><col class="c-no"><col class="c-tgl"><col class="c-kode"><col class="c-via"><col class="c-ura"><col class="c-nom"><col class="c-nom"><col class="c-sal"></colgroup>
                <thead><tr><th class="ctr">No</th><th>Tanggal</th><th>Nomor Bukti</th><th>Rekening</th><th>Jenis &amp; Uraian</th><th class="num">Pemasukan</th><th class="num">Pengeluaran</th><th class="num">Saldo</th></tr></thead>
                <tbody>
                <?php if (!$filtered): ?>
                    <tr class="row-open"><td colspan="7"><?= $p['from'] !== '' ? 'Saldo awal periode' : 'Saldo awal' ?></td><td class="num"><?= e(rupiah($sum['opening'])) ?></td></tr>
                <?php endif; ?>
                <?php if ($rows === []): ?>
                    <tr><td colspan="8" class="empty-row">Tidak ada transaksi pada filter ini.</td></tr>
                <?php else: foreach ($rows as $i => $r): ?>
                    <tr>
                        <td class="ctr"><?= $i + 1 ?></td>
                        <td class="nowrap"><?= e(tanggal_dmy($r['date'])) ?></td>
                        <td><?= e((string) ($r['code'] ?: '—')) ?></td>
                        <td><?= e((string) ($r['account_name'] ?: '—')) ?></td>
                        <td><b><?= e($r['type_label']) ?></b><?= $r['voided'] ? ' (DIBATALKAN)' : '' ?><small><?= e($r['description']) ?><?php
                            $extra = array_filter([(string) $r['party'], $r['ref_no'] ? 'Ref: ' . $r['ref_no'] : '', (string) $r['note']]);
                            if ($extra) { echo ' — ' . e(implode(' • ', $extra)); } ?></small></td>
                        <td class="num"><?= $r['in'] ? e(rupiah($r['in'])) : '' ?></td>
                        <td class="num"><?= $r['out'] ? e(rupiah($r['out'])) : '' ?></td>
                        <td class="num"><?= $r['running'] === null ? '—' : e(rupiah($r['running'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="5">Total</td><td class="num"><?= e(rupiah($sum['in'])) ?></td><td class="num"><?= e(rupiah($sum['out'])) ?></td><td class="num"><?= $filtered ? '' : e(rupiah($sum['closing'])) ?></td></tr>
                </tfoot>
            </table>
            <p class="lap-meta">Saldo = saldo awal + pemasukan − pengeluaran, dihitung per rekening<?= $filtered ? '; pada kolom terakhir adalah saldo berjalan rekening masing-masing, bukan jumlah dari baris yang tampil' : '' ?>.</p>

            <div class="bukti-sign">
                <div><p>Mengetahui</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
