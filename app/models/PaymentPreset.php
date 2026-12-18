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
            'note'          => isset($r['note']) && $r['note'] !== '' ? (string) $r['note'] : null,
            'sort_order'    => (int) $r['sort_order'],
            'is_active'     => (bool) $r['is_active'],
        ];
    }

    /** Preset aktif per kategori untuk form: kode => [{name, amount}]. */
    public static function activeGrouped(): array
    {
        try {
            $rows = Database::fetchAll('SELECT category_code, name, amount FROM payment_presets WHERE is_active = 1 ORDER BY sort_order, name, id');
        } catch (PDOException) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[$r['category_code']][] = ['name' => (string) $r['name'], 'amount' => $r['amount'] === null ? null : (int) $r['amount']];
        }
        return $out;
    }

    /**
     * Semua preset (aktif & nonaktif) untuk halaman Master Data, lengkap dengan pemakaiannya:
     * items = tagihan aktif yang memakai jenis ini, ever = termasuk tagihan yang sudah dihapus (riwayat), fees = tarif santri.
     */
    public static function all(): array
    {
        $rows  = Database::fetchAll('SELECT * FROM payment_presets ORDER BY category_code, sort_order, name, id');
        $usage = self::usage();
        return array_map(static function (array $r) use ($usage): array {
            $p = self::present($r);
            $u = $usage[$p['id']] ?? ['items' => 0, 'ever' => 0, 'fees' => 0];
            return $p + ['items' => $u['items'], 'ever' => $u['ever'], 'fees' => $u['fees'], 'can_delete' => $u['ever'] === 0];
        }, $rows);
    }

    /** Pemakaian tiap jenis (dicocokkan lewat kategori + nama). @return array<int,array{items:int,ever:int,fees:int}> id preset => hitungan */
    public static function usage(): array
    {
        $out = [];
        try {
            $rows = Database::fetchAll(
                'SELECT p.id,
                        (SELECT COUNT(*) FROM payment_items i WHERE i.category = p.category_code AND i.description = p.name AND i.deleted_at IS NULL) AS items,
                        (SELECT COUNT(*) FROM payment_items i WHERE i.category = p.category_code AND i.description = p.name) AS ever,
                        (SELECT COUNT(*) FROM student_fees f JOIN students s ON s.id = f.student_id AND s.deleted_at IS NULL
                          WHERE f.category_code = p.category_code AND f.description = p.name) AS fees
                   FROM payment_presets p'
            );
        } catch (PDOException) {
            return [];
        }
        foreach ($rows as $r) {
            $out[(int) $r['id']] = ['items' => (int) $r['items'], 'ever' => (int) $r['ever'], 'fees' => (int) $r['fees']];
        }
        return $out;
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
            'INSERT INTO payment_presets (category_code, name, amount, note, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?)',
            [$d['category_code'], $d['name'], $d['amount'], $d['note'] ?? null, $d['sort_order'], $d['is_active'] ? 1 : 0]
        );
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE payment_presets SET name = ?, amount = ?, note = ?, sort_order = ?, is_active = ? WHERE id = ?',
            [$d['name'], $d['amount'], $d['note'] ?? null, $d['sort_order'], $d['is_active'] ? 1 : 0, $id]
        );
    }

    /** Ubah nominal saja (Tarif Massal). Panggil di dalam transaksi DB. */
    public static function setAmount(int $id, ?int $amount): void
    {
        Database::execute('UPDATE payment_presets SET amount = ? WHERE id = ?', [$amount, $id]);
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
