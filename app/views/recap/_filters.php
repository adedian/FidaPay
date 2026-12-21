<?php
/**
 * Bilah filter rekap (form GET biasa; halaman dirender di server sehingga cetak & ekspor memakai filter yang sama).
 * @var array  $f          filter aktif
 * @var string $action     URL halaman
 * @var array  $categories kode => nama
 * @var array  $statuses   kode => label
 * @var array  $years      int[]
 * @var bool   $santri     true = Rekap Tagihan Santri (ada Nama/NIS), false = Rekap Tarif (ada Jenis Tarif)
 * @var array  $jenis      string[] pilihan jenis tarif (hanya Rekap Tarif)
 */
$more = ($f['month'] ?? 0) > 0 || ($f['year'] ?? 0) > 0 || ($f['from'] ?? '') !== '' || ($f['to'] ?? '') !== '';
$count = (int) (($f['month'] ?? 0) > 0) + (int) (($f['year'] ?? 0) > 0) + (int) (($f['from'] ?? '') !== '') + (int) (($f['to'] ?? '') !== '');
?>
<form class="toolbar<?= $more ? ' is-open' : '' ?>" id="recap-filters" data-autofilter method="get" action="<?= e($action) ?>" role="search" autocomplete="off">
    <?php if ($santri): ?>
    <div class="field field-grow">
        <label class="label" for="f-q">Nama santri</label>
        <div class="input-icon"><?= icon('search') ?><input class="input" type="text" id="f-q" name="q" value="<?= e($f['q']) ?>" placeholder="Cari / pilih nama santri" maxlength="100" data-pick="name"></div>
    </div>
    <div class="field">
        <label class="label" for="f-nis">NIS</label>
        <input class="input" type="text" id="f-nis" name="nis" value="<?= e($f['nis']) ?>" placeholder="Cari / pilih NIS" maxlength="30" data-pick="nis">
    </div>
    <?php endif; ?>
    <div class="field">
        <label class="label" for="f-category">Kategori</label>
        <select class="select" id="f-category" name="category" data-autosubmit data-reset="f-jenis">
            <option value="">Semua kategori</option>
            <?php foreach ($categories as $k => $label): ?><option value="<?= e($k) ?>"<?= $f['category'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <?php if (!$santri): ?>
    <div class="field">
        <label class="label" for="f-jenis">Jenis tarif</label>
        <select class="select" id="f-jenis" name="jenis" data-autosubmit>
            <option value="">Semua jenis</option>
            <?php foreach ($jenis as $j): ?><option value="<?= e($j) ?>"<?= mb_strtolower($f['jenis']) === mb_strtolower($j) ? ' selected' : '' ?>><?= e($j) ?></option><?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="field">
        <label class="label" for="f-status">Status</label>
        <select class="select" id="f-status" name="status" data-autosubmit>
            <option value="">Semua status</option>
            <?php foreach ($statuses as $k => $label): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </div>
    <button type="button" class="btn btn-secondary toolbar-toggle" id="f-toggle" aria-expanded="<?= $more ? 'true' : 'false' ?>" aria-controls="f-more">
        <?= icon('filter') ?><span>Periode</span><?php if ($count > 0): ?><span class="badge badge-gold"><?= $count ?></span><?php endif; ?>
    </button>
    <div class="toolbar-more" id="f-more">
        <div class="field">
            <label class="label" for="f-month">Bulan</label>
            <select class="select" id="f-month" name="month">
                <option value="">Semua bulan</option>
                <?php foreach (bulan_list() as $n => $b): ?><option value="<?= $n ?>"<?= $f['month'] === $n ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label class="label" for="f-year">Tahun</label>
            <select class="select" id="f-year" name="year">
                <option value="">Semua tahun</option>
                <?php foreach ($years as $y): ?><option value="<?= $y ?>"<?= $f['year'] === $y ? ' selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label class="label" for="f-from">Tanggal tagihan dari</label>
            <input class="input" type="date" id="f-from" name="from" value="<?= e($f['from']) ?>">
        </div>
        <div class="field">
            <label class="label" for="f-to">Sampai</label>
            <input class="input" type="date" id="f-to" name="to" value="<?= e($f['to']) ?>">
        </div>
    </div>
    <div class="toolbar-actions">
        <button type="submit" class="btn btn-primary" data-apply><?= icon('search') ?>Terapkan</button>
        <a class="btn btn-ghost" href="<?= e($action) ?>">Atur ulang</a>
    </div>
</form>
