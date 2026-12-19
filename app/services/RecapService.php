<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\Recap;
use App\Services\Export\TableExport;
use DateTimeImmutable;

/**
 * Rekap Tarif Transaksi dan Rekap Tagihan Santri: normalisasi filter, penyusunan baris/total, dan tabel ekspor.
 * Hanya membaca database (lewat App\Models\Recap) — tidak mengubah data tagihan atau pembayaran.
 */
final class RecapService
{
    public const EXPORT_MAX_ROWS = 5000;

    public const SANTRI_STATUSES = [
        'belum_bayar'   => 'Belum Dibayar',
        'belum_lunas'   => 'Belum Lunas',
        'lunas'         => 'Lunas',
        'tanpa_tagihan' => 'Tanpa Tagihan',
    ];

    /* ---------- Filter ---------- */

    public static function filters(array $q): array
    {
        $str  = static fn (string $k): string => is_string($q[$k] ?? null) ? trim((string) $q[$k]) : '';
        $date = static function (string $v): string {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return ($d && $d->format('Y-m-d') === $v) ? $v : '';
        };
        $from = $date($str('from'));
        $to   = $date($str('to'));
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $month = (int) $str('month');
        $year  = (int) $str('year');
        $cat   = $str('category');

        return [
            'category'   => PaymentCategory::exists($cat) ? $cat : '',
            'jenis'      => mb_substr($str('jenis'), 0, 150),
            'status'     => $str('status'),
            'from'       => $from,
            'to'         => $to,
            'month'      => $month >= 1 && $month <= 12 ? $month : 0,
            'year'       => $year >= 2000 && $year <= 2100 ? $year : 0,
            'q'          => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $str('q'))), 0, 100),
            'nis'        => mb_substr($str('nis'), 0, 30),
            'student_id' => max(0, (int) $str('student_id')),
        ];
    }

    /** Ringkasan filter untuk judul cetak/ekspor. */
    public static function filterLabel(array $f, bool $santri): string
    {
        $parts = [];
        if ($f['q'] !== '') { $parts[] = 'Nama: ' . $f['q']; }
        if ($f['nis'] !== '') { $parts[] = 'NIS: ' . $f['nis']; }
        if ($f['category'] !== '') { $parts[] = 'Kategori: ' . PaymentCategory::name($f['category']); }
        if ($f['jenis'] !== '') { $parts[] = 'Jenis: ' . $f['jenis']; }
        if ($f['month'] > 0) { $parts[] = 'Bulan: ' . bulan_nama($f['month']); }
        if ($f['year'] > 0) { $parts[] = 'Tahun: ' . $f['year']; }
        if ($f['from'] !== '' || $f['to'] !== '') {
            $parts[] = 'Tanggal tagihan: ' . ($f['from'] !== '' ? tanggal_dmy($f['from']) : 'awal') . ' s/d ' . ($f['to'] !== '' ? tanggal_dmy($f['to']) : 'sekarang');
        }
        if ($f['status'] !== '') {
            $label = $santri ? (self::SANTRI_STATUSES[$f['status']] ?? '') : (Invoice::STATUSES[$f['status']] ?? '');
            if ($label !== '') { $parts[] = 'Status: ' . $label; }
        }
        return $parts ? implode(' • ', $parts) : 'Semua data';
    }

    /** Pilihan tahun untuk filter: tahun periode tagihan yang ada + tahun berjalan. @return int[] */
    public static function years(): array
    {
        $ys = array_map('intval', array_column(Database::fetchAll('SELECT DISTINCT period_year AS y FROM payment_items WHERE deleted_at IS NULL AND period_year IS NOT NULL'), 'y'));
        $ys[] = (int) date('Y');
        $ys = array_values(array_unique($ys));
        rsort($ys);
        return $ys;
    }

    /* ---------- Rekap Tarif Transaksi ---------- */

    /**
     * @return array{rows:array,groups:array,totals:array,stats:array,filters:array}
     */
    public static function tarif(array $query): array
    {
        $f = self::filters($query);
        $f['status'] = isset(Invoice::STATUSES[$f['status']]) ? $f['status'] : '';

        // Filter yang menyangkut tagihan (periode/status) menyembunyikan tarif yang tidak punya tagihan di rentang itu.
        $billingFilter = $f['status'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['month'] > 0 || $f['year'] > 0;

        $rows = [];
        $key  = static fn (string $c, string $j, int $t): string => $c . "\x1f" . mb_strtolower($j) . "\x1f" . $t;
        $blank = static fn (string $c, string $j, int $t): array => [
            'category' => $c, 'jenis' => $j, 'tarif' => $t, 'santri_tarif' => 0, 'santri_ditagih' => 0,
            'n' => 0, 'due' => 0, 'paid' => 0, 'sisa' => 0, 'master' => false,
        ];

        foreach (Recap::billedByTariff($f) as $r) {
            $k = $key($r['category'], $r['jenis'], $r['tarif']);
            $rows[$k] ??= $blank($r['category'], $r['jenis'], $r['tarif']);
            $rows[$k]['santri_ditagih'] = $r['santri'];
            $rows[$k]['n'] = $r['n'];
            $rows[$k]['due'] = $r['due'];
            $rows[$k]['paid'] = $r['paid'];
        }
        if (!$billingFilter) {
            foreach (Recap::studentTariffs($f) as $r) {
                $k = $key($r['category'], $r['jenis'], $r['tarif']);
                $rows[$k] ??= $blank($r['category'], $r['jenis'], $r['tarif']);
                $rows[$k]['santri_tarif'] = $r['santri'];
            }
            foreach (Recap::referenceTariffs($f) as $r) {
                $k = $key($r['category'], $r['jenis'], $r['tarif']);
                $rows[$k] ??= $blank($r['category'], $r['jenis'], $r['tarif']);
                $rows[$k]['master'] = true;
            }
        }

        $cats  = array_keys(PaymentCategory::all());
        $order = array_flip($cats);
        foreach ($rows as &$r) {
            $r['sisa'] = max(0, $r['due'] - $r['paid']);
            $r['category_name'] = PaymentCategory::name($r['category']);
            $r['label'] = $r['jenis'] !== '' ? $r['jenis'] : ($r['category'] === 'spp' ? 'SPP bulanan' : $r['category_name']);
        }
        unset($r);
        $rows = array_values($rows);
        usort($rows, static function (array $a, array $b) use ($order): int {
            return [$order[$a['category']] ?? 99, mb_strtolower($a['jenis']), $a['tarif']] <=> [$order[$b['category']] ?? 99, mb_strtolower($b['jenis']), $b['tarif']];
        });

        $byCat = Recap::billedByCategory($f);
        $groups = [];
        foreach ($rows as $r) {
            $c = $r['category'];
            $groups[$c] ??= ['category' => $c, 'name' => $r['category_name'], 'rows' => [], 'n' => 0, 'due' => 0, 'paid' => 0, 'sisa' => 0, 'santri_tarif' => 0];
            $groups[$c]['rows'][] = $r;
            $groups[$c]['n'] += $r['n'];
            $groups[$c]['due'] += $r['due'];
            $groups[$c]['paid'] += $r['paid'];
            $groups[$c]['sisa'] += $r['sisa'];
            $groups[$c]['santri_tarif'] += $r['santri_tarif'];
        }
        foreach ($groups as $c => &$g) {
            $g['santri_ditagih'] = $byCat[$c]['santri'] ?? 0; // santri unik per kategori (bukan jumlah baris)
        }
        unset($g);

        $totals = [
            'tarif'          => count($rows),
            'santri_tarif'   => array_sum(array_column($rows, 'santri_tarif')),
            'santri_ditagih' => Recap::billedStudentCount($f),
            'n'              => array_sum(array_column($rows, 'n')),
            'due'            => array_sum(array_column($rows, 'due')),
            'paid'           => array_sum(array_column($rows, 'paid')),
        ];
        $totals['sisa'] = max(0, $totals['due'] - $totals['paid']);

        return ['rows' => $rows, 'groups' => array_values($groups), 'totals' => $totals, 'filters' => $f];
    }

    public static function tarifTable(array $query, string $by): array
    {
        $d = self::tarif($query);
        $rows = [];
        $i = 0;
        foreach ($d['groups'] as $g) {
            foreach ($g['rows'] as $r) {
                $rows[] = [
                    'no' => ++$i, 'category' => $r['category_name'], 'jenis' => $r['label'], 'tarif' => $r['tarif'],
                    'santri_tarif' => $r['santri_tarif'], 'santri_ditagih' => $r['santri_ditagih'], 'n' => $r['n'],
                    'due' => $r['due'], 'paid' => $r['paid'], 'sisa' => $r['sisa'],
                ];
            }
        }
        $meta = [
            'Filter: ' . self::filterLabel($d['filters'], false),
            'Nominal tarif = nominal pada tagihan yang sudah dibuat (bisa berbeda dari tarif Master Data saat ini).',
            'Diekspor: ' . tanggal_id(date('Y-m-d')) . ' ' . date('H:i') . ' oleh ' . $by,
        ];
        return [
            'rows' => count($rows),
            'table' => new TableExport(
                'Rekap Tarif Transaksi', $meta,
                [
                    ['key' => 'no', 'label' => 'No', 'type' => 'int', 'width' => 6],
                    ['key' => 'category', 'label' => 'Kategori', 'type' => 'text', 'width' => 16],
                    ['key' => 'jenis', 'label' => 'Jenis / Nama Tarif', 'type' => 'text', 'width' => 28],
                    ['key' => 'tarif', 'label' => 'Nominal Tarif (Rp)', 'type' => 'money', 'width' => 18],
                    ['key' => 'santri_tarif', 'label' => 'Santri Bertarif', 'type' => 'int', 'width' => 12],
                    ['key' => 'santri_ditagih', 'label' => 'Santri Ditagih', 'type' => 'int', 'width' => 12],
                    ['key' => 'n', 'label' => 'Jumlah Tagihan', 'type' => 'int', 'width' => 12],
                    ['key' => 'due', 'label' => 'Total Tagihan (Rp)', 'type' => 'money', 'width' => 18],
                    ['key' => 'paid', 'label' => 'Total Terbayar (Rp)', 'type' => 'money', 'width' => 18],
                    ['key' => 'sisa', 'label' => 'Total Sisa (Rp)', 'type' => 'money', 'width' => 18],
                ],
                $rows,
                ['jenis' => 'TOTAL', 'santri_tarif' => $d['totals']['santri_tarif'], 'santri_ditagih' => $d['totals']['santri_ditagih'], 'n' => $d['totals']['n'],
                 'due' => $d['totals']['due'], 'paid' => $d['totals']['paid'], 'sisa' => $d['totals']['sisa']],
                'Rekap Tarif'
            ),
        ];
    }

    /* ---------- Rekap Tagihan Santri ---------- */

    /** @return array{rows:array,totals:array,filters:array} */
    public static function santri(array $query): array
    {
        $f = self::filters($query);
        $f['status'] = isset(self::SANTRI_STATUSES[$f['status']]) ? $f['status'] : '';
        $rows = Recap::students($f);

        $t = ['santri' => count($rows), 'n' => 0, 'due' => 0, 'paid' => 0, 'sisa' => 0, 'santri_belum_lunas' => 0,
              'tagihan_lunas' => 0, 'tagihan_belum_bayar' => 0, 'tagihan_sebagian' => 0, 'tanpa_tagihan' => 0];
        foreach ($rows as $r) {
            $t['n'] += $r['n'];
            $t['due'] += $r['due'];
            $t['paid'] += $r['paid'];
            $t['sisa'] += $r['sisa'];
            $t['tagihan_lunas'] += $r['n_lunas'];
            $t['tagihan_belum_bayar'] += $r['n_belum'];
            $t['tagihan_sebagian'] += $r['n_sebagian'];
            if ($r['sisa'] > 0) { $t['santri_belum_lunas']++; }
            if ($r['n'] === 0) { $t['tanpa_tagihan']++; }
        }
        return ['rows' => $rows, 'totals' => $t, 'filters' => $f];
    }

    /** @return array{student:array,invoices:array,sum:array,filters:array}|null */
    public static function santriDetail(int $id, array $query): ?array
    {
        $student = \App\Models\Student::find($id);
        if ($student === null) {
            return null;
        }
        $f = self::filters($query);
        $f['status'] = isset(Invoice::STATUSES[$f['status']]) ? $f['status'] : '';
        $inv = Recap::studentInvoices($id, $f);
        $sum = ['n' => count($inv), 'due' => array_sum(array_column($inv, 'due')), 'paid' => array_sum(array_column($inv, 'paid'))];
        $sum['sisa'] = max(0, $sum['due'] - $sum['paid']);
        $sum['status'] = $sum['n'] === 0 ? 'tanpa_tagihan' : Invoice::status($sum['due'], $sum['paid']);
        return ['student' => $student, 'invoices' => $inv, 'sum' => $sum, 'filters' => $f];
    }

    /** Batas kartu per sekali cetak massal (menjaga ukuran halaman & memori). */
    public const KARTU_MAX = 200;

    /** @return array{n:int,due:int,paid:int,sisa:int,status:string} */
    private static function sumInvoices(array $inv): array
    {
        $s = ['n' => count($inv), 'due' => (int) array_sum(array_column($inv, 'due')), 'paid' => (int) array_sum(array_column($inv, 'paid'))];
        $s['sisa'] = max(0, $s['due'] - $s['paid']);
        $s['status'] = $s['n'] === 0 ? 'tanpa_tagihan' : Invoice::status($s['due'], $s['paid']);
        return $s;
    }

    /**
     * Kartu satu santri: identitas, tarif (Master Data), dan tagihan sesuai filter.
     * @return array{card:array,filters:array}|null
     */
    public static function kartuOne(int $id, array $query): ?array
    {
        $d = self::santriDetail($id, $query);
        if ($d === null) {
            return null;
        }
        $s = $d['student'];
        return [
            'card' => [
                'id' => $s['id'], 'name' => $s['name'], 'nis' => $s['nis'], 'code' => $s['code'], 'jenjang' => $s['jenjang'], 'kelas' => $s['kelas'],
                'student_status' => $s['status'], 'fees' => $s['fees'] ?? [], 'invoices' => $d['invoices'], 'sum' => $d['sum'],
            ],
            'filters' => $d['filters'],
        ];
    }

    /**
     * Kartu semua santri yang lolos filter Rekap Tagihan Santri (maks. KARTU_MAX). Tagihan tiap kartu mengikuti
     * filter kategori/periode; filter status di sini menyaring SANTRI-nya, bukan baris tagihan.
     * @return array{cards:array,filters:array,total:int,capped:bool}
     */
    public static function kartuAll(array $query): array
    {
        $d = self::santri($query);
        $f = $d['filters'];
        $rows = $d['rows'];
        $capped = count($rows) > self::KARTU_MAX;
        $rows = array_slice($rows, 0, self::KARTU_MAX);
        $ids = array_column($rows, 'id');

        $fInv = $f;
        $fInv['status'] = '';
        $inv  = Recap::invoicesForStudents($ids, $fInv);
        $fees = \App\Models\StudentFee::forStudents($ids);

        $cards = [];
        foreach ($rows as $r) {
            $list = $inv[$r['id']] ?? [];
            $cards[] = [
                'id' => $r['id'], 'name' => $r['name'], 'nis' => $r['nis'], 'code' => $r['code'], 'jenjang' => $r['jenjang'], 'kelas' => $r['kelas'],
                'student_status' => $r['student_status'], 'fees' => $fees[$r['id']] ?? [], 'invoices' => $list, 'sum' => self::sumInvoices($list),
            ];
        }
        return ['cards' => $cards, 'filters' => $f, 'total' => count($d['rows']), 'capped' => $capped];
    }

    public static function santriTable(array $query, string $by): array
    {
        $d = self::santri($query);
        $rows = [];
        foreach ($d['rows'] as $i => $r) {
            $rows[] = ['no' => $i + 1, 'name' => $r['name'], 'nis' => $r['nis'] ?: $r['code'], 'kelas' => trim($r['jenjang'] . ' ' . $r['kelas']),
                       'n' => $r['n'], 'due' => $r['due'], 'paid' => $r['paid'], 'sisa' => $r['sisa'], 'status' => self::SANTRI_STATUSES[$r['status']] ?? $r['status']];
        }
        $meta = [
            'Filter: ' . self::filterLabel($d['filters'], true),
            'Diekspor: ' . tanggal_id(date('Y-m-d')) . ' ' . date('H:i') . ' oleh ' . $by,
        ];
        return [
            'rows' => count($rows),
            'table' => new TableExport(
                'Rekap Tagihan Santri', $meta,
                [
                    ['key' => 'no', 'label' => 'No', 'type' => 'int', 'width' => 6],
                    ['key' => 'name', 'label' => 'Nama Santri', 'type' => 'text', 'width' => 30],
                    ['key' => 'nis', 'label' => 'NIS', 'type' => 'text', 'width' => 14],
                    ['key' => 'kelas', 'label' => 'Kelas', 'type' => 'text', 'width' => 12],
                    ['key' => 'n', 'label' => 'Jumlah Tagihan', 'type' => 'int', 'width' => 12],
                    ['key' => 'due', 'label' => 'Total Tagihan (Rp)', 'type' => 'money', 'width' => 18],
                    ['key' => 'paid', 'label' => 'Total Dibayar (Rp)', 'type' => 'money', 'width' => 18],
                    ['key' => 'sisa', 'label' => 'Sisa (Rp)', 'type' => 'money', 'width' => 16],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'text', 'width' => 14],
                ],
                $rows,
                ['name' => 'TOTAL', 'n' => $d['totals']['n'], 'due' => $d['totals']['due'], 'paid' => $d['totals']['paid'], 'sisa' => $d['totals']['sisa']],
                'Rekap Tagihan Santri'
            ),
        ];
    }

    /** Badge status HTML (server-side), selaras dengan App.Pay.statusBadge. */
    public static function statusBadge(string $status): string
    {
        $map = [
            'lunas'         => ['Lunas', 'badge-success'],
            'belum_lunas'   => ['Belum Lunas', 'badge-gold'],
            'belum_bayar'   => ['Belum Dibayar', 'badge-keluar'],
            'tanpa_tagihan' => ['Tanpa Tagihan', 'badge-muted'],
        ];
        [$label, $cls] = $map[$status] ?? [$status, 'badge-muted'];
        $ic = ['lunas' => 'circle-check', 'belum_lunas' => 'triangle-alert', 'belum_bayar' => 'circle-x', 'tanpa_tagihan' => 'info'][$status] ?? 'info';
        return '<span class="badge ' . $cls . '">' . icon($ic) . e($label) . '</span>';
    }
}
