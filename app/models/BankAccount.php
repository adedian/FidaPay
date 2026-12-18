<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master Kas & Rekening: daftar sumber dana (tipe kas atau bank) yang dipilih pada Pembayaran.
 * Hanya informasi pencatatan — tidak punya saldo dan tidak pernah membuat mutasi/Cashflow.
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

    /** Semua rekening + jumlah pembayaran aktif yang memakainya. @return array<int,array> */
    public static function all(): array
    {
        $rows = Database::fetchAll(
            'SELECT b.*, (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id AND r.voided_at IS NULL) AS used,
                    (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id) AS used_ever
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
                    (SELECT COUNT(*) FROM payment_receipts r WHERE r.bank_account_id = b.id) AS used_ever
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
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE bank_accounts SET name = ?, account_type = ?, bank_name = ?, account_number = ?, account_holder = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['type'], $d['bank_name'], $d['account_number'], $d['account_holder'], $d['is_active'] ? 1 : 0, $id]
        );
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
            // label di dropdown: nama + (bank no. rekening)
            'label'          => (string) $r['name'] . ($parts && ($r['account_type'] ?? 'bank') !== 'kas' ? ' — ' . implode(' ', $parts) : ''),
        ];
    }
}
