<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Pembayaran santri: payments (transaksi) > payment_items (komponen tagihan) > payment_installments (riwayat bayar/cicilan).
 * Nominal dibayar TIDAK disimpan sebagai kolom: selalu SUM(payment_installments) yang belum dihapus, jadi tidak pernah
 * bisa selisih dengan riwayatnya. SEMUA query wajib memfilter deleted_at IS NULL (transaksi, komponen, cicilan).
 */
final class Payment
{
    public const STATUSES   = ['belum_bayar' => 'Belum Bayar', 'belum_lunas' => 'Belum Lunas', 'lunas' => 'Lunas'];

    /** Total cicilan aktif per komponen. */
    private const PAID = '(SELECT item_id, SUM(amount) AS paid FROM payment_installments WHERE deleted_at IS NULL GROUP BY item_id)';

    /** Agregat per transaksi: jumlah komponen, total tagihan, total dibayar, kategori yang dimuat. */
    private const AGG = "(SELECT i.payment_id, COUNT(*) AS item_count, SUM(i.amount_due) AS total_due, COALESCE(SUM(pd.paid), 0) AS total_paid,
            GROUP_CONCAT(DISTINCT i.category ORDER BY i.category SEPARATOR ',') AS cats
          FROM payment_items i LEFT JOIN (SELECT item_id, SUM(amount) AS paid FROM payment_installments WHERE deleted_at IS NULL GROUP BY item_id) pd ON pd.item_id = i.id
         WHERE i.deleted_at IS NULL GROUP BY i.payment_id)";

    private const SORTS = [
        'date'  => 'p.payment_date {dir}, p.id {dir}',
        'code'  => 'p.payment_code {dir}',
        'name'  => 's.name {dir}',
        'due'   => 'agg.total_due {dir}',
        'paid'  => 'agg.total_paid {dir}',
        'sisa'  => '(agg.total_due - agg.total_paid) {dir}',
    ];

    /* ---------- Penomoran ---------- */

    /** PAY-YYYYMMDD-NNNN; penghitung atomik per tanggal (aman dari duplikat). Panggil di dalam transaksi DB. */
    public static function nextCode(string $date): string
    {
        Database::execute(
            'INSERT INTO payment_sequences (seq_date, last_no) VALUES (?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
            [$date]
        );
        return 'PAY-' . str_replace('-', '', $date) . '-' . str_pad((string) Database::lastInsertId(), 4, '0', STR_PAD_LEFT);
    }

    /* ---------- Status & label ---------- */

    public static function status(int $due, int $paid): string
    {
        if ($paid <= 0) {
            return 'belum_bayar';
        }
        return $paid >= $due ? 'lunas' : 'belum_lunas';
    }

    /**
     * Keterangan komponen menurut bentuk isian kategorinya: tipe spp "Desember 2026"; tipe antar jemput
     * "Antar-Jemput — Desember 2026"; tipe lain-lain "Biaya Kegiatan".
     */
    public static function detailLabel(string $category, ?int $month, ?int $year, ?string $description): string
    {
        $period = ($month && $year) ? bulan_nama($month) . ' ' . $year : '';
        return match (PaymentCategory::type($category)) {
            'spp'          => $period,
            'antar_jemput' => trim(($description ?? '') . ($period !== '' ? ' — ' . $period : ''), ' —'),
            default        => (string) $description,
        };
    }

    /**
     * Kunci anti-duplikasi tagihan: satu tagihan per santri per periode (tipe spp), atau per periode per jenis (tipe antar jemput).
     * Format kategori bawaan dipertahankan ("spp:", "aj:") agar kunci data lama tetap berlaku; kategori buatan memakai "c:{kode}:".
     */
    public static function dupKey(string $category, int $studentId, ?int $month, ?int $year, ?string $description): ?string
    {
        $period = sprintf('%04d-%02d', (int) $year, (int) $month);
        $desc   = md5(mb_strtolower(trim((string) $description)));
        return match (PaymentCategory::type($category)) {
            'spp'          => $category === 'spp' ? sprintf('spp:%d:%s', $studentId, $period) : sprintf('c:%s:%d:%s', $category, $studentId, $period),
            'antar_jemput' => $category === 'antar_jemput' ? sprintf('aj:%d:%s:%s', $studentId, $period, $desc) : sprintf('c:%s:%d:%s:%s', $category, $studentId, $period, $desc),
            default        => null,
        };
    }

    /* ---------- Tulis ---------- */

    /** Kunci baris santri (serialisasi transaksi bersamaan untuk santri yang sama). Panggil di dalam transaksi DB. */
    public static function lockStudent(int $studentId): ?array
    {
        return Database::fetchOne('SELECT id, name, jenjang, kelas, status FROM students WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$studentId]);
    }

    /** Kunci baris transaksi (serialisasi cicilan/ubah/hapus pada transaksi yang sama). Panggil di dalam transaksi DB. */
    public static function lockPayment(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM payments WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
    }

    public static function insertPayment(array $d): int
    {
        Database::execute(
            'INSERT INTO payments (payment_code, student_id, payment_date, jenjang, kelas, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$d['code'], $d['student_id'], $d['date'], $d['jenjang'], $d['kelas'], $d['notes'], $d['created_by']]
        );
        return Database::lastInsertId();
    }

    public static function updatePayment(int $id, string $date, ?string $notes, int $userId): void
    {
        Database::execute('UPDATE payments SET payment_date = ?, notes = ?, updated_by = ? WHERE id = ? AND deleted_at IS NULL', [$date, $notes, $userId, $id]);
    }

    /** Soft delete transaksi + komponennya (kunci anti-duplikasi dilepas agar periode itu bisa ditagih ulang). */
    public static function softDeletePayment(int $id, int $userId): void
    {
        Database::execute('UPDATE payment_items SET deleted_at = NOW(), dup_key = NULL WHERE payment_id = ? AND deleted_at IS NULL', [$id]);
        Database::execute('UPDATE payments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL', [$userId, $id]);
    }

    public static function insertItem(int $paymentId, array $i, ?string $dupKey): int
    {
        Database::execute(
            'INSERT INTO payment_items (payment_id, category, period_month, period_year, description, notes, amount_due, dup_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$paymentId, $i['category'], $i['period_month'], $i['period_year'], $i['description'], $i['notes'], $i['amount_due'], $dupKey]
        );
        return Database::lastInsertId();
    }

    public static function updateItem(int $id, array $i, ?string $dupKey): void
    {
        Database::execute(
            'UPDATE payment_items SET period_month = ?, period_year = ?, description = ?, notes = ?, amount_due = ?, dup_key = ? WHERE id = ? AND deleted_at IS NULL',
            [$i['period_month'], $i['period_year'], $i['description'], $i['notes'], $i['amount_due'], $dupKey, $id]
        );
    }

    public static function softDeleteItem(int $id): void
    {
        Database::execute('UPDATE payment_items SET deleted_at = NOW(), dup_key = NULL WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function insertInstallment(int $itemId, string $date, int $amount, ?string $note, int $userId): int
    {
        Database::execute(
            'INSERT INTO payment_installments (item_id, paid_at, amount, note, created_by) VALUES (?, ?, ?, ?, ?)',
            [$itemId, $date, $amount, $note, $userId]
        );
        return Database::lastInsertId();
    }

    public static function softDeleteInstallment(int $id, int $userId): void
    {
        Database::execute('UPDATE payment_installments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL', [$userId, $id]);
    }

    /* ---------- Baca ---------- */

    /** Komponen aktif sebuah transaksi + total yang sudah dibayar (mentah). */
    public static function itemsRaw(int $paymentId): array
    {
        return Database::fetchAll(
            'SELECT i.*, COALESCE(pd.paid, 0) AS paid FROM payment_items i LEFT JOIN ' . self::PAID . ' pd ON pd.item_id = i.id
              WHERE i.payment_id = ? AND i.deleted_at IS NULL ORDER BY i.id',
            [$paymentId]
        );
    }

    /** Komponen aktif milik transaksi aktif (mentah), untuk mencatat/menghapus cicilan. null bila tidak ada. */
    public static function itemRaw(int $itemId): ?array
    {
        return Database::fetchOne(
            'SELECT i.*, p.student_id, p.payment_code, p.payment_date, COALESCE(pd.paid, 0) AS paid
               FROM payment_items i JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN ' . self::PAID . ' pd ON pd.item_id = i.id
              WHERE i.id = ? AND i.deleted_at IS NULL',
            [$itemId]
        );
    }

    /** Cicilan aktif milik komponen & transaksi aktif (mentah). */
    public static function installmentRaw(int $id): ?array
    {
        return Database::fetchOne(
            'SELECT n.*, i.payment_id, i.category, i.period_month, i.period_year, i.description, i.amount_due, p.payment_code, p.student_id
               FROM payment_installments n
               JOIN payment_items i ON i.id = n.item_id AND i.deleted_at IS NULL
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
              WHERE n.id = ? AND n.deleted_at IS NULL',
            [$id]
        );
    }

    /** Komponen lain (selain $exceptItemId) yang memakai kunci anti-duplikasi yang sama. */
    public static function findDuplicate(string $dupKey, int $exceptItemId = 0): ?array
    {
        return Database::fetchOne(
            'SELECT i.id, p.payment_code FROM payment_items i JOIN payments p ON p.id = i.payment_id
              WHERE i.dup_key = ? AND i.id <> ? AND i.deleted_at IS NULL AND p.deleted_at IS NULL LIMIT 1',
            [$dupKey, $exceptItemId]
        );
    }

    /** Transaksi lengkap (header, komponen, riwayat cicilan, total) untuk detail/ubah/cetak. null bila tidak ada. */
    public static function find(int $id): ?array
    {
        $p = Database::fetchOne(
            'SELECT p.*, s.name AS student_name, s.nis, s.student_code, s.status AS student_status, u.name AS created_by_name, ub.name AS updated_by_name
               FROM payments p JOIN students s ON s.id = p.student_id
               LEFT JOIN users u ON u.id = p.created_by LEFT JOIN users ub ON ub.id = p.updated_by
              WHERE p.id = ? AND p.deleted_at IS NULL',
            [$id]
        );
        if ($p === null) {
            return null;
        }

        $items = [];
        $byItem = [];
        foreach (self::itemsRaw($id) as $r) {
            $it = self::presentItem($r);
            $it['installments'] = [];
            $items[] = $it;
        }
        foreach ($items as $k => $it) {
            $byItem[$it['id']] = $k;
        }

        $installments = [];
        if ($items) {
            $in = implode(',', array_fill(0, count($items), '?'));
            $rows = Database::fetchAll(
                "SELECT n.id, n.item_id, n.paid_at, n.amount, n.note, n.created_at, u.name AS created_by_name
                   FROM payment_installments n LEFT JOIN users u ON u.id = n.created_by
                  WHERE n.item_id IN ({$in}) AND n.deleted_at IS NULL ORDER BY n.paid_at, n.id",
                array_column($items, 'id')
            );
            foreach ($rows as $r) {
                $row = [
                    'id'         => (int) $r['id'],
                    'item_id'    => (int) $r['item_id'],
                    'item_label' => $items[$byItem[(int) $r['item_id']]]['label'],
                    'paid_at'    => $r['paid_at'],
                    'amount'     => (int) $r['amount'],
                    'note'       => $r['note'],
                    'created_by' => $r['created_by_name'],
                    'created_at' => $r['created_at'],
                ];
                $installments[] = $row;
                $items[$byItem[(int) $r['item_id']]]['installments'][] = $row;
            }
        }

        $due  = array_sum(array_column($items, 'due'));
        $paid = array_sum(array_column($items, 'paid'));
        return [
            'id'          => (int) $p['id'],
            'code'        => $p['payment_code'],
            'date'        => $p['payment_date'],
            'notes'       => $p['notes'],
            'jenjang'     => $p['jenjang'],
            'kelas'       => $p['kelas'],
            'student'     => [
                'id' => (int) $p['student_id'], 'name' => $p['student_name'], 'nis' => $p['nis'], 'code' => $p['student_code'],
                'status' => $p['student_status'],
            ],
            'created_by'  => $p['created_by_name'],
            'created_at'  => $p['created_at'],
            'updated_by'  => $p['updated_by_name'],
            'updated_at'  => $p['updated_at'],
            'items'       => $items,
            'installments' => $installments,
            'totals'      => ['due' => $due, 'paid' => $paid, 'sisa' => $due - $paid, 'status' => self::status($due, $paid)],
        ];
    }

    /** Semua komponen aktif satu santri (untuk cek duplikat & daftar tunggakan di form). */
    public static function studentItems(int $studentId): array
    {
        $rows = Database::fetchAll(
            'SELECT i.*, p.payment_code, COALESCE(pd.paid, 0) AS paid
               FROM payment_items i JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN ' . self::PAID . ' pd ON pd.item_id = i.id
              WHERE p.student_id = ? AND i.deleted_at IS NULL ORDER BY p.payment_date DESC, i.id DESC',
            [$studentId]
        );
        return array_map(static function (array $r): array {
            $it = self::presentItem($r);
            $it['payment_id']   = (int) $r['payment_id'];
            $it['payment_code'] = $r['payment_code'];
            return $it;
        }, $rows);
    }

    private static function presentItem(array $r): array
    {
        $due  = (int) $r['amount_due'];
        $paid = (int) $r['paid'];
        $m    = $r['period_month'] === null ? null : (int) $r['period_month'];
        $y    = $r['period_year'] === null ? null : (int) $r['period_year'];
        $detail = self::detailLabel($r['category'], $m, $y, $r['description']);
        return [
            'id'             => (int) $r['id'],
            'category'       => $r['category'],
            'category_label' => PaymentCategory::name($r['category']),
            'period_month'   => $m,
            'period_year'    => $y,
            'description'    => $r['description'],
            'notes'          => $r['notes'],
            'detail'         => $detail,
            'label'          => PaymentCategory::name($r['category']) . ($detail !== '' ? ' — ' . $detail : ''),
            'due'            => $due,
            'paid'           => $paid,
            'sisa'           => $due - $paid,
            'status'         => self::status($due, $paid),
        ];
    }

    /* ---------- Daftar ---------- */

    /** @return array{0:string,1:array} [WHERE ..., params]; alias: p = payments, s = students, agg = AGG */
    private static function where(array $f): array
    {
        $sql = ['p.deleted_at IS NULL'];
        $p   = [];

        foreach (array_slice(preg_split('/\s+/u', trim((string) ($f['q'] ?? ''))) ?: [], 0, 5) as $tok) {
            if ($tok === '') {
                continue;
            }
            $l = Student::like($tok);
            $sql[] = '(s.name LIKE ? OR s.student_code LIKE ? OR s.nis LIKE ? OR p.payment_code LIKE ?)';
            array_push($p, "%{$l}%", "{$l}%", "{$l}%", "%{$l}%");
        }
        if (!empty($f['student_id'])) {
            $sql[] = 'p.student_id = ?';
            $p[]   = (int) $f['student_id'];
        }
        if (!empty($f['category']) && PaymentCategory::exists((string) $f['category'])) {
            $sql[] = 'EXISTS (SELECT 1 FROM payment_items x WHERE x.payment_id = p.id AND x.deleted_at IS NULL AND x.category = ?)';
            $p[]   = $f['category'];
        }
        if (!empty($f['status']) && isset(self::STATUSES[$f['status']])) {
            $sql[] = match ($f['status']) {
                'belum_bayar' => 'agg.total_paid = 0',
                'lunas'       => 'agg.total_paid >= agg.total_due',
                default       => 'agg.total_paid > 0 AND agg.total_paid < agg.total_due',
            };
        }
        if (!empty($f['from'])) {
            $sql[] = 'p.payment_date >= ?';
            $p[]   = $f['from'];
        }
        if (!empty($f['to'])) {
            $sql[] = 'p.payment_date <= ?';
            $p[]   = $f['to'];
        }
        if (!empty($f['month']) || !empty($f['year'])) {
            $c = 'x.payment_id = p.id AND x.deleted_at IS NULL';
            if (!empty($f['month'])) {
                $c .= ' AND x.period_month = ?';
                $p[] = (int) $f['month'];
            }
            if (!empty($f['year'])) {
                $c .= ' AND x.period_year = ?';
                $p[] = (int) $f['year'];
            }
            $sql[] = "EXISTS (SELECT 1 FROM payment_items x WHERE {$c})";
        }
        return ['WHERE ' . implode(' AND ', $sql), $p];
    }

    /** @return array{items:array,total:int,summary:array{count:int,due:int,paid:int,sisa:int}} */
    public static function paginate(array $f, string $sort, string $dir, int $page, int $perPage): array
    {
        [$where, $params] = self::where($f);
        $dir   = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $order = str_replace('{dir}', $dir, self::SORTS[$sort] ?? self::SORTS['date']);
        $from  = 'FROM payments p JOIN students s ON s.id = p.student_id JOIN ' . self::AGG . ' agg ON agg.payment_id = p.id';

        $agg = Database::fetchOne(
            "SELECT COUNT(*) AS n, COALESCE(SUM(agg.total_due), 0) AS due, COALESCE(SUM(agg.total_paid), 0) AS paid {$from} {$where}",
            $params
        ) ?? ['n' => 0, 'due' => 0, 'paid' => 0];

        $rows = Database::fetchAll(
            "SELECT p.id, p.payment_code, p.payment_date, p.student_id, p.jenjang, p.kelas, p.notes,
                    s.name AS student_name, s.nis, s.student_code,
                    agg.item_count, agg.total_due, agg.total_paid, agg.cats
               {$from} {$where}
              ORDER BY {$order}, p.id DESC
              LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, max(0, ($page - 1) * $perPage)])
        );

        $items = array_map(static function (array $r): array {
            $due  = (int) $r['total_due'];
            $paid = (int) $r['total_paid'];
            return [
                'id'         => (int) $r['id'],
                'code'       => $r['payment_code'],
                'date'       => $r['payment_date'],
                'student_id' => (int) $r['student_id'],
                'student'    => $r['student_name'],
                'nis'        => $r['nis'],
                'student_code' => $r['student_code'],
                'jenjang'    => $r['jenjang'],
                'kelas'      => $r['kelas'],
                'categories' => array_values(array_filter(explode(',', (string) $r['cats']))),
                'item_count' => (int) $r['item_count'],
                'due'        => $due,
                'paid'       => $paid,
                'sisa'       => $due - $paid,
                'status'     => self::status($due, $paid),
            ];
        }, $rows);

        $due  = (int) $agg['due'];
        $paid = (int) $agg['paid'];
        return [
            'items'   => $items,
            'total'   => (int) $agg['n'],
            'summary' => ['count' => (int) $agg['n'], 'due' => $due, 'paid' => $paid, 'sisa' => $due - $paid],
        ];
    }

    /** Tahun periode yang pernah ditagihkan, untuk pilihan filter. @return int[] */
    public static function periodYears(): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT i.period_year AS y FROM payment_items i JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
              WHERE i.deleted_at IS NULL AND i.period_year IS NOT NULL ORDER BY y DESC'
        );
        return array_map(static fn (array $r): int => (int) $r['y'], $rows);
    }
}
