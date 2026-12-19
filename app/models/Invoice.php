<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tagihan santri. Satu tagihan = satu baris payment_items (kategori, periode, nominal, jatuh tempo) di bawah kepala
 * payments (santri, tanggal tagihan, nomor). Tagihan baru selalu satu baris per kepala; kepala lama bisa memuat beberapa baris.
 * Nominal terbayar TIDAK disimpan sebagai kolom: selalu SUM(payment_installments) yang belum dibatalkan (detail pembayaran),
 * jadi tidak mungkin selisih dengan riwayatnya. SEMUA query wajib memfilter deleted_at IS NULL (tagihan, kepala, detail).
 */
final class Invoice
{
    public const STATUSES = ['belum_bayar' => 'Belum Dibayar', 'belum_lunas' => 'Belum Lunas', 'lunas' => 'Lunas'];

    /** Total detail pembayaran aktif per tagihan. */
    private const PAID = '(SELECT item_id, SUM(amount) AS paid FROM payment_installments WHERE deleted_at IS NULL GROUP BY item_id)';

    private const COLS = 'i.id, i.category, i.period_month, i.period_year, i.description, i.notes, i.amount_due, i.due_date, COALESCE(pd.paid, 0) AS paid,
        p.id AS payment_id, p.payment_code, p.payment_date, p.jenjang, p.kelas, p.student_id,
        s.name AS student_name, s.nis, s.student_code, s.status AS student_status';

    private const SORTS = [
        'date' => 'p.payment_date {dir}, i.id {dir}',
        'code' => 'p.payment_code {dir}, i.id {dir}',
        'name' => 's.name {dir}',
        'due'  => 'i.amount_due {dir}',
        'paid' => 'COALESCE(pd.paid, 0) {dir}',
        'sisa' => '(i.amount_due - COALESCE(pd.paid, 0)) {dir}',
        'dued' => 'i.due_date {dir}',
    ];

    private static function from(): string
    {
        return 'FROM payment_items i
                JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
                JOIN students s ON s.id = p.student_id
                LEFT JOIN ' . self::PAID . ' pd ON pd.item_id = i.id';
    }

    /* ---------- Penomoran ---------- */

    /** TGH-YYYYMMDD-NNNN; penghitung atomik per tanggal (aman dari duplikat). Panggil di dalam transaksi DB. */
    public static function nextCode(string $date): string
    {
        Database::execute(
            'INSERT INTO payment_sequences (seq_date, last_no) VALUES (?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
            [$date]
        );
        return 'TGH-' . str_replace('-', '', $date) . '-' . str_pad((string) Database::lastInsertId(), 4, '0', STR_PAD_LEFT);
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
     * Keterangan tagihan menurut bentuk isian kategorinya: tipe spp "Desember 2026"; tipe antar jemput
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
     * Uraian pembayaran untuk cetak laporan: "SPP Desember 2026", "Antar Jemput Desember 2026 (Antar saja)", "Biaya Kegiatan".
     * Jenis antar jemput hanya ditambahkan bila berbeda dari nama kategorinya.
     */
    public static function uraian(string $category, ?int $month, ?int $year, ?string $description): string
    {
        $cat    = PaymentCategory::name($category);
        $period = ($month && $year) ? bulan_nama($month) . ' ' . $year : '';
        $desc   = trim((string) $description);
        $norm   = static fn (string $s): string => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s)) ?? '';
        return match (PaymentCategory::type($category)) {
            'spp'          => trim($cat . ' ' . $period),
            'antar_jemput' => trim($cat . ' ' . $period) . ($desc !== '' && $norm($desc) !== $norm($cat) ? ' (' . $desc . ')' : ''),
            default        => $desc !== '' ? $desc : $cat,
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

    /** Kunci baris santri (serialisasi pembuatan tagihan untuk santri yang sama). Panggil di dalam transaksi DB. */
    public static function lockStudent(int $studentId): ?array
    {
        return Database::fetchOne('SELECT id, name, jenjang, kelas, status FROM students WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$studentId]);
    }

    /**
     * Kunci baris tagihan, URUT id (urutan tetap mencegah deadlock antar pembayar). Panggil di dalam transaksi DB SEBELUM
     * membaca total terbayar, supaya pembacaan sesudahnya selalu melihat pembayaran yang baru saja di-commit pihak lain.
     * @param int[] $ids
     * @return int[] id yang ditemukan & masih aktif
     */
    public static function lockItems(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll("SELECT id FROM payment_items WHERE id IN ({$in}) AND deleted_at IS NULL ORDER BY id FOR UPDATE", $ids);
        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    public static function insertHeader(array $d): int
    {
        Database::execute(
            'INSERT INTO payments (payment_code, student_id, payment_date, jenjang, kelas, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$d['code'], $d['student_id'], $d['date'], $d['jenjang'], $d['kelas'], $d['notes'], $d['created_by']]
        );
        return Database::lastInsertId();
    }

    public static function updateHeader(int $id, string $date, int $userId): void
    {
        Database::execute('UPDATE payments SET payment_date = ?, updated_by = ? WHERE id = ? AND deleted_at IS NULL', [$date, $userId, $id]);
    }

    /** Soft delete kepala (dipakai bila tidak ada lagi tagihan aktif di bawahnya). */
    public static function softDeleteHeader(int $id, int $userId): void
    {
        Database::execute('UPDATE payments SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL', [$userId, $id]);
    }

    public static function insertItem(int $paymentId, array $i, ?string $dupKey): int
    {
        Database::execute(
            'INSERT INTO payment_items (payment_id, category, period_month, period_year, description, notes, amount_due, due_date, dup_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$paymentId, $i['category'], $i['period_month'], $i['period_year'], $i['description'], $i['notes'], $i['amount_due'], $i['due_date'], $dupKey]
        );
        return Database::lastInsertId();
    }

    public static function updateItem(int $id, array $i, ?string $dupKey): void
    {
        Database::execute(
            'UPDATE payment_items SET period_month = ?, period_year = ?, description = ?, notes = ?, amount_due = ?, due_date = ?, dup_key = ? WHERE id = ? AND deleted_at IS NULL',
            [$i['period_month'], $i['period_year'], $i['description'], $i['notes'], $i['amount_due'], $i['due_date'], $dupKey, $id]
        );
    }

    /** Soft delete tagihan; kunci anti-duplikasi dilepas agar periode itu bisa ditagih ulang. */
    public static function softDeleteItem(int $id): void
    {
        Database::execute('UPDATE payment_items SET deleted_at = NOW(), dup_key = NULL WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function activeItemCount(int $paymentId): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM payment_items WHERE payment_id = ? AND deleted_at IS NULL', [$paymentId]);
    }

    /** Tagihan lain (selain $exceptItemId) yang memakai kunci anti-duplikasi yang sama. */
    public static function findDuplicate(string $dupKey, int $exceptItemId = 0): ?array
    {
        return Database::fetchOne(
            'SELECT i.id, p.payment_code FROM payment_items i JOIN payments p ON p.id = i.payment_id
              WHERE i.dup_key = ? AND i.id <> ? AND i.deleted_at IS NULL AND p.deleted_at IS NULL LIMIT 1',
            [$dupKey, $exceptItemId]
        );
    }

    /* ---------- Baca ---------- */

    /** Tagihan aktif (mentah) lengkap dengan total terbayar saat ini; null bila tidak ada/sudah dihapus. */
    public static function raw(int $itemId): ?array
    {
        return Database::fetchOne('SELECT ' . self::COLS . ' ' . self::from() . ' WHERE i.id = ? AND i.deleted_at IS NULL', [$itemId]);
    }

    /** Beberapa tagihan aktif (mentah) sekaligus, kunci = id. @param int[] $ids @return array<int,array> */
    public static function rawMany(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach (Database::fetchAll('SELECT ' . self::COLS . ' ' . self::from() . " WHERE i.id IN ({$in}) AND i.deleted_at IS NULL", $ids) as $r) {
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    /** Tagihan lengkap + riwayat detail pembayaran (termasuk yang dibatalkan, ditandai) untuk halaman detail/ubah. */
    public static function find(int $itemId): ?array
    {
        $r = self::raw($itemId);
        if ($r === null) {
            return null;
        }
        $row = self::present($r);
        $row['siblings'] = max(0, self::activeItemCount((int) $r['payment_id']) - 1); // >0 = kepala lama yang memuat tagihan lain
        $row['created_by'] = null;
        $meta = Database::fetchOne(
            'SELECT u.name AS created_by, ub.name AS updated_by, p.created_at, p.updated_at
               FROM payments p LEFT JOIN users u ON u.id = p.created_by LEFT JOIN users ub ON ub.id = p.updated_by WHERE p.id = ?',
            [$r['payment_id']]
        ) ?? [];
        $row['created_by'] = $meta['created_by'] ?? null;
        $row['updated_by'] = $meta['updated_by'] ?? null;
        $row['created_at'] = $meta['created_at'] ?? null;
        $row['updated_at'] = $meta['updated_at'] ?? null;

        $hist = Database::fetchAll(
            'SELECT n.id, n.receipt_id, n.paid_at, n.amount, n.deleted_at, r.receipt_code, r.voided_at, r.void_reason, b.name AS bank_name, b.account_type AS bank_type
               FROM payment_installments n
               LEFT JOIN payment_receipts r ON r.id = n.receipt_id
               LEFT JOIN bank_accounts b ON b.id = r.bank_account_id
              WHERE n.item_id = ? AND (r.id IS NULL OR r.deleted_at IS NULL) ORDER BY n.paid_at, n.id',
            [$itemId]
        );
        $row['history'] = array_map(static fn (array $h): array => [
            'id'           => (int) $h['id'],
            'receipt_id'   => $h['receipt_id'] === null ? null : (int) $h['receipt_id'],
            'receipt_code' => $h['receipt_code'],
            'paid_at'      => $h['paid_at'],
            'amount'       => (int) $h['amount'],
            'bank'         => $h['bank_name'],
            'bank_type'    => $h['bank_type'],
            'voided'       => $h['deleted_at'] !== null,
            'void_reason'  => $h['void_reason'],
        ], $hist);
        return $row;
    }

    /** Tagihan santri yang masih punya sisa (> 0) — dasar pilihan di form Pembayaran. @return array<int,array> */
    public static function outstanding(int $studentId): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::COLS . ' ' . self::from() . '
              WHERE p.student_id = ? AND i.deleted_at IS NULL AND (i.amount_due - COALESCE(pd.paid, 0)) > 0
              ORDER BY p.payment_date, i.id',
            [$studentId]
        );
        return array_map([self::class, 'present'], $rows);
    }

    /** Semua tagihan aktif satu santri (cek duplikat di form tagihan). @return array<int,array> */
    public static function forStudent(int $studentId): array
    {
        $rows = Database::fetchAll(
            'SELECT ' . self::COLS . ' ' . self::from() . ' WHERE p.student_id = ? AND i.deleted_at IS NULL ORDER BY p.payment_date DESC, i.id DESC',
            [$studentId]
        );
        return array_map([self::class, 'present'], $rows);
    }

    public static function present(array $r): array
    {
        $due  = (int) $r['amount_due'];
        $paid = (int) $r['paid'];
        $m    = $r['period_month'] === null ? null : (int) $r['period_month'];
        $y    = $r['period_year'] === null ? null : (int) $r['period_year'];
        $detail = self::detailLabel($r['category'], $m, $y, $r['description']);
        $sisa = max(0, $due - $paid);
        return [
            'id'             => (int) $r['id'],
            'payment_id'     => (int) $r['payment_id'],
            'code'           => $r['payment_code'],
            'date'           => $r['payment_date'],
            'due_date'       => $r['due_date'],
            'overdue'        => $sisa > 0 && $r['due_date'] !== null && $r['due_date'] < date('Y-m-d'),
            'student_id'     => (int) $r['student_id'],
            'student'        => $r['student_name'],
            'student_status' => $r['student_status'],
            'nis'            => $r['nis'],
            'student_code'   => $r['student_code'],
            'jenjang'        => $r['jenjang'],
            'kelas'          => $r['kelas'],
            'category'       => $r['category'],
            'category_label' => PaymentCategory::name($r['category']),
            'period_month'   => $m,
            'period_year'    => $y,
            'description'    => $r['description'],
            'notes'          => $r['notes'],
            'detail'         => $detail,
            'label'          => PaymentCategory::name($r['category']) . ($detail !== '' ? ' — ' . $detail : ''),
            'uraian'         => self::uraian($r['category'], $m, $y, $r['description']),
            'due'            => $due,
            'paid'           => $paid,
            'sisa'           => $sisa,
            'status'         => self::status($due, $paid),
        ];
    }

    /* ---------- Daftar ---------- */

    /** @return array{0:string,1:array} [WHERE ..., params]; alias: i = payment_items, p = payments, s = students, pd = total terbayar */
    private static function where(array $f): array
    {
        $sql = ['i.deleted_at IS NULL'];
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
            $sql[] = 'i.category = ?';
            $p[]   = $f['category'];
        }
        if (!empty($f['status']) && isset(self::STATUSES[$f['status']])) {
            $sql[] = match ($f['status']) {
                'belum_bayar' => 'COALESCE(pd.paid, 0) = 0',
                'lunas'       => 'COALESCE(pd.paid, 0) >= i.amount_due',
                default       => 'COALESCE(pd.paid, 0) > 0 AND COALESCE(pd.paid, 0) < i.amount_due',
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
        if (!empty($f['month'])) {
            $sql[] = 'i.period_month = ?';
            $p[]   = (int) $f['month'];
        }
        if (!empty($f['year'])) {
            $sql[] = 'i.period_year = ?';
            $p[]   = (int) $f['year'];
        }
        return ['WHERE ' . implode(' AND ', $sql), $p];
    }

    /** @return array{items:array,total:int,summary:array{count:int,due:int,paid:int,sisa:int}} */
    public static function paginate(array $f, string $sort, string $dir, int $page, int $perPage): array
    {
        [$where, $params] = self::where($f);
        $dir   = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $order = str_replace('{dir}', $dir, self::SORTS[$sort] ?? self::SORTS['date']);
        $from  = self::from();

        $agg = Database::fetchOne(
            "SELECT COUNT(*) AS n, COALESCE(SUM(i.amount_due), 0) AS due, COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS paid {$from} {$where}",
            $params
        ) ?? ['n' => 0, 'due' => 0, 'paid' => 0];

        $rows = Database::fetchAll(
            'SELECT ' . self::COLS . " {$from} {$where} ORDER BY {$order}, i.id DESC LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, max(0, ($page - 1) * $perPage)])
        );

        $due  = (int) $agg['due'];
        $paid = (int) $agg['paid'];
        return [
            'items'   => array_map([self::class, 'present'], $rows),
            'total'   => (int) $agg['n'],
            'summary' => ['count' => (int) $agg['n'], 'due' => $due, 'paid' => $paid, 'sisa' => $due - $paid],
        ];
    }

    /**
     * Agregat untuk dashboard: tagihan yang cocok dengan filter, dikelompokkan per kategori.
     * @return array<int,array{category:string,n:int,due:int,paid:int}>
     */
    public static function totalsByCategory(array $f): array
    {
        [$where, $params] = self::where($f);
        $rows = Database::fetchAll(
            'SELECT i.category, COUNT(*) AS n, COALESCE(SUM(i.amount_due), 0) AS due, COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS paid '
            . self::from() . " {$where} GROUP BY i.category",
            $params
        );
        return array_map(static fn (array $r): array => ['category' => (string) $r['category'], 'n' => (int) $r['n'], 'due' => (int) $r['due'], 'paid' => (int) $r['paid']], $rows);
    }

    /**
     * Agregat untuk dashboard: tagihan per kelompok waktu (tanggal tagihan). $expr = ekspresi SQL dari daftar putih (bukan input pengguna).
     * @return array<string,array{due:int,paid:int}> kunci = nilai ekspresi
     */
    public static function totalsByBucket(array $f, string $expr): array
    {
        if (!in_array($expr, ["DATE_FORMAT(p.payment_date, '%Y-%m')", 'p.payment_date'], true)) {
            throw new \InvalidArgumentException('Ekspresi tidak diizinkan.');
        }
        [$where, $params] = self::where($f);
        $rows = Database::fetchAll(
            "SELECT {$expr} AS k, COALESCE(SUM(i.amount_due), 0) AS due, COALESCE(SUM(LEAST(COALESCE(pd.paid, 0), i.amount_due)), 0) AS paid "
            . self::from() . " {$where} GROUP BY k",
            $params
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['k']] = ['due' => (int) $r['due'], 'paid' => (int) $r['paid']];
        }
        return $out;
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
