<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master Kas & Rekening: daftar sumber dana (tipe kas atau bank) yang dipilih pada Pembayaran.
 * Saldo = saldo awal + pembayaran santri (belum dibatalkan) + pemasukan − pengeluaran manual + penyesuaian saldo.
 * Pemasukan lain/pengeluaran manual dan daftar transaksinya ada di menu Pembayaran (App\Models\Mutation).
 */
final class BankAccount
{
    /** Tabel sudah dimigrasi (008)? */
    public static function ready(): bool
    {
        try {
            Database::fetchValue('SELECT 1 FROM bank_accounts LIMIT 1');
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /** Migrasi 014 (saldo awal + mutasi manual) sudah dijalankan? Bila belum, saldo tetap dihitung seperti sebelumnya. */
    private static function hasMutations(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = Mutation::ready();
        }
        return $has;
    }

    /** Subquery saldo awal + mutasi manual (migrasi 014); 0 bila belum dimigrasi. */
    private static function mutSql(): string
    {
        return self::hasMutations()
            ? 'b.opening_balance AS opening_balance, b.opening_date AS opening_date,
                    (SELECT COALESCE(SUM(CASE WHEN m.direction = \'in\' THEN m.amount ELSE -m.amount END), 0) FROM account_mutations m WHERE m.account_id = b.id AND m.voided_at IS NULL) AS mut_net,
                    (SELECT COUNT(*) FROM account_mutations m WHERE m.account_id = b.id) AS mut_count'
            : '0 AS opening_balance, NULL AS opening_date, 0 AS mut_net, 0 AS mut_count';
    }

    /** Subquery penyesuaian saldo; bila migrasi 012 belum dijalankan, nilainya 0 (aplikasi tetap jalan). */
    private static function adjSql(): string
    {
        static $has = null;
        if ($has === null) {
            try {
                Database::fetchValue('SELECT 1 FROM account_adjustments LIMIT 1');
                $has = true;
            } catch (PDOException) {
                $has = false;
            }
        }
        return $has
            ? '(SELECT COALESCE(SUM(a.amount), 0) FROM account_adjustments a WHERE a.account_id = b.id) AS adj_total,
                    (SELECT COUNT(*) FROM account_adjustments a WHERE a.account_id = b.id) AS adj_count'
            : '0 AS adj_total, 0 AS adj_count';
    }

    /** Riwayat penyesuaian saldo satu kas/rekening (terbaru dulu). @return array<int,array> */
    public static function adjustments(int $id, int $limit = 50): array
    {
        try {
            $rows = Database::fetchAll(
                'SELECT a.id, a.amount, a.kind, a.adj_date, a.note, a.created_at, u.name AS by_name
                   FROM account_adjustments a LEFT JOIN users u ON u.id = a.created_by
                  WHERE a.account_id = ? ORDER BY a.adj_date DESC, a.id DESC LIMIT ' . max(1, $limit),
                [$id]
            );
        } catch (PDOException) {
            return [];
        }
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'amount' => (int) $r['amount'], 'kind' => (string) $r['kind'], 'date' => (string) $r['adj_date'],
            'note' => $r['note'], 'by' => $r['by_name'], 'at' => (string) $r['created_at'],
        ], $rows);
    }

    public static function insertAdjustment(int $accountId, int $amount, string $kind, string $date, ?string $note, ?int $userId): int
    {
        Database::execute(
            'INSERT INTO account_adjustments (account_id, amount, kind, adj_date, note, created_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$accountId, $amount, $kind, $date, $note, $userId]
        );
        return Database::lastInsertId();
    }

    /** Saldo saat ini dengan kunci baris (dipakai di dalam transaksi). */
    public static function balanceLocked(int $id): ?int
    {
        $row = Database::fetchOne('SELECT id FROM bank_accounts WHERE id = ? FOR UPDATE', [$id]);
        if ($row === null) {
            return null;
        }
        $rec = (int) Database::fetchValue('SELECT COALESCE(SUM(total_amount), 0) FROM payment_receipts WHERE bank_account_id = ? AND voided_at IS NULL', [$id]);
        $adj = (int) Database::fetchValue('SELECT COALESCE(SUM(amount), 0) FROM account_adjustments WHERE account_id = ?', [$id]);
        $open = 0;
        $mut = 0;
        if (self::hasMutations()) {
            $open = (int) Database::fetchValue('SELECT opening_balance FROM bank_accounts WHERE id = ?', [$id]);
            $mut = (int) Database::fetchValue("SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) FROM account_mutations WHERE account_id = ? AND voided_at IS NULL", [$id]);
        }
        return $open + $rec + $adj + $mut;
    }

    /** Semua rekening + jumlah pembayaran aktif yang memakainya. @return array<int,array> */
    public static function all(): array
    {
        $rows = Database::fetchAll(
            'SELECT b.*, (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id AND r.voided_at IS NULL) AS used,
                    (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id) AS used_ever,
                    (SELECT COALESCE(SUM(r.total_amount), 0) FROM payment_receipts r WHERE r.bank_account_id = b.id AND r.voided_at IS NULL) AS rec_total,
                    ' . self::adjSql() . ', ' . self::mutSql() . '
               FROM bank_accounts b ORDER BY b.is_active DESC, b.account_type = \'bank\', b.name'
        );
        return array_map([self::class, 'present'], $rows);
    }

    /** Rekening aktif untuk pilihan di form. @return array<int,array> */
    public static function active(): array
    {
        return array_values(array_filter(self::all(), static fn (array $b): bool => $b['is_active']));
    }

    /** Semua rekening ringkas (id, label) — untuk filter riwayat; rekening nonaktif tetap ada agar riwayat bisa difilter. */
    public static function options(): array
    {
        return array_map(static fn (array $b): array => ['id' => $b['id'], 'label' => $b['label'], 'type' => $b['type'], 'is_active' => $b['is_active']], self::all());
    }

    public static function find(int $id): ?array
    {
        $row = Database::fetchOne(
            'SELECT b.*, (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id AND r.voided_at IS NULL) AS used,
                    (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id) AS used_ever,
                    (SELECT COALESCE(SUM(r.total_amount), 0) FROM payment_receipts r WHERE r.bank_account_id = b.id AND r.voided_at IS NULL) AS rec_total,
                    ' . self::adjSql() . ', ' . self::mutSql() . '
               FROM bank_accounts b WHERE b.id = ?',
            [$id]
        );
        return $row ? self::present($row) : null;
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO bank_accounts (name, account_type, bank_name, account_number, account_holder, is_active) VALUES (?, ?, ?, ?, ?, ?)',
            [$d['name'], $d['type'], $d['bank_name'], $d['account_number'], $d['account_holder'], $d['is_active'] ? 1 : 0]
        );
        $id = Database::lastInsertId();
        if (self::hasMutations() && array_key_exists('opening_balance', $d)) {
            self::setOpening($id, (int) $d['opening_balance'], $d['opening_date'] ?? null);
        }
        return $id;
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE bank_accounts SET name = ?, account_type = ?, bank_name = ?, account_number = ?, account_holder = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['type'], $d['bank_name'], $d['account_number'], $d['account_holder'], $d['is_active'] ? 1 : 0, $id]
        );
        if (self::hasMutations() && array_key_exists('opening_balance', $d)) {
            self::setOpening($id, (int) $d['opening_balance'], $d['opening_date'] ?? null);
        }
    }

    public static function setOpening(int $id, int $amount, ?string $date): void
    {
        Database::execute('UPDATE bank_accounts SET opening_balance = ?, opening_date = ? WHERE id = ?', [$amount, $date, $id]);
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM bank_accounts WHERE id = ?', [$id]);
    }

    public static function nameTaken(string $name, int $exceptId = 0): bool
    {
        return Database::fetchValue('SELECT 1 FROM bank_accounts WHERE name = ? AND id <> ? LIMIT 1', [$name, $exceptId]) !== null;
    }

    private static function present(array $r): array
    {
        $parts = array_filter([(string) $r['bank_name'], (string) $r['account_number']], static fn (string $v): bool => $v !== '');
        return [
            'id'             => (int) $r['id'],
            'name'           => (string) $r['name'],
            'type'           => ($r['account_type'] ?? 'bank') === 'kas' ? 'kas' : 'bank',
            'bank_name'      => $r['bank_name'],
            'account_number' => $r['account_number'],
            'account_holder' => $r['account_holder'],
            'is_active'      => (bool) $r['is_active'],
            'used'           => (int) $r['used'],
            'used_ever'      => (int) $r['used_ever'],
            'adj_count'      => (int) ($r['adj_count'] ?? 0),
            'opening'        => (int) ($r['opening_balance'] ?? 0),
            'opening_date'   => $r['opening_date'] ?? null,
            'mut_count'      => (int) ($r['mut_count'] ?? 0),
            'saldo'          => (int) ($r['opening_balance'] ?? 0) + (int) ($r['rec_total'] ?? 0) + (int) ($r['adj_total'] ?? 0) + (int) ($r['mut_net'] ?? 0),
            // label di dropdown: nama + (bank no. rekening)
            'label'          => (string) $r['name'] . ($parts && ($r['account_type'] ?? 'bank') !== 'kas' ? ' — ' . implode(' ', $parts) : ''),
        ];
    }
}
