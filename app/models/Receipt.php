<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Pembayaran (uang yang diterima dari santri): payment_receipts (satu transaksi) > payment_installments (detail per tagihan).
 * Pembayaran TIDAK menyentuh saldo rekening/Cashflow; rekening sumber hanya informasi. Pembatalan = receipt ditandai voided
 * dan detailnya di-soft-delete (deleted_at), sehingga sisa tagihan otomatis kembali sementara riwayat tetap utuh.
 */
final class Receipt
{
    public const STATUSES = ['aktif' => 'Berhasil', 'batal' => 'Dibatalkan'];
    public const REPORT_LIMIT = 3000; // batas baris laporan cetak

    private const SORTS = [
        'date'  => 'r.receipt_date {dir}, r.id {dir}',
        'code'  => 'r.receipt_code {dir}',
        'name'  => 's.name {dir}',
        'total' => 'r.total_amount {dir}',
    ];

    /** BYR-YYYYMMDD-NNNN; penghitung atomik per tanggal. Panggil di dalam transaksi DB. */
    public static function nextCode(string $date): string
    {
        Database::execute(
            'INSERT INTO receipt_sequences (seq_date, last_no) VALUES (?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
            [$date]
        );
        return 'BYR-' . str_replace('-', '', $date) . '-' . str_pad((string) Database::lastInsertId(), 4, '0', STR_PAD_LEFT);
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO payment_receipts (receipt_code, student_id, bank_account_id, receipt_date, total_amount, jenjang, kelas, notes, request_key, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$d['code'], $d['student_id'], $d['bank_account_id'], $d['date'], $d['total'], $d['jenjang'], $d['kelas'], $d['notes'], $d['request_key'], $d['created_by']]
        );
        return Database::lastInsertId();
    }

    public static function insertDetail(int $receiptId, int $itemId, string $date, int $amount, int $userId): int
    {
        Database::execute(
            'INSERT INTO payment_installments (item_id, receipt_id, paid_at, amount, created_by) VALUES (?, ?, ?, ?, ?)',
            [$itemId, $receiptId, $date, $amount, $userId]
        );
        return Database::lastInsertId();
    }

    /** Kunci baris transaksi (serialisasi pembatalan ganda). Panggil di dalam transaksi DB. */
    public static function lock(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM payment_receipts WHERE id = ? FOR UPDATE', [$id]);
    }

    /** id transaksi yang sudah memakai token form ini (klik ganda / kirim ulang), atau null. */
    public static function idByKey(string $key): ?int
    {
        $v = Database::fetchValue('SELECT id FROM payment_receipts WHERE request_key = ?', [$key]);
        return $v === null ? null : (int) $v;
    }

    /** id tagihan pada detail AKTIF transaksi ini, urut id (untuk penguncian). @return int[] */
    public static function activeItemIds(int $id): array
    {
        $rows = Database::fetchAll('SELECT DISTINCT item_id FROM payment_installments WHERE receipt_id = ? AND deleted_at IS NULL ORDER BY item_id', [$id]);
        return array_map(static fn (array $r): int => (int) $r['item_id'], $rows);
    }

    /** Batalkan: tandai transaksi + soft delete detail aktifnya. Jejak (siapa, kapan, alasan) tersimpan di baris transaksi. */
    public static function void(int $id, int $userId, string $reason): void
    {
        Database::execute('UPDATE payment_receipts SET voided_at = NOW(), voided_by = ?, void_reason = ? WHERE id = ? AND voided_at IS NULL', [$userId, $reason, $id]);
        Database::execute('UPDATE payment_installments SET deleted_at = NOW(), deleted_by = ? WHERE receipt_id = ? AND deleted_at IS NULL', [$userId, $id]);
    }

    /**
     * Hapus transaksi (soft delete): baris transaksi ditandai dihapus DAN dibatalkan, detail pembayarannya di-soft-delete.
     * Akibatnya sisa tagihan kembali otomatis (terbayar = SUM detail aktif) dan saldo kas/rekening tidak lagi menghitungnya.
     * Baris tetap ada sebagai jejak; siapa/kapan/alasan tersimpan di sini dan di Audit Log. Panggil di dalam transaksi DB.
     */
    public static function softDelete(int $id, int $userId, string $reason): void
    {
        Database::execute(
            'UPDATE payment_receipts
                SET deleted_at = NOW(), deleted_by = ?, delete_reason = ?,
                    voided_at = COALESCE(voided_at, NOW()), voided_by = COALESCE(voided_by, ?), void_reason = COALESCE(void_reason, ?)
              WHERE id = ? AND deleted_at IS NULL',
            [$userId, $reason, $userId, 'Transaksi dihapus', $id]
        );
        Database::execute(
            'UPDATE payment_installments SET deleted_at = COALESCE(deleted_at, NOW()), deleted_by = COALESCE(deleted_by, ?) WHERE receipt_id = ?',
            [$userId, $id]
        );
    }

    /**
     * Baris laporan pembayaran (satu baris per detail pembayaran AKTIF, urut tanggal): dasar cetak 6 kolom.
     * Hanya transaksi berhasil (tidak dibatalkan/dihapus). Mengikuti filter daftar Pembayaran.
     * @return array<int,array{date:string,code:string,bank:?string,uraian:string,amount:int,student_id:int,student:string,receipt_id:int}>
     */
    public static function reportLines(array $f, int $limit = self::REPORT_LIMIT + 1): array
    {
        [$where, $params] = self::where($f);
        $line = '';
        if (!empty($f['category']) && PaymentCategory::exists((string) $f['category'])) {
            $line = ' AND it.category = ?';
            $params[] = $f['category'];
        }
        $rows = Database::fetchAll(
            "SELECT r.id AS receipt_id, r.receipt_code, r.receipt_date, r.student_id, s.name AS student_name, b.name AS bank_name,
                    n.amount, it.category, it.period_month, it.period_year, it.description
               FROM payment_installments n
               JOIN payment_receipts r ON r.id = n.receipt_id
               JOIN payment_items it ON it.id = n.item_id
               JOIN students s ON s.id = r.student_id
               LEFT JOIN bank_accounts b ON b.id = r.bank_account_id
               {$where} AND r.voided_at IS NULL AND n.deleted_at IS NULL{$line}
              ORDER BY r.receipt_date, r.id, n.id
              LIMIT " . max(1, $limit),
            $params
        );
        return array_map(static fn (array $r): array => [
            'receipt_id' => (int) $r['receipt_id'],
            'date'       => (string) $r['receipt_date'],
            'code'       => (string) $r['receipt_code'],
            'bank'       => $r['bank_name'],
            'uraian'     => Invoice::uraian((string) $r['category'], $r['period_month'] === null ? null : (int) $r['period_month'], $r['period_year'] === null ? null : (int) $r['period_year'], $r['description']),
            'amount'     => (int) $r['amount'],
            'student_id' => (int) $r['student_id'],
            'student'    => (string) $r['student_name'],
        ], $rows);
    }

    /** Transaksi lengkap (kepala + detail + sisa) untuk halaman detail/cetak. null bila tidak ada. */
    public static function find(int $id): ?array
    {
        $r = Database::fetchOne(
            'SELECT r.*, s.name AS student_name, s.nis, s.student_code, s.status AS student_status,
                    b.name AS bank_name, b.account_type AS bank_type, b.bank_name AS bank_bank, b.account_number AS bank_number, b.account_holder AS bank_holder,
                    u.name AS created_by_name, vu.name AS voided_by_name
               FROM payment_receipts r
               JOIN students s ON s.id = r.student_id
               LEFT JOIN bank_accounts b ON b.id = r.bank_account_id
               LEFT JOIN users u ON u.id = r.created_by
               LEFT JOIN users vu ON vu.id = r.voided_by
              WHERE r.id = ? AND r.deleted_at IS NULL',
            [$id]
        );
        if ($r === null) {
            return null;
        }
        $voided = $r['voided_at'] !== null;

        $rows = Database::fetchAll(
            'SELECT n.id, n.item_id, n.amount, n.paid_at, n.deleted_at,
                    i.category, i.period_month, i.period_year, i.description, i.notes, i.amount_due, i.deleted_at AS item_deleted,
                    p.payment_code AS invoice_code,
                    COALESCE(pd.paid, 0) AS paid_now,
                    (SELECT COALESCE(SUM(x.amount), 0) FROM payment_installments x WHERE x.item_id = n.item_id AND x.deleted_at IS NULL AND x.id <= n.id) AS paid_through
               FROM payment_installments n
               JOIN payment_items i ON i.id = n.item_id
               JOIN payments p ON p.id = i.payment_id
               LEFT JOIN (SELECT item_id, SUM(amount) AS paid FROM payment_installments WHERE deleted_at IS NULL GROUP BY item_id) pd ON pd.item_id = n.item_id
              WHERE n.receipt_id = ? ORDER BY n.id',
            [$id]
        );
        $details = array_map(static function (array $d) use ($voided): array {
            $m = $d['period_month'] === null ? null : (int) $d['period_month'];
            $y = $d['period_year'] === null ? null : (int) $d['period_year'];
            $detail = Invoice::detailLabel($d['category'], $m, $y, $d['description']);
            $due  = (int) $d['amount_due'];
            return [
                'id'             => (int) $d['id'],
                'item_id'        => (int) $d['item_id'],
                'invoice_code'   => $d['invoice_code'],
                'category'       => $d['category'],
                'category_label' => PaymentCategory::name($d['category']),
                'detail'         => $detail,
                'notes'          => $d['notes'],
                'label'          => PaymentCategory::name($d['category']) . ($detail !== '' ? ' — ' . $detail : ''),
                'uraian'         => Invoice::uraian($d['category'], $m, $y, $d['description']),
                'due'            => $due,
                'amount'         => (int) $d['amount'],
                // sisa tagihan tepat setelah pembayaran ini (berurutan menurut waktu pencatatan); transaksi batal tidak punya
                'sisa_after'     => $voided ? null : max(0, $due - (int) $d['paid_through']),
                'sisa_now'       => max(0, $due - (int) $d['paid_now']),
                'item_deleted'   => $d['item_deleted'] !== null,
            ];
        }, $rows);

        return [
            'id'          => (int) $r['id'],
            'code'        => $r['receipt_code'],
            'date'        => $r['receipt_date'],
            'notes'       => $r['notes'],
            'jenjang'     => $r['jenjang'],
            'kelas'       => $r['kelas'],
            'total'       => (int) $r['total_amount'],
            'status'      => $voided ? 'batal' : 'aktif',
            'student'     => ['id' => (int) $r['student_id'], 'name' => $r['student_name'], 'nis' => $r['nis'], 'code' => $r['student_code'], 'status' => $r['student_status']],
            'bank'        => $r['bank_account_id'] === null ? null : [
                'id' => (int) $r['bank_account_id'], 'type' => $r['bank_type'] === 'kas' ? 'kas' : 'bank', 'name' => $r['bank_name'], 'bank' => $r['bank_bank'], 'number' => $r['bank_number'], 'holder' => $r['bank_holder'],
            ],
            'created_by'  => $r['created_by_name'],
            'created_at'  => $r['created_at'],
            'voided_at'   => $r['voided_at'],
            'voided_by'   => $r['voided_by_name'],
            'void_reason' => $r['void_reason'],
            'details'     => $details,
        ];
    }

    /* ---------- Daftar ---------- */

    /** @return array{0:string,1:array}; alias: r = payment_receipts, s = students */
    private static function where(array $f): array
    {
        $sql = ['r.deleted_at IS NULL'];
        $p   = [];

        foreach (array_slice(preg_split('/\s+/u', trim((string) ($f['q'] ?? ''))) ?: [], 0, 5) as $tok) {
            if ($tok === '') {
                continue;
            }
            $l = Student::like($tok);
            $sql[] = '(s.name LIKE ? OR s.student_code LIKE ? OR s.nis LIKE ? OR r.receipt_code LIKE ? OR r.notes LIKE ?)';
            array_push($p, "%{$l}%", "{$l}%", "{$l}%", "%{$l}%", "%{$l}%");
        }
        if (!empty($f['student_id'])) {
            $sql[] = 'r.student_id = ?';
            $p[]   = (int) $f['student_id'];
        }
        if (!empty($f['bank_id'])) {
            $sql[] = 'r.bank_account_id = ?';
            $p[]   = (int) $f['bank_id'];
        }
        if (!empty($f['category']) && PaymentCategory::exists((string) $f['category'])) {
            $sql[] = 'EXISTS (SELECT 1 FROM payment_installments x JOIN payment_items it ON it.id = x.item_id WHERE x.receipt_id = r.id AND it.category = ?)';
            $p[]   = $f['category'];
        }
        if (($f['status'] ?? '') === 'aktif') {
            $sql[] = 'r.voided_at IS NULL';
        } elseif (($f['status'] ?? '') === 'batal') {
            $sql[] = 'r.voided_at IS NOT NULL';
        }
        if (!empty($f['from'])) {
            $sql[] = 'r.receipt_date >= ?';
            $p[]   = $f['from'];
        }
        if (!empty($f['to'])) {
            $sql[] = 'r.receipt_date <= ?';
            $p[]   = $f['to'];
        }
        return ['WHERE ' . implode(' AND ', $sql), $p];
    }

    /** @return array{items:array,total:int,summary:array{count:int,amount:int,voided:int}} */
    public static function paginate(array $f, string $sort, string $dir, int $page, int $perPage): array
    {
        [$where, $params] = self::where($f);
        $dir   = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $order = str_replace('{dir}', $dir, self::SORTS[$sort] ?? self::SORTS['date']);
        $from  = 'FROM payment_receipts r JOIN students s ON s.id = r.student_id LEFT JOIN bank_accounts b ON b.id = r.bank_account_id';

        $agg = Database::fetchOne(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN r.voided_at IS NULL THEN 1 ELSE 0 END), 0) AS active_n,
                    COALESCE(SUM(CASE WHEN r.voided_at IS NULL THEN r.total_amount ELSE 0 END), 0) AS amount,
                    COALESCE(SUM(CASE WHEN r.voided_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS voided
               {$from} {$where}",
            $params
        ) ?? ['n' => 0, 'active_n' => 0, 'amount' => 0, 'voided' => 0];

        $rows = Database::fetchAll(
            "SELECT r.id, r.receipt_code, r.receipt_date, r.total_amount, r.notes, r.voided_at, r.void_reason, r.jenjang, r.kelas, r.student_id,
                    s.name AS student_name, s.nis, s.student_code, b.name AS bank_name,
                    (SELECT COUNT(*) FROM payment_installments x WHERE x.receipt_id = r.id) AS detail_count,
                    (SELECT GROUP_CONCAT(DISTINCT it.category ORDER BY it.category SEPARATOR ',')
                       FROM payment_installments x JOIN payment_items it ON it.id = x.item_id WHERE x.receipt_id = r.id) AS cats
               {$from} {$where}
              ORDER BY {$order}, r.id DESC LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, max(0, ($page - 1) * $perPage)])
        );

        $items = array_map(static fn (array $r): array => [
            'id'           => (int) $r['id'],
            'code'         => $r['receipt_code'],
            'date'         => $r['receipt_date'],
            'student_id'   => (int) $r['student_id'],
            'student'      => $r['student_name'],
            'nis'          => $r['nis'],
            'student_code' => $r['student_code'],
            'jenjang'      => $r['jenjang'],
            'kelas'        => $r['kelas'],
            'bank'         => $r['bank_name'],
            'total'        => (int) $r['total_amount'],
            'notes'        => $r['notes'],
            'detail_count' => (int) $r['detail_count'],
            'categories'   => array_values(array_filter(explode(',', (string) $r['cats']))),
            'status'       => $r['voided_at'] !== null ? 'batal' : 'aktif',
            'void_reason'  => $r['void_reason'],
        ], $rows);

        return [
            'items'   => $items,
            'total'   => (int) $agg['n'],
            'summary' => ['count' => (int) $agg['active_n'], 'amount' => (int) $agg['amount'], 'voided' => (int) $agg['voided']],
        ];
    }
}
