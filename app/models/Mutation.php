<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Daftar transaksi menu Pembayaran (konsep "Mutasi Bank" di Cashflow MRB): satu buku besar per kas/rekening, disusun dari tiga sumber:
 *   pay = pembayaran santri (masuk, otomatis dari payment_receipts) · mut = pemasukan lain / pengeluaran (account_mutations)
 *   adj = penyesuaian saldo (account_adjustments, menu "Atur Saldo" di Master Data).
 * Saldo = saldo awal + Σ(signed). Yang dibatalkan (voided) tampil hanya bila diminta dan tidak pernah dihitung. Semua rupiah bilangan bulat.
 * Jenis transaksi (type): pay = Pembayaran Santri · in = Pemasukan Lain · out = Pengeluaran · adj = Penyesuaian Saldo.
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

    /** Jenis transaksi untuk filter & tampilan. */
    public const TYPES = ['pay' => 'Pembayaran Santri', 'in' => 'Pemasukan Lain', 'out' => 'Pengeluaran', 'adj' => 'Penyesuaian Saldo'];

    /** Gabungan tiga sumber: satu baris = satu transaksi bertanda (signed + = masuk, − = keluar); voided = dibatalkan. */
    private static function unionSql(): string
    {
        return "SELECT 'pay' AS src, r.id AS ref_id, r.bank_account_id AS account_id, r.receipt_date AS d, r.created_at AS ts, 1 AS ord,
                       r.receipt_code AS code, s.name AS party,
                       '' AS descr, NULL AS category, NULL AS ref_no, r.notes AS note, CAST(r.total_amount AS SIGNED) AS signed,
                       CASE WHEN r.voided_at IS NULL THEN 0 ELSE 1 END AS voided, r.void_reason AS void_reason,
                       r.student_id AS student_id,
                       CONCAT_WS(' ', s.nis, s.student_code, r.jenjang, r.kelas) AS extra
                  FROM payment_receipts r JOIN students s ON s.id = r.student_id
                 WHERE r.deleted_at IS NULL
                UNION ALL
                SELECT 'mut', m.id, m.account_id, m.mut_date, m.created_at, 2, m.voucher_code, m.party, m.description, m.category, m.ref_no, m.note,
                       CASE WHEN m.direction = 'in' THEN CAST(m.amount AS SIGNED) ELSE -CAST(m.amount AS SIGNED) END,
                       CASE WHEN m.voided_at IS NULL THEN 0 ELSE 1 END, m.void_reason, NULL, NULL
                  FROM account_mutations m
                UNION ALL
                SELECT 'adj', a.id, a.account_id, a.adj_date, a.created_at, 3, NULL, NULL,
                       CASE WHEN a.note IS NULL OR a.note = '' THEN 'Penyesuaian saldo' ELSE CONCAT('Penyesuaian saldo — ', a.note) END,
                       'Penyesuaian saldo', NULL, NULL, a.amount, 0, NULL, NULL, NULL
                  FROM account_adjustments a";
    }

    /** Buku besar + saldo berjalan per kas/rekening (saldo awal + kumulatif). */
    private static function ledgerSql(): string
    {
        return "SELECT x.*, b.name AS account_name, b.account_type,
                       CASE WHEN b.id IS NULL THEN NULL
                            ELSE b.opening_balance + SUM(CASE WHEN x.voided = 0 THEN x.signed ELSE 0 END) OVER (PARTITION BY x.account_id ORDER BY x.d, x.ts, x.ord, x.ref_id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW)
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
        // status: aktif (default) = hanya yang dihitung ke saldo; batal = hanya yang dibatalkan; semua = keduanya
        $status = (string) ($f['status'] ?? 'aktif');
        if ($status === 'batal') {
            $w[] = 't.voided = 1';
        } elseif ($status !== 'semua') {
            $w[] = 't.voided = 0';
        }
        if (($f['account'] ?? 0) > 0) {
            $w[] = 't.account_id = ?';
            $p[] = (int) $f['account'];
        }
        if (($f['student_id'] ?? 0) > 0) {
            $w[] = 't.student_id = ?';
            $p[] = (int) $f['student_id'];
        }
        switch ($f['type'] ?? '') {
            case 'pay': $w[] = "t.src = 'pay'"; break;
            case 'in':  $w[] = "t.src = 'mut' AND t.signed > 0"; break;
            case 'out': $w[] = "t.src = 'mut' AND t.signed < 0"; break;
            case 'adj': $w[] = "t.src = 'adj'"; break;
        }
        $cat = (string) ($f['category'] ?? '');
        if (str_starts_with($cat, 't:')) {          // kategori tagihan (kode): pembayaran santri yang melunasi tagihan berkategori itu
            $w[] = "(t.src = 'pay' AND EXISTS (SELECT 1 FROM payment_installments cn JOIN payment_items ci ON ci.id = cn.item_id WHERE cn.receipt_id = t.ref_id AND ci.category = ?))";
            $p[] = substr($cat, 2);
        } elseif (str_starts_with($cat, 'm:')) {    // kategori pemasukan lain / pengeluaran / penyesuaian (teks)
            $w[] = "(t.src <> 'pay' AND t.category = ?)";
            $p[] = substr($cat, 2);
        }
        if (($f['code'] ?? '') !== '') {
            $w[] = 't.code LIKE ?';
            $p[] = '%' . Student::like((string) $f['code']) . '%';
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
            $w[] = "(t.descr LIKE ? OR t.party LIKE ? OR t.code LIKE ? OR t.ref_no LIKE ? OR t.note LIKE ? OR t.account_name LIKE ? OR t.extra LIKE ?
                     OR (t.src = 'pay' AND EXISTS (SELECT 1 FROM payment_installments qn JOIN payment_items qi ON qi.id = qn.item_id
                                                    WHERE qn.receipt_id = t.ref_id AND (qi.category LIKE ? OR qi.description LIKE ?))))";
            array_push($p, $l, $l, $l, $l, $l, $l, $l, $l, $l);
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
        $tot = Database::fetchOne("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN t.voided = 0 THEN GREATEST(t.signed, 0) ELSE 0 END), 0) AS sin,
                                          COALESCE(SUM(CASE WHEN t.voided = 0 THEN -LEAST(t.signed, 0) ELSE 0 END), 0) AS sout FROM {$base} WHERE {$where}", $p) ?: [];
        $dir = $asc ? 'ASC' : 'DESC';
        $limit = $perPage > 0 ? ' LIMIT ' . $perPage . ' OFFSET ' . max(0, ($page - 1) * $perPage) : '';
        $rows = Database::fetchAll(
            "SELECT t.* FROM {$base} WHERE {$where} ORDER BY t.d {$dir}, t.ts {$dir}, t.ord {$dir}, t.ref_id {$dir}{$limit}",
            $p
        );
        return [
            'rows'    => self::withReceiptDetails(array_map([self::class, 'presentRow'], $rows)),
            'total'   => (int) ($tot['n'] ?? 0),
            'sum_in'  => (int) ($tot['sin'] ?? 0),
            'sum_out' => (int) ($tot['sout'] ?? 0),
        ];
    }

    /**
     * Pembayaran santri: uraian & kategori diambil dari detail tagihan yang benar-benar dibayar pada transaksi itu
     * (SPP Desember 2026; Antar Jemput Desember 2026; …), bukan teks umum. Satu kueri untuk seluruh halaman.
     */
    private static function withReceiptDetails(array $rows): array
    {
        $ids = [];
        foreach ($rows as $r) {
            if ($r['src'] === 'pay') {
                $ids[] = $r['ref_id'];
            }
        }
        if (!$ids) {
            return $rows;
        }
        $det = [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (Database::fetchAll(
            "SELECT n.receipt_id, n.amount, it.category, it.period_month, it.period_year, it.description
               FROM payment_installments n JOIN payment_items it ON it.id = n.item_id
              WHERE n.receipt_id IN ({$in}) ORDER BY n.receipt_id, n.id",
            $ids
        ) as $d) {
            $det[(int) $d['receipt_id']][] = $d;
        }
        foreach ($rows as &$r) {
            if ($r['src'] !== 'pay') {
                continue;
            }
            $uraian = [];
            $cats = [];
            foreach ($det[$r['ref_id']] ?? [] as $d) {
                $uraian[] = Invoice::uraian((string) $d['category'], $d['period_month'] === null ? null : (int) $d['period_month'], $d['period_year'] === null ? null : (int) $d['period_year'], $d['description']);
                $cats[PaymentCategory::name((string) $d['category'])] = true;
            }
            $r['description'] = $uraian ? implode('; ', $uraian) : 'Pembayaran santri';
            $r['lines'] = count($uraian);
            $r['category'] = $cats ? implode(', ', array_keys($cats)) : 'Pembayaran Santri';
        }
        unset($r);
        return $rows;
    }

    /** Saldo awal periode: saldo awal kas/rekening + seluruh mutasi aktif sebelum tanggal "dari". */
    public static function openingFor(int $account, string $from): int
    {
        $open = (int) Database::fetchValue(
            'SELECT COALESCE(SUM(opening_balance), 0) FROM bank_accounts' . ($account > 0 ? ' WHERE id = ?' : ''),
            $account > 0 ? [$account] : []
        );
        if ($from === '') {
            return $open;
        }
        $sql = 'SELECT COALESCE(SUM(u.signed), 0) FROM (' . self::unionSql() . ') u WHERE u.voided = 0 AND u.d < ?' . ($account > 0 ? ' AND u.account_id = ?' : '');
        return $open + (int) Database::fetchValue($sql, $account > 0 ? [$from, $account] : [$from]);
    }

    private static function presentRow(array $r): array
    {
        $signed = (int) $r['signed'];
        $type = $r['src'] === 'pay' ? 'pay' : ($r['src'] === 'adj' ? 'adj' : ($signed > 0 ? 'in' : 'out'));
        return [
            'src' => (string) $r['src'], 'ref_id' => (int) $r['ref_id'], 'type' => $type, 'type_label' => self::TYPES[$type],
            'account_id' => $r['account_id'] === null ? null : (int) $r['account_id'],
            'account_name' => $r['account_name'] ?? null, 'account_type' => $r['account_type'] ?? null,
            'date' => (string) $r['d'], 'code' => $r['code'], 'party' => $r['party'], 'description' => (string) $r['descr'],
            'category' => $r['category'], 'ref_no' => $r['ref_no'], 'note' => $r['note'],
            'student_id' => $r['student_id'] === null ? null : (int) $r['student_id'],
            'voided' => (int) $r['voided'] === 1, 'void_reason' => $r['void_reason'],
            'in' => $signed > 0 ? $signed : 0, 'out' => $signed < 0 ? -$signed : 0,
            'running' => ($r['running'] === null || (int) $r['voided'] === 1) ? null : (int) $r['running'],
        ];
    }

    /** Kategori pemasukan lain / pengeluaran yang dapat disarankan (bawaan + yang pernah dipakai). @return string[] */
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

    /**
     * Pilihan filter Kategori: kategori tagihan (Master Data) + kategori pemasukan lain/pengeluaran yang pernah dipakai.
     * @return array<int,array{value:string,label:string,group:string}>
     */
    public static function filterCategories(): array
    {
        $list = [];
        foreach (PaymentCategory::all() as $c) {
            $list[] = ['value' => 't:' . $c['code'], 'label' => $c['name'], 'group' => 'Pembayaran santri'];
        }
        $seen = ['Penyesuaian saldo' => true];
        try {
            foreach (Database::fetchAll("SELECT DISTINCT category FROM account_mutations WHERE category IS NOT NULL AND category <> '' ORDER BY category") as $r) {
                $seen[(string) $r['category']] = true;
            }
        } catch (PDOException) {
        }
        foreach (array_keys($seen) as $name) {
            $list[] = ['value' => 'm:' . $name, 'label' => (string) $name, 'group' => 'Pemasukan lain / pengeluaran'];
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
            'voided_at' => $r['voided_at'], 'void_reason' => $r['void_reason'], 'by' => $r['by_name'] ?? null, 'created_at' => $r['created_at'] ?? null,
        ];
    }
}
