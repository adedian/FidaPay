<?php
/**
 * Mutasi Kas & Bank — buku besar per kas/rekening, urut lama → baru, dengan saldo berjalan.
 * @var array  $f         filter (account, dir, src, category, q, from, to)
 * @var array  $rows      baris (Mutation::ledger)
 * @var bool   $over      data dipotong karena melebihi batas
 * @var array  $sum       opening, in, out, closing
 * @var string $bankLabel nama kas/rekening terfilter ('' = semua)
 * @var array  $p         from,to,rows,meta
 * @var string $by        nama pencetak
 */
$this->set('title', 'Mutasi Kas & Bank');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }

$school = (string) \App\Models\Setting::get('school_name', '');
$period = $p['from'] !== '' || $p['to'] !== ''
    ? ($p['from'] !== '' ? tanggal_dmy($p['from']) : 'awal') . ' s/d ' . ($p['to'] !== '' ? tanggal_dmy($p['to']) : tanggal_dmy(date('Y-m-d')))
    : 'Semua tanggal';
$dirLabel = ['in' => 'Pemasukan saja', 'out' => 'Pengeluaran saja'][$f['dir']] ?? '';
$srcLabel = ['pay' => 'Pembayaran santri', 'mut' => 'Pemasukan / pengeluaran', 'adj' => 'Penyesuaian saldo'][$f['src']] ?? '';
$selected = !empty($f['sel']);
$filtered = $selected || $f['q'] !== '' || $f['dir'] !== '' || $f['src'] !== '' || $f['category'] !== '';

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => true, 'showRows' => false, 'p' => $p,
    'summary' => count($rows) . ' baris • saldo akhir ' . rupiah($sum['closing']),
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Mutasi kas dan bank">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <h1 class="lap-title">MUTASI KAS &amp; BANK</h1>
            <p class="lap-sub">Periode: <b><?= e($period) ?></b></p>

            <dl class="bukti-ident">
                <div><dt>Kas / Rekening</dt><dd>:</dd><dd class="v"><?= e($bankLabel !== '' ? $bankLabel : 'Semua kas & rekening') ?></dd></div>
                <?php if ($dirLabel !== ''): ?><div><dt>Jenis</dt><dd>:</dd><dd class="v"><?= e($dirLabel) ?></dd></div><?php endif; ?>
                <?php if ($srcLabel !== ''): ?><div><dt>Sumber</dt><dd>:</dd><dd class="v"><?= e($srcLabel) ?></dd></div><?php endif; ?>
                <?php if ($f['category'] !== ''): ?><div><dt>Kategori</dt><dd>:</dd><dd class="v"><?= e($f['category']) ?></dd></div><?php endif; ?>
                <?php if ($selected): ?><div><dt>Cetak Detail</dt><dd>:</dd><dd class="v"><?= count($rows) ?> baris yang dipilih</dd></div><?php endif; ?>
                <?php if ($f['q'] !== ''): ?><div><dt>Pencarian</dt><dd>:</dd><dd class="v"><?= e($f['q']) ?></dd></div><?php endif; ?>
            </dl>

            <?php if ($over): ?><p class="print-draft no-print">Data melebihi batas cetak dan dipotong. Persempit rentang tanggal atau filter.</p><?php endif; ?>

            <table class="lap-table mut-table">
                <colgroup><col class="c-no"><col class="c-tgl"><col class="c-kode"><col class="c-via"><col class="c-ura"><col class="c-nom"><col class="c-nom"><col class="c-sal"></colgroup>
                <thead><tr><th class="ctr">No</th><th>Tanggal</th><th>No. Bukti</th><th>Kas / Rekening</th><th>Keterangan</th><th class="num">Masuk</th><th class="num">Keluar</th><th class="num">Saldo</th></tr></thead>
                <tbody>
                <?php if (!$filtered): ?>
                    <tr class="row-open"><td colspan="7"><?= $p['from'] !== '' ? 'Saldo awal periode' : 'Saldo awal' ?></td><td class="num"><?= e(rupiah($sum['opening'])) ?></td></tr>
                <?php endif; ?>
                <?php if ($rows === []): ?>
                    <tr><td colspan="8" class="empty-row">Tidak ada mutasi pada filter ini.</td></tr>
                <?php else: foreach ($rows as $i => $r): ?>
                    <tr>
                        <td class="ctr"><?= $i + 1 ?></td>
                        <td class="nowrap"><?= e(tanggal_dmy($r['date'])) ?></td>
                        <td><?= e((string) ($r['code'] ?: '—')) ?></td>
                        <td><?= e((string) ($r['account_name'] ?: '—')) ?></td>
                        <td><?= e($r['description']) ?><?php if ($r['party'] || $r['ref_no']): ?><small><?= e(implode(' • ', array_filter([(string) $r['party'], $r['ref_no'] ? 'Ref: ' . $r['ref_no'] : '']))) ?></small><?php endif; ?></td>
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
            <?php if ($filtered): ?><p class="lap-meta">Saldo pada kolom terakhir adalah saldo berjalan kas/rekening masing-masing, bukan jumlah dari baris yang tampil.</p><?php endif; ?>

            <div class="bukti-sign">
                <div><p>Mengetahui</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>

            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
