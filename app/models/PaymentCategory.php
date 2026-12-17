<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master kategori pembayaran. Tiga kategori bawaan (spp, antar_jemput, lainnya) selalu ada; Super Admin dapat menambah
 * kategori lain. "form_type" menentukan bentuk isian di form Pembayaran:
 *   spp          bulan + tahun (tanpa nama)             — SPP
 *   antar_jemput bulan + tahun + jenis layanan          — Antar Jemput
 *   lainnya      nama/jenis saja (tanpa periode)        — Lain-lain
 * Hasil dibaca sekali per request (cache statis); kode kategori tidak pernah berubah setelah dibuat.
 */
final class PaymentCategory
{
    public const TYPES = [
        'spp'          => 'Bulanan — bulan & tahun (seperti SPP)',
        'antar_jemput' => 'Bulanan + jenis — bulan, tahun & jenis layanan (seperti Antar Jemput)',
        'lainnya'      => 'Sekali bayar — nama pembayaran saja (seperti Lain-lain)',
    ];

    /** Dipakai bila tabel belum ada (migrasi 004 belum dijalankan) agar modul Pembayaran tetap berfungsi. */
    private const FALLBACK = [
        ['id' => 1, 'code' => 'spp',          'name' => 'SPP',          'form_type' => 'spp',          'hint' => 'Tagihan bulanan',    'sort_order' => 10],
        ['id' => 2, 'code' => 'antar_jemput', 'name' => 'Antar Jemput', 'form_type' => 'antar_jemput', 'hint' => 'Layanan transport',  'sort_order' => 20],
        ['id' => 3, 'code' => 'lainnya',      'name' => 'Lain-lain',    'form_type' => 'lainnya',      'hint' => 'Seragam, buku, dll.', 'sort_order' => 30],
    ];

    /** @var array<string,array>|null */
    private static ?array $cache = null;

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Semua kategori (termasuk nonaktif), berurutan. @return array<string,array> kode => baris */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::fetchAll('SELECT * FROM payment_categories ORDER BY sort_order, id');
        } catch (PDOException) {
            $rows = array_map(static fn (array $r): array => $r + ['default_amount' => null, 'is_system' => 1, 'is_active' => 1], self::FALLBACK);
        }
        $out = [];
        foreach ($rows as $r) {
            $out[$r['code']] = [
                'id'             => (int) $r['id'],
                'code'           => (string) $r['code'],
                'name'           => (string) $r['name'],
                'type'           => (string) $r['form_type'],
                'default_amount' => $r['default_amount'] === null ? null : (int) $r['default_amount'],
                'hint'           => $r['hint'],
                'sort_order'     => (int) $r['sort_order'],
                'is_system'      => (bool) $r['is_system'],
                'is_active'      => (bool) $r['is_active'],
            ];
        }
        return self::$cache = $out;
    }

    /** Hanya kategori aktif (untuk transaksi/tarif baru). @return array<string,array> */
    public static function active(): array
    {
        return array_filter(self::all(), static fn (array $c): bool => $c['is_active']);
    }

    public static function find(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function findById(int $id): ?array
    {
        foreach (self::all() as $c) {
            if ($c['id'] === $id) {
                return $c;
            }
        }
        return null;
    }

    public static function exists(string $code): bool
    {
        return isset(self::all()[$code]);
    }

    public static function name(string $code): string
    {
        return self::all()[$code]['name'] ?? $code;
    }

    /** Bentuk isian form untuk kategori; kode tak dikenal diperlakukan seperti Lain-lain. */
    public static function type(string $code): string
    {
        return self::all()[$code]['type'] ?? 'lainnya';
    }

    /** @return array<string,string> kode => nama, untuk pilihan di form (aktif saja) atau filter (semua) */
    public static function names(bool $onlyActive): array
    {
        $src = $onlyActive ? self::active() : self::all();
        return array_map(static fn (array $c): string => $c['name'], $src);
    }

    /**
     * Metadata untuk JavaScript: kode => {name, type, hint, default_amount, active, presets[]}.
     * Berisi SEMUA kategori (nonaktif tetap perlu label untuk riwayat); klien menyaring yang aktif lewat flag "active".
     */
    public static function meta(): array
    {
        $presets = PaymentPreset::activeGrouped();
        $out = [];
        foreach (self::all() as $code => $c) {
            $out[$code] = [
                'code'           => $code,
                'name'           => $c['name'],
                'type'           => $c['type'],
                'hint'           => $c['hint'],
                'default_amount' => $c['default_amount'],
                'active'         => $c['is_active'],
                'presets'        => $presets[$code] ?? [],
            ];
        }
        return $out;
    }

    /** Pemakaian tiap kategori: komponen tagihan aktif & santri bertarif. @return array<string,array{items:int,ever:int,fees:int}> */
    public static function usage(): array
    {
        $out = [];
        foreach (array_keys(self::all()) as $code) {
            $out[$code] = ['items' => 0, 'ever' => 0, 'fees' => 0];
        }
        foreach (Database::fetchAll('SELECT category, COUNT(*) AS n FROM payment_items WHERE deleted_at IS NULL GROUP BY category') as $r) {
            if (isset($out[$r['category']])) {
                $out[$r['category']]['items'] = (int) $r['n'];
            }
        }
        // pernah dipakai (termasuk transaksi yang sudah dihapus) menentukan boleh-tidaknya kategori dihapus permanen
        foreach (Database::fetchAll('SELECT category, COUNT(*) AS n FROM payment_items GROUP BY category') as $r) {
            if (isset($out[$r['category']])) {
                $out[$r['category']]['ever'] = (int) $r['n'];
            }
        }
        foreach (Database::fetchAll(
            "SELECT f.category_code AS c, COUNT(*) AS n FROM student_fees f JOIN students s ON s.id = f.student_id AND s.deleted_at IS NULL GROUP BY f.category_code"
        ) as $r) {
            if (isset($out[$r['c']])) {
                $out[$r['c']]['fees'] = (int) $r['n'];
            }
        }
        return $out;
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO payment_categories (code, name, form_type, default_amount, hint, sort_order, is_system, is_active) VALUES (?, ?, ?, ?, ?, ?, 0, 1)',
            [$d['code'], $d['name'], $d['type'], $d['default_amount'], $d['hint'], $d['sort_order']]
        );
        self::flush();
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE payment_categories SET name = ?, default_amount = ?, hint = ?, sort_order = ? WHERE id = ?',
            [$d['name'], $d['default_amount'], $d['hint'], $d['sort_order'], $id]
        );
        self::flush();
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::execute('UPDATE payment_categories SET is_active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
        self::flush();
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM payment_categories WHERE id = ? AND is_system = 0', [$id]);
        self::flush();
    }

    public static function nextSort(): int
    {
        return (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) FROM payment_categories') + 10;
    }
}
