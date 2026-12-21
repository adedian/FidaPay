<?php
/**
 * Bilah alat pratinjau (hanya layar). Variabel: $back [url,label], $action (URL form GET), $hidden (field tetap),
 * $p (from,to,rows,meta), $showDates (bool, default true), $showRows (bool), $summary (teks ringkas), $extra (HTML opsional, sudah di-escape).
 */
$hidden = $hidden ?? [];
?>
<div class="print-toolbar no-print">
    <div class="print-toolbar-inner">
        <a class="btn btn-ghost btn-sm print-back" href="<?= e(url($back[0])) ?>" data-back title="Kembali ke <?= e($back[1]) ?>" aria-label="Kembali ke <?= e($back[1]) ?>"><?= icon('arrow-left') ?><span class="print-back-text">Kembali</span></a>
        <strong class="print-toolbar-title">Pratinjau cetak</strong>
        <span class="muted small print-summary"><?= e($summary ?? '') ?></span>
        <span class="print-spacer"></span>
        <?php /* Hanya tampil di ponsel/tablet (print.css): ukuran pratinjau & opsi yang bisa dilipat */ ?>
        <div class="print-zoom" role="group" aria-label="Ukuran pratinjau">
            <button type="button" data-zoom="fit" aria-pressed="true">Pas</button>
            <button type="button" data-zoom="0.75" aria-pressed="false">75%</button>
            <button type="button" data-zoom="1" aria-pressed="false">100%</button>
        </div>
        <button type="button" class="btn btn-secondary btn-sm print-opt-toggle" aria-expanded="false" aria-controls="print-options"><?= icon('filter') ?>Opsi</button>
        <button type="button" class="btn btn-primary" id="btn-print"><?= icon('printer') ?>Cetak</button>
    </div>
    <form class="print-options" method="get" action="<?= e($action) ?>" id="print-options" data-autofilter>
        <?php foreach ($hidden as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
        <?php if (($showDates ?? true) === true): ?>
        <label>Dari <input class="input" type="date" name="from" value="<?= e($p['from']) ?>"></label>
        <label>Sampai <input class="input" type="date" name="to" value="<?= e($p['to']) ?>"></label>
        <?php endif; ?>
        <?php if (!empty($showRows)): ?>
        <label>Baris per halaman
            <select class="select" name="rows">
                <?php foreach (\App\Services\PrintService::ROWS as $n): ?><option value="<?= $n ?>"<?= $n === $p['rows'] ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label class="check"><input type="checkbox" name="meta" value="1"<?= $p['meta'] ? ' checked' : '' ?>> Sertakan waktu cetak</label>
        <?= $extra ?? '' ?>
        <button type="submit" class="btn btn-secondary btn-sm" data-apply>Terapkan</button>
    </form>
    <p class="print-tip">Kertas <b><?= e($paper ?? 'A4 potret') ?></b>. Di dialog cetak pilih skala <b>100%</b> dan matikan <b>“Header dan footer”</b> (Opsi lainnya) agar hasil sama dengan pratinjau.</p>
</div>
