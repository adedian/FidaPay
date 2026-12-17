<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master jenis/nama item pembayaran (mis. "Antar saja", "Biaya kegiatan") beserta nominal baku opsional.
 * Menjadi saran isian di form Pembayaran; teks bebas tetap diperbolehkan, jadi menghapus preset tidak mengubah transaksi lama.
 */
final class PaymentPreset
{
    private static function present(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'category_code' => (string) $r['category_code'],
            'name'          => (string) $r['name'],
            'amount'        => $r['amount'] === null ? null : (int) $r['amount'],
            'sort_order'    => (int) $r['sort_order'],
            'is_active'     => (bool) $r['is_active'],
        ];
    }

    /** Preset aktif per kategori untuk form: kode => [{name, amount}]. */
    public static function activeGrouped(): array
    {
        try {
            $rows = Database::fetchAll('SELECT category_code, name, amount FROM payment_presets WHERE is_active = 1 ORDER BY sort_order, name');
        } catch (PDOException) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[$r['category_code']][] = ['name' => (string) $r['name'], 'amount' => $r['amount'] === null ? null : (int) $r['amount']];
        }
        return $out;
    }

    /** Semua preset (aktif & nonaktif) untuk halaman Master Data. */
    public static function all(): array
    {
        return array_map([self::class, 'present'], Database::fetchAll('SELECT * FROM payment_presets ORDER BY category_code, sort_order, name'));
    }

    public static function find(int $id): ?array
    {
        $r = Database::fetchOne('SELECT * FROM payment_presets WHERE id = ?', [$id]);
        return $r ? self::present($r) : null;
    }

    public static function nameExists(string $code, string $name, int $exceptId = 0): bool
    {
        return (bool) Database::fetchValue('SELECT 1 FROM payment_presets WHERE category_code = ? AND name = ? AND id <> ? LIMIT 1', [$code, $name, $exceptId]);
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO payment_presets (category_code, name, amount, sort_order, is_active) VALUES (?, ?, ?, ?, ?)',
            [$d['category_code'], $d['name'], $d['amount'], $d['sort_order'], $d['is_active'] ? 1 : 0]
        );
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE payment_presets SET name = ?, amount = ?, sort_order = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['amount'], $d['sort_order'], $d['is_active'] ? 1 : 0, $id]
        );
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM payment_presets WHERE id = ?', [$id]);
    }

    public static function nextSort(string $code): int
    {
        return (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) FROM payment_presets WHERE category_code = ?', [$code]) + 10;
    }
}
