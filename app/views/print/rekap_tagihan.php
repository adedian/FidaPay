<?php
/**
 * Cetak Rekap Tagihan Santri: semua santri ($mode='all') atau satu santri ($mode='student').
 * @var string     $mode
 * @var array|null $data    RecapService::santri() (mode all)
 * @var array|null $detail  RecapService::santriDetail() (mode student)
 * @var string     $filter  ringkasan filter
 * @var array      $p       meta
 * @var string     $by      nama pencetak
 */
use App\Services\RecapService;

$this->set('title', $mode === 'student' ? 'Rekap Tagihan — ' . $detail['student']['name'] : 'Rekap Tagihan Santri');
if (!empty($_GET['autoprint'])) { $this->set('autoprint', true); }
$school = (string) \App\Models\Setting::get('school_name', '');
$label  = static fn (string $s): string => RecapService::SANTRI_STATUSES[$s] ?? $s;

$this->partial('partials/print_toolbar', [
    'back' => $back, 'action' => $action, 'hidden' => $hidden, 'showDates' => false, 'showRows' => false, 'p' => $p,
    'summary' => $mode === 'student' ? rupiah($detail['sum']['due']) . ' tagihan' : $data['totals']['santri'] . ' santri • ' . rupiah($data['totals']['due']),
]);
?>
<main class="print-area">
    <section class="sheet" aria-label="Rekap tagihan">
        <div class="lap bukti">
            <?php if ($school !== ''): ?><p class="bukti-school"><?= e($school) ?></p><?php endif; ?>
            <?php if ($mode === 'student'): $s = $detail['student']; $sum = $detail['sum']; ?>
            <h1 class="lap-title">REKAP TAGIHAN SANTRI</h1>
            <dl class="bukti-ident">
                <div><dt>Nama Santri</dt><dd>:</dd><dd class="v"><?= e($s['name']) ?></dd></div>
                <div><dt>NIS / ID</dt><dd>:</dd><dd class="v"><?= e($s['nis'] ?: $s['code']) ?></dd></div>
                <div><dt>Jenjang / Kelas</dt><dd>:</dd><dd class="v"><?= e(trim($s['jenjang'] . ' ' . $s['kelas'])) ?></dd></div>
                <div><dt>Filter</dt><dd>:</dd><dd class="v"><?= e($filter) ?></dd></div>
            </dl>

            <h2 class="lap-h2">Rincian Tagihan</h2>
            <table class="lap-table rekap-tagihan-table">
                <colgroup><col class="c-no"><col class="c-kat"><col class="c-ket"><col class="c-rp"><col class="c-rp"><col class="c-rp"><col class="c-st"></colgroup>
                <thead><tr><th>No</th><th>Kategori</th><th>Keterangan</th><th class="num">Tagihan</th><th class="num">Dibayar</th><th class="num">Sisa</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$detail['invoices']): ?>
                    <tr><td colspan="7" class="empty-row">Belum ada tagihan untuk santri ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($detail['invoices'] as $i => $r): ?>
                    <tr>
                        <td class="ctr"><?= $i + 1 ?></td>
                        <td><?= e($r['category_label']) ?></td>
                        <td><?= e($r['detail'] !== '' ? $r['detail'] : $r['category_label']) ?></td>
                        <td class="num"><?= e(rupiah($r['due'])) ?></td>
                        <td class="num"><?= e(rupiah($r['paid'])) ?></td>
                        <td class="num"><?= e(rupiah($r['sisa'])) ?></td>
                        <td><?= e($label($r['status'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($detail['invoices']): ?>
                <tfoot><tr>
                    <td colspan="3">TOTAL</td>
                    <td class="num"><?= e(rupiah($sum['due'])) ?></td>
                    <td class="num"><?= e(rupiah($sum['paid'])) ?></td>
                    <td class="num"><?= e(rupiah($sum['sisa'])) ?></td>
                    <td><?= e($label($sum['status'])) ?></td>
                </tr></tfoot>
                <?php endif; ?>
            </table>
            <?php else: $t = $data['totals']; ?>
            <h1 class="lap-title">REKAP TAGIHAN SANTRI</h1>
            <p class="lap-sub">Filter: <b><?= e($filter) ?></b></p>

            <table class="lap-table lap-summary">
                <tbody>
                    <tr><th>Total Santri</th><td class="num"><?= e(angka($t['santri'])) ?></td><th>Total Tagihan</th><td class="num"><?= e(rupiah($t['due'])) ?></td></tr>
                    <tr><th>Santri Belum Lunas</th><td class="num"><?= e(angka($t['santri_belum_lunas'])) ?></td><th>Pembayaran Diterima</th><td class="num"><?= e(rupiah($t['paid'])) ?></td></tr>
                    <tr><th>Tagihan Lunas</th><td class="num"><?= e(angka($t['tagihan_lunas'])) ?></td><th>Total Sisa</th><td class="num"><?= e(rupiah($t['sisa'])) ?></td></tr>
                    <tr><th>Tagihan Belum Dibayar</th><td class="num"><?= e(angka($t['tagihan_belum_bayar'])) ?></td><th>Tagihan Dibayar Sebagian</th><td class="num"><?= e(angka($t['tagihan_sebagian'])) ?></td></tr>
                </tbody>
            </table>

            <h2 class="lap-h2">Rincian per Santri</h2>
            <table class="lap-table rekap-tagihan-table rekap-all">
                <colgroup><col class="c-no"><col class="c-nama"><col class="c-nis"><col class="c-rp"><col class="c-rp"><col class="c-rp"><col class="c-st"></colgroup>
                <thead><tr><th>No</th><th>Nama Santri</th><th>NIS</th><th class="num">Total Tagihan</th><th class="num">Total Dibayar</th><th class="num">Sisa</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$data['rows']): ?>
                    <tr><td colspan="7" class="empty-row">Tidak ada santri pada filter ini.</td></tr>
                <?php endif; ?>
                <?php foreach ($data['rows'] as $i => $r): ?>
                    <tr>
                        <td class="ctr"><?= $i + 1 ?></td>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['nis'] ?: $r['code']) ?></td>
                        <td class="num"><?= e(rupiah($r['due'])) ?></td>
                        <td class="num"><?= e(rupiah($r['paid'])) ?></td>
                        <td class="num"><?= e(rupiah($r['sisa'])) ?></td>
                        <td><?= e($label($r['status'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($data['rows']): ?>
                <tfoot><tr>
                    <td colspan="3">TOTAL</td>
                    <td class="num"><?= e(rupiah($t['due'])) ?></td>
                    <td class="num"><?= e(rupiah($t['paid'])) ?></td>
                    <td class="num"><?= e(rupiah($t['sisa'])) ?></td>
                    <td></td>
                </tr></tfoot>
                <?php endif; ?>
            </table>
            <?php endif; ?>

            <div class="bukti-sign">
                <div><p>Mengetahui</p><span class="line"></span></div>
                <div><p>Petugas</p><span class="line"></span><small><?= e($by) ?></small></div>
            </div>
            <?php if ($p['meta']): ?><p class="lap-meta">Dicetak <?= e(tanggal_id(date('Y-m-d')) . ' ' . date('H:i')) ?> oleh <?= e($by) ?></p><?php endif; ?>
        </div>
    </section>
</main>
