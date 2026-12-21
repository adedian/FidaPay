<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Mutasi Kas & Bank (seperti "Mutasi Bank" di Cashflow). Buku besar per kas/rekening disusun dari tiga sumber:
 *   pay = pembayaran santri (masuk, otomatis dari payment_receipts) · mut = pemasukan/pengeluaran manual (account_mutations)
 *   adj = penyesuaian saldo (account_adjustments, menu "Atur Saldo").
 * Saldo = saldo awal + Σ(signed). Yang dibatalkan (voided) tidak pernah dihitung. Semua rupiah bilangan bulat.
 */
final class Mutation
{
    public const MAX_AMOUNT = 999999999999;

    /** Kategori bawaan (saran isian); kategori yang pernah dipakai ikut muncul. */
    public const CATEGORIES = [
        'in'  => ['Donasi', 'Infaq / Sedekah', 'Dana BOS', 'Hibah / Bantuan', 'Pendapatan lain'],
        'out' => ['Gaji & Honor', 'Listrik, Air & Internet', 'ATK & Perlengkapan', 'Perawatan & Perbaikan', 'Kegiatan / Acara', 'Konsumsi', 'Transport',
                  'Kebersihan & Keamanan', 'Pajak & Administrasi Bank', 'Pengeluaran lain'],
    ];

    /** Migrasi 014 sudah dijalankan? */
    public static function ready(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                Database::fetchValue('SELECT 1 FROM account_mutations LIMIT 1');
                Database::fetchValue('SELECT opening_balance FROM bank_accounts LIMIT 1');
                $ok = true;
            } catch (PDOException) {
                $ok = false;
            }
        }
        return $ok;
    }

    /** Gabungan tiga sumber: satu baris = satu mutasi bertanda (signed + = masuk, − = keluar). */
    private static function unionSql(): string
    {
        return "SELECT 'pay' AS src, r.id AS ref_id, r.bank_account_id AS account_id, r.receipt_date AS d, r.created_at AS ts, 1 AS ord,
                       r.receipt_code AS code, s.name AS party,
                       CASE WHEN r.notes IS NULL OR r.notes = '' THEN 'Pembayaran santri' ELSE CONCAT('Pembayaran santri — ', r.notes) END AS descr,
                       'Pembayaran santri' AS category, NULL AS ref_no, NULL AS note, CAST(r.total_amount AS SIGNED) AS signed
                  FROM payment_receipts r JOIN students s ON s.id = r.student_id
                 WHERE r.voided_at IS NULL AND r.deleted_at IS NULL
                UNION ALL
                SELECT 'mut', m.id, m.account_id, m.mut_date, m.created_at, 2, m.voucher_code, m.party, m.description, m.category, m.ref_no, m.note,
                       CASE WHEN m.direction = 'in' THEN CAST(m.amount AS SIGNED) ELSE -CAST(m.amount AS SIGNED) END
                  FROM account_mutations m WHERE m.voided_at IS NULL
                UNION ALL
                SELECT 'adj', a.id, a.account_id, a.adj_date, a.created_at, 3, NULL, NULL,
                       CASE WHEN a.note IS NULL OR a.note = '' THEN 'Penyesuaian saldo' ELSE CONCAT('Penyesuaian saldo — ', a.note) END,
                       'Penyesuaian saldo', NULL, NULL, a.amount
                  FROM account_adjustments a";
    }

    /** Buku besar + saldo berjalan per kas/rekening (saldo awal + kumulatif). */
    private static function ledgerSql(): string
    {
        return "SELECT x.*, b.name AS account_name, b.account_type,
                       CASE WHEN b.id IS NULL THEN NULL
                            ELSE b.opening_balance + SUM(x.signed) OVER (PARTITION BY x.account_id ORDER BY x.d, x.ts, x.ord, x.ref_id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW)
                       END AS running
                  FROM (" . self::unionSql() . ") x LEFT JOIN bank_accounts b ON b.id = x.account_id";
    }

    /** Kondisi filter di atas buku besar. @return array{0:string,1:array} */
    private static function where(array $f): array
    {
        $w = ['1 = 1'];
        $p = [];
        if (!empty($f['sel'])) {   // baris terpilih: hanya yang dipilih, filter lain diabaikan
            $or = [];
            foreach (['pay', 'mut', 'adj'] as $src) {
                if (!empty($f['sel'][$src])) {
                    $ids = array_map('intval', $f['sel'][$src]);
                    $or[] = '(t.src = ? AND t.ref_id IN (' . implode(',', array_fill(0, count($ids), '?')) . '))';
                    $p[] = $src;
                    array_push($p, ...$ids);
                }
            }
            return [implode(' OR ', $or) ?: '1 = 0', $p];
        }
        if (($f['account'] ?? 0) > 0) {
            $w[] = 't.account_id = ?';
            $p[] = (int) $f['account'];
        }
        if (($f['dir'] ?? '') === 'in') {
            $w[] = 't.signed > 0';
        } elseif (($f['dir'] ?? '') === 'out') {
            $w[] = 't.signed < 0';
        }
        if (in_array($f['src'] ?? '', ['pay', 'mut', 'adj'], true)) {
            $w[] = 't.src = ?';
            $p[] = $f['src'];
        }
        if (($f['category'] ?? '') !== '') {
            $w[] = 't.category = ?';
            $p[] = $f['category'];
        }
        if (($f['from'] ?? '') !== '') {
            $w[] = 't.d >= ?';
            $p[] = $f['from'];
        }
        if (($f['to'] ?? '') !== '') {
            $w[] = 't.d <= ?';
            $p[] = $f['to'];
        }
        foreach (array_slice(preg_split('/\s+/u', trim((string) ($f['q'] ?? ''))) ?: [], 0, 5) as $tok) {
            if ($tok === '') {
                continue;
            }
            $l = '%' . Student::like($tok) . '%';
            $w[] = '(t.descr LIKE ? OR t.party LIKE ? OR t.code LIKE ? OR t.ref_no LIKE ? OR t.note LIKE ? OR t.account_name LIKE ?)';
            array_push($p, $l, $l, $l, $l, $l, $l);
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * @return array{rows:array,total:int,sum_in:int,sum_out:int}
     */
    public static function ledger(array $f, int $page, int $perPage, bool $asc = false): array
    {
        [$where, $p] = self::where($f);
        $base = '(' . self::ledgerSql() . ') t';
        $tot = Database::fetchOne("SELECT COUNT(*) AS n, COALESCE(SUM(GREATEST(t.signed, 0)), 0) AS sin, COALESCE(SUM(-LEAST(t.signed, 0)), 0) AS sout FROM {$base} WHERE {$where}", $p) ?: [];
        $dir = $asc ? 'ASC' : 'DESC';
        $limit = $perPage > 0 ? ' LIMIT ' . $perPage . ' OFFSET ' . max(0, ($page - 1) * $perPage) : '';
        $rows = Database::fetchAll(
            "SELECT t.* FROM {$base} WHERE {$where} ORDER BY t.d {$dir}, t.ts {$dir}, t.ord {$dir}, t.ref_id {$dir}{$limit}",
            $p
        );
        return [
            'rows'    => array_map([self::class, 'presentRow'], $rows),
            'total'   => (int) ($tot['n'] ?? 0),
            'sum_in'  => (int) ($tot['sin'] ?? 0),
            'sum_out' => (int) ($tot['sout'] ?? 0),
        ];
    }

    /** Saldo awal periode: saldo awal kas/rekening + seluruh mutasi sebelum tanggal "dari". */
    public static function openingFor(int $account, string $from): int
    {
        $open = (int) Database::fetchValue(
            'SELECT COALESCE(SUM(opening_balance), 0) FROM bank_accounts' . ($account > 0 ? ' WHERE id = ?' : ''),
            $account > 0 ? [$account] : []
        );
        if ($from === '') {
            return $open;
        }
        $sql = 'SELECT COALESCE(SUM(u.signed), 0) FROM (' . self::unionSql() . ') u WHERE u.d < ?' . ($account > 0 ? ' AND u.account_id = ?' : '');
        return $open + (int) Database::fetchValue($sql, $account > 0 ? [$from, $account] : [$from]);
    }

    private static function presentRow(array $r): array
    {
        $signed = (int) $r['signed'];
        return [
            'src' => (string) $r['src'], 'ref_id' => (int) $r['ref_id'], 'account_id' => $r['account_id'] === null ? null : (int) $r['account_id'],
            'account_name' => $r['account_name'] ?? null, 'account_type' => $r['account_type'] ?? null,
            'date' => (string) $r['d'], 'code' => $r['code'], 'party' => $r['party'], 'description' => (string) $r['descr'],
            'category' => $r['category'], 'ref_no' => $r['ref_no'], 'note' => $r['note'],
            'in' => $signed > 0 ? $signed : 0, 'out' => $signed < 0 ? -$signed : 0,
            'running' => $r['running'] === null ? null : (int) $r['running'],
        ];
    }

    /** Kategori yang dapat disarankan untuk arah tertentu (bawaan + yang pernah dipakai). @return string[] */
    public static function categories(string $direction): array
    {
        $list = self::CATEGORIES[$direction] ?? [];
        try {
            foreach (Database::fetchAll("SELECT DISTINCT category FROM account_mutations WHERE direction = ? AND category IS NOT NULL AND category <> '' ORDER BY category", [$direction]) as $r) {
                if (!in_array($r['category'], $list, true)) {
                    $list[] = (string) $r['category'];
                }
            }
        } catch (PDOException) {
        }
        return $list;
    }

    /** Kategori untuk filter (semua sumber yang tampil di buku besar). @return string[] */
    public static function filterCategories(): array
    {
        $list = ['Pembayaran santri', 'Penyesuaian saldo'];
        try {
            foreach (Database::fetchAll("SELECT DISTINCT category FROM account_mutations WHERE category IS NOT NULL AND category <> '' AND voided_at IS NULL ORDER BY category") as $r) {
                $list[] = (string) $r['category'];
            }
        } catch (PDOException) {
        }
        return $list;
    }

    /* ---------- CRUD mutasi manual ---------- */

    public static function find(int $id): ?array
    {
        $r = Database::fetchOne(
            'SELECT m.*, b.name AS account_name, u.name AS by_name FROM account_mutations m
               JOIN bank_accounts b ON b.id = m.account_id LEFT JOIN users u ON u.id = m.created_by WHERE m.id = ?',
            [$id]
        );
        return $r ? self::present($r) : null;
    }

    public static function lock(int $id): ?array
    {
        return Database::fetchOne('SELECT * FROM account_mutations WHERE id = ? FOR UPDATE', [$id]);
    }

    public static function findByKey(string $key): ?array
    {
        $r = Database::fetchOne('SELECT m.*, b.name AS account_name, NULL AS by_name FROM account_mutations m JOIN bank_accounts b ON b.id = m.account_id WHERE m.request_key = ?', [$key]);
        return $r ? self::present($r) : null;
    }

    /** Nomor bukti berikutnya (BM/BK-YYYYMM-NNN). Panggil di dalam transaksi. */
    public static function nextCode(string $direction, string $date): string
    {
        $prefix = $direction === 'in' ? 'BM' : 'BK';
        $ym = date('Ym', strtotime($date));
        Database::execute('INSERT INTO mutation_sequences (prefix, ym, last_no) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE last_no = last_no + 1', [$prefix, $ym]);
        $n = (int) Database::fetchValue('SELECT last_no FROM mutation_sequences WHERE prefix = ? AND ym = ?', [$prefix, $ym]);
        return sprintf('%s-%s-%03d', $prefix, $ym, $n);
    }

    public static function insert(array $d, int $userId): int
    {
        Database::execute(
            'INSERT INTO account_mutations (voucher_code, account_id, direction, mut_date, amount, category, party, description, ref_no, note, request_key, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$d['code'], $d['account_id'], $d['direction'], $d['date'], $d['amount'], $d['category'], $d['party'], $d['description'], $d['ref_no'], $d['note'], $d['request_key'], $userId]
        );
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d, int $userId): void
    {
        Database::execute(
            'UPDATE account_mutations SET account_id = ?, mut_date = ?, amount = ?, category = ?, party = ?, description = ?, ref_no = ?, note = ?, updated_by = ? WHERE id = ?',
            [$d['account_id'], $d['date'], $d['amount'], $d['category'], $d['party'], $d['description'], $d['ref_no'], $d['note'], $userId, $id]
        );
    }

    public static function void(int $id, int $userId, string $reason): void
    {
        Database::execute('UPDATE account_mutations SET voided_at = NOW(), voided_by = ?, void_reason = ? WHERE id = ?', [$userId, $reason, $id]);
    }

    private static function present(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'code' => (string) $r['voucher_code'], 'account_id' => (int) $r['account_id'], 'account_name' => (string) $r['account_name'],
            'direction' => (string) $r['direction'], 'date' => (string) $r['mut_date'], 'amount' => (int) $r['amount'],
            'category' => $r['category'], 'party' => $r['party'], 'description' => (string) $r['description'], 'ref_no' => $r['ref_no'], 'note' => $r['note'],
            'voided_at' => $r['voided_at'], 'void_reason' => $r['void_reason'], 'by' => $r['by_name'] ?? null,
        ];
    }
}
