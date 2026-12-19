<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Agregat baca-saja untuk Rekap Tarif Transaksi dan Rekap Tagihan Santri.
 * Semua angka dihitung dari database (payment_items, payments, payment_installments, student_fees, payment_presets);
 * tidak ada tabel baru dan tidak ada data contoh. Terbayar per tagihan = SUM(detail pembayaran aktif) dan dibatasi
 * sebesar nominal tagihan (LEAST), sama seperti dashboard & daftar Tagihan.
 *
 * Nominal tagihan (payment_items.amount_due) disimpan per tagihan: mengubah tarif di Master Data tidak mengubah tagihan lama.
 */
final class Recap
{
    /** Total detail pembayaran aktif per tagihan (pembayaran yang dibatalkan/dihapus tidak ikut). */
    private const PAID = '(SELECT item_id, SUM(amount) AS paid FROM payment_installments WHERE deleted_at IS NULL GROUP BY item_id)';

    private const STATUS_SQL = [
        'belum_bayar' => 'COALESCE(pd.paid, 0) = 0',
        'lunas'       => 'COALESCE(pd.paid, 0) >= i.amount_due',
        'belum_lunas' => 'COALESCE(pd.paid, 0) > 0 AND COALESCE(pd.paid, 0) < i.amount_due',
    ];

    /**
     * Syarat tagihan (alias i = payment_items, p = payments, pd = total terbayar).
     * @param bool $withStatus sertakan filter status tagihan (Rekap Tagihan Santri memakainya di tingkat santri, bukan di sini)
     * @return array{0:string,1:array}
     */
    public static function invoiceCond(array $f, bool $withStatus): array
    {
        $sql = ['i.deleted_at IS NULL'];
        $p   = [];
        if (!empty($f['category'])) {
            $sql[] = 'i.category = ?';
            $p[]   = $f['category'];
        }
        if (isset($f['jenis']) && $f['jenis'] !== '') {
            $sql[] = "COALESCE(i.description, '') = ?";
            $p[]   = $f['jenis'];
        }
        if (!empty($f['from'])) {
            $sql[] = 'p.payment_date >= ?';
            $p[]   = $f['from'];
        }
        if (!empty($f['to'])) {
            $sql[] = 'p.payment_date <= ?';
            $p[]   = $f['to'];
        }
        if (!empty($f['month'])) {
            $sql[] = 'i.period_month = ?';
            $p[]   = (int) $f['month'];
        }
        if (!empty($f['year'])) {
            $sql[] = 'i.period_year = ?';
            $p[]   = (int) $f['year'];
        }
        if ($withStatus && !empty($f['status']) && isset(self::STATUS_SQL[$f['status']])) {
            $sql[] = self::STATUS_SQL[$f['status']];
        }
        return [implode(' AND ', $sql), $p];
    }

    /** Apakah ada filter yang membatasi tagihan (selain nama/NIS santri)? */
    public static function hasInvoiceFilter(array $f, bool $withStatus): bool
    {
        foreach (['category', 'jenis', 'from', 'to', 'month', 'year'] as $k) {
            if (!empty($f[$k])) {
                return true;
            }
        }
        return $withStatus && !empty($f['status']);
    }

    /* ======================= Rekap Tarif Transaksi ======================= */

    /**
     * Tagihan dikelompokkan per tarif (kategori + jenis/nama + nominal tagihan).
     * @return array<int,array{category:string,jenis:string,tarif:int,n:int,santri:int,due:int,paid:int}>
     */
    public static function billedByTariff(array $f): array
    {
        [$cond, $prm] = self::invoiceCond($f, true);
        $rows = Database::fetchAll(
            "SELECT i.category, COALESCE(i.description, '') AS jenis, i.amount_due AS tarif, COUNT(*) AS n, COUNT(DISTINCT p.student_id) AS santri,
                    COALESCE(SUM(i.amount_due), 0) AS due, COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS paid
               FROM payment_items i
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id
              WHERE {$cond}
              GROUP BY i.category, jenis, i.amount_due",
            $prm
        );
        return array_map(static fn (array $r): array => [
            'category' => (string) $r['category'], 'jenis' => (string) $r['jenis'], 'tarif' => (int) $r['tarif'],
            'n' => (int) $r['n'], 'santri' => (int) $r['santri'], 'due' => (int) $r['due'], 'paid' => (int) $r['paid'],
        ], $rows);
    }

    /**
     * Tarif di Master Data yang melekat pada santri aktif (Data Santri > Tarif Tagihan, termasuk hasil Tarif Massal).
     * @return array<int,array{category:string,jenis:string,tarif:int,santri:int}>
     */
    public static function studentTariffs(array $f): array
    {
        $sql = ["s.deleted_at IS NULL", "s.status = 'aktif'"];
        $p   = [];
        if (!empty($f['category'])) {
            $sql[] = 'sf.category_code = ?';
            $p[]   = $f['category'];
        }
        if (isset($f['jenis']) && $f['jenis'] !== '') {
            $sql[] = "COALESCE(sf.description, '') = ?";
            $p[]   = $f['jenis'];
        }
        $rows = Database::fetchAll(
            "SELECT sf.category_code AS category, COALESCE(sf.description, '') AS jenis, sf.amount AS tarif, COUNT(*) AS santri
               FROM student_fees sf JOIN students s ON s.id = sf.student_id
              WHERE " . implode(' AND ', $sql) . '
              GROUP BY sf.category_code, jenis, sf.amount',
            $p
        );
        return array_map(static fn (array $r): array => ['category' => (string) $r['category'], 'jenis' => (string) $r['jenis'], 'tarif' => (int) $r['tarif'], 'santri' => (int) $r['santri']], $rows);
    }

    /**
     * Tarif baku di Master Data (jenis/nama item dengan nominal + nominal baku kategori), walau belum dipakai santri.
     * @return array<int,array{category:string,jenis:string,tarif:int}>
     */
    public static function referenceTariffs(array $f): array
    {
        $out = [];
        $presets = Database::fetchAll('SELECT category_code AS category, name AS jenis, amount AS tarif FROM payment_presets WHERE is_active = 1 AND amount IS NOT NULL AND amount > 0');
        foreach ($presets as $r) {
            $out[] = ['category' => (string) $r['category'], 'jenis' => (string) $r['jenis'], 'tarif' => (int) $r['tarif']];
        }
        $cats = Database::fetchAll('SELECT code AS category, default_amount AS tarif FROM payment_categories WHERE is_active = 1 AND default_amount IS NOT NULL AND default_amount > 0');
        foreach ($cats as $r) {
            $out[] = ['category' => (string) $r['category'], 'jenis' => '', 'tarif' => (int) $r['tarif']];
        }
        return array_values(array_filter($out, static function (array $r) use ($f): bool {
            return (empty($f['category']) || $r['category'] === $f['category'])
                && (!isset($f['jenis']) || $f['jenis'] === '' || mb_strtolower($r['jenis']) === mb_strtolower((string) $f['jenis']));
        }));
    }

    /**
     * Ringkasan per kategori: santri ditagih (unik), jumlah tagihan, total tagihan, terbayar.
     * @return array<string,array{n:int,santri:int,due:int,paid:int}> kunci = kode kategori
     */
    public static function billedByCategory(array $f): array
    {
        [$cond, $prm] = self::invoiceCond($f, true);
        $rows = Database::fetchAll(
            "SELECT i.category, COUNT(*) AS n, COUNT(DISTINCT p.student_id) AS santri, COALESCE(SUM(i.amount_due), 0) AS due,
                    COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS paid
               FROM payment_items i
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id
              WHERE {$cond} GROUP BY i.category",
            $prm
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['category']] = ['n' => (int) $r['n'], 'santri' => (int) $r['santri'], 'due' => (int) $r['due'], 'paid' => (int) $r['paid']];
        }
        return $out;
    }

    /** Santri unik yang ditagih pada filter ini. */
    public static function billedStudentCount(array $f): int
    {
        [$cond, $prm] = self::invoiceCond($f, true);
        return (int) Database::fetchValue(
            "SELECT COUNT(DISTINCT p.student_id) FROM payment_items i
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id WHERE {$cond}",
            $prm
        );
    }

    /**
     * Daftar jenis/nama tarif untuk pilihan filter (dari tagihan, tarif santri, dan jenis baku Master Data).
     * @return string[]
     */
    public static function jenisOptions(string $category): array
    {
        $cat = $category !== '' ? ' AND category = ?' : '';
        $prm = $category !== '' ? [$category] : [];
        $names = [];
        $queries = [
            "SELECT DISTINCT description AS n FROM payment_items WHERE deleted_at IS NULL AND description IS NOT NULL AND description <> ''" . $cat,
            "SELECT DISTINCT description AS n FROM student_fees WHERE description IS NOT NULL AND description <> ''" . ($category !== '' ? ' AND category_code = ?' : ''),
            "SELECT DISTINCT name AS n FROM payment_presets WHERE is_active = 1" . ($category !== '' ? ' AND category_code = ?' : ''),
        ];
        foreach ($queries as $q) {
            foreach (Database::fetchAll($q, $prm) as $r) {
                $n = (string) $r['n'];
                $names[mb_strtolower($n)] ??= $n;
            }
        }
        $out = array_values($names);
        sort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /* ======================= Rekap Tagihan Santri ======================= */

    /**
     * Satu baris per santri: jumlah tagihan, total tagihan, terbayar, sisa, dan hitungan tagihan per status.
     * Filter tagihan (kategori, tanggal, bulan, tahun) membatasi tagihan yang dihitung; nama/NIS membatasi santri.
     * Santri aktif tanpa tagihan tetap tampil (nol) selama tidak ada filter tagihan; santri nonaktif/alumni hanya bila punya tagihan.
     * @return array<int,array<string,mixed>>
     */
    public static function students(array $f): array
    {
        [$cond, $prm] = self::invoiceCond($f, false);
        $where  = ['s.deleted_at IS NULL'];
        $params = $prm;
        foreach (array_slice(preg_split('/\s+/u', trim((string) ($f['q'] ?? ''))) ?: [], 0, 5) as $tok) {
            if ($tok === '') {
                continue;
            }
            $where[] = 's.name LIKE ?';
            $params[] = '%' . Student::like($tok) . '%';
        }
        if (($f['nis'] ?? '') !== '') {
            $where[] = '(s.nis LIKE ? OR s.student_code LIKE ?)';
            $l = Student::like((string) $f['nis']);
            array_push($params, "%{$l}%", "%{$l}%");
        }
        if (!empty($f['student_id'])) {
            $where[] = 's.id = ?';
            $params[] = (int) $f['student_id'];
        }

        // Alias agregat sengaja unik (sum_*): di HAVING, nama kolom tabel (mis. pd.paid) lebih dulu dicari daripada alias SELECT.
        $having = [self::hasInvoiceFilter($f, false) ? 'sum_n > 0' : "(s.status = 'aktif' OR sum_n > 0)"];
        switch ($f['status'] ?? '') {
            case 'lunas':         $having[] = 'sum_n > 0 AND sum_due - sum_paid = 0'; break;
            case 'belum_bayar':   $having[] = 'sum_n > 0 AND sum_paid = 0'; break;
            case 'belum_lunas':   $having[] = 'sum_n > 0 AND sum_paid > 0 AND sum_due - sum_paid > 0'; break;
            case 'tanpa_tagihan': $having[] = 'sum_n = 0'; break;
        }

        $rows = Database::fetchAll(
            "SELECT s.id, s.name, s.nis, s.student_code, s.jenjang, s.kelas, s.status AS s_status,
                    COUNT(i.id) AS sum_n, COALESCE(SUM(i.amount_due), 0) AS sum_due,
                    COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS sum_paid,
                    COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND COALESCE(pd.paid, 0) >= i.amount_due THEN 1 ELSE 0 END), 0) AS n_lunas,
                    COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND COALESCE(pd.paid, 0) = 0 THEN 1 ELSE 0 END), 0) AS n_belum,
                    COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND COALESCE(pd.paid, 0) > 0 AND COALESCE(pd.paid, 0) < i.amount_due THEN 1 ELSE 0 END), 0) AS n_sebagian
               FROM students s
               LEFT JOIN (payment_items i JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL AND {$cond}) ON p.student_id = s.id
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id
              WHERE " . implode(' AND ', $where) . '
              GROUP BY s.id, s.name, s.nis, s.student_code, s.jenjang, s.kelas, s.status
             HAVING ' . implode(' AND ', $having) . '
              ORDER BY s.name, s.id',
            $params
        );

        return array_map(static function (array $r): array {
            $n = (int) $r['sum_n']; $due = (int) $r['sum_due']; $paid = (int) $r['sum_paid'];
            $status = $n === 0 ? 'tanpa_tagihan' : ($due - $paid <= 0 ? 'lunas' : ($paid === 0 ? 'belum_bayar' : 'belum_lunas'));
            return [
                'id' => (int) $r['id'], 'name' => (string) $r['name'], 'nis' => $r['nis'], 'code' => (string) $r['student_code'],
                'jenjang' => (string) $r['jenjang'], 'kelas' => (string) $r['kelas'], 'student_status' => (string) $r['s_status'],
                'n' => $n, 'due' => $due, 'paid' => $paid, 'sisa' => max(0, $due - $paid),
                'n_lunas' => (int) $r['n_lunas'], 'n_belum' => (int) $r['n_belum'], 'n_sebagian' => (int) $r['n_sebagian'],
                'status' => $status,
            ];
        }, $rows);
    }

    /**
     * Seluruh tagihan satu santri (sesuai filter), dengan terbayar & sisa.
     * @return array<int,array<string,mixed>>
     */
    public static function studentInvoices(int $studentId, array $f): array
    {
        [$cond, $prm] = self::invoiceCond($f, true);
        $rows = Database::fetchAll(
            "SELECT i.id, i.category, i.period_month, i.period_year, i.description, i.amount_due, i.due_date,
                    p.payment_code, p.payment_date, COALESCE(pd.paid, 0) AS paid
               FROM payment_items i
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id
              WHERE p.student_id = ? AND {$cond}
              ORDER BY p.payment_date, i.id",
            array_merge([$studentId], $prm)
        );
        return array_map([self::class, 'invoiceRow'], $rows);
    }

    /**
     * Tagihan banyak santri sekaligus (satu query) — dipakai cetak kartu massal.
     * @param int[] $studentIds
     * @return array<int,array<int,array<string,mixed>>> santri => daftar tagihan
     */
    public static function invoicesForStudents(array $studentIds, array $f): array
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        if ($studentIds === []) {
            return [];
        }
        [$cond, $prm] = self::invoiceCond($f, true);
        $in = implode(',', array_fill(0, count($studentIds), '?'));
        $rows = Database::fetchAll(
            "SELECT p.student_id, i.id, i.category, i.period_month, i.period_year, i.description, i.amount_due, i.due_date,
                    p.payment_code, p.payment_date, COALESCE(pd.paid, 0) AS paid
               FROM payment_items i
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN " . self::PAID . " pd ON pd.item_id = i.id
              WHERE p.student_id IN ({$in}) AND {$cond}
              ORDER BY p.student_id, p.payment_date, i.id",
            array_merge($studentIds, $prm)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['student_id']][] = self::invoiceRow($r);
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private static function invoiceRow(array $r): array
    {
        $m = $r['period_month'] === null ? null : (int) $r['period_month'];
        $y = $r['period_year'] === null ? null : (int) $r['period_year'];
        $due = (int) $r['amount_due'];
        $paid = min((int) $r['paid'], $due);
        return [
            'id' => (int) $r['id'], 'code' => (string) $r['payment_code'], 'date' => (string) $r['payment_date'], 'due_date' => $r['due_date'],
            'category' => (string) $r['category'], 'category_label' => PaymentCategory::name((string) $r['category']),
            'detail' => Invoice::detailLabel((string) $r['category'], $m, $y, $r['description']),
            'due' => $due, 'paid' => $paid, 'sisa' => $due - $paid, 'status' => Invoice::status($due, (int) $r['paid']),
        ];
    }
}
