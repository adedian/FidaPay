<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master jenjang pendidikan (TK, SD, ...). Aturan kelas tiap jenjang:
 *   kind "angka"  tingkat 1..N + rombel ("1A", "3B"); "grades" = jumlah tingkat (mis. "6"); "sections" = daftar rombel
 *                 yang sah ("A,B,C"). Kosong = rombel bebas (sampai 3 huruf).
 *   kind "label"  daftar nama kelas berurutan ("TK A,TK B"); "grades" = daftar dipisah koma
 * Setelah kelas terakhir, santri pindah ke jenjang "next_code" atau lulus (alumni) bila kosong.
 * Kode jenjang tidak pernah berubah setelah dibuat karena dirujuk santri, tabungan, dan pembayaran.
 * Dibaca sekali per request (cache statis).
 */
final class Level
{
    public const KINDS = [
        'angka' => 'Bernomor — kelas 1, 2, 3 … dengan rombel (mis. 4A, 5B)',
        'label' => 'Bernama — daftar nama kelas berurutan (mis. TK A, TK B)',
    ];
    public const MAX_GRADES = 12;
    public const MAX_SECTIONS = 12;

    /** Dipakai bila tabel belum ada (migrasi 005 belum dijalankan) agar seluruh aplikasi tetap berfungsi. */
    private const FALLBACK = [
        ['id' => 1, 'code' => 'TK', 'name' => 'Taman Kanak-kanak', 'kind' => 'label', 'grades' => 'TK A,TK B', 'next_code' => 'SD', 'print_name' => 'TK / KB', 'sort_order' => 10, 'is_active' => 1],
        ['id' => 2, 'code' => 'SD', 'name' => 'Sekolah Dasar',     'kind' => 'angka', 'grades' => '6',         'next_code' => null, 'print_name' => null,      'sort_order' => 20, 'is_active' => 1],
    ];

    /** @var array<string,array>|null */
    private static ?array $cache = null;
    /** Kolom "sections" ada? (false sebelum migrasi 006 dijalankan) */
    private static bool $hasSections = true;

    public static function flush(): void
    {
        self::$cache = null;
    }

    /** Semua jenjang (termasuk nonaktif), berurutan. @return array<string,array> kode => baris */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            $rows = Database::fetchAll('SELECT * FROM levels ORDER BY sort_order, code');
        } catch (PDOException) {
            $rows = self::FALLBACK;
        }
        $out = [];
        self::$hasSections = $rows === [] || array_key_exists('sections', $rows[0]);
        foreach ($rows as $r) {
            $kind   = $r['kind'] === 'label' ? 'label' : 'angka';
            $grades = (string) $r['grades'];
            $out[(string) $r['code']] = [
                'id'         => (int) $r['id'],
                'code'       => (string) $r['code'],
                'name'       => (string) $r['name'],
                'kind'       => $kind,
                'grades'     => $grades,
                'labels'     => $kind === 'label' ? self::splitLabels($grades) : [],
                'sections'   => $kind === 'angka' ? self::splitSections((string) ($r['sections'] ?? '')) : [],
                'count'      => $kind === 'angka' ? max(1, min(self::MAX_GRADES, (int) $grades)) : count(self::splitLabels($grades)),
                'next_code'  => $r['next_code'] === null || $r['next_code'] === '' ? null : (string) $r['next_code'],
                'print_name' => $r['print_name'] === null || $r['print_name'] === '' ? null : (string) $r['print_name'],
                'sort_order' => (int) $r['sort_order'],
                'is_active'  => (bool) $r['is_active'],
            ];
        }
        return self::$cache = $out;
    }

    /** @return string[] kode jenjang; $onlyActive membatasi pada yang aktif */
    public static function codes(bool $onlyActive = false): array
    {
        $src = $onlyActive ? array_filter(self::all(), static fn (array $l): bool => $l['is_active']) : self::all();
        return array_keys($src);
    }

    public static function find(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function findById(int $id): ?array
    {
        foreach (self::all() as $l) {
            if ($l['id'] === $id) {
                return $l;
            }
        }
        return null;
    }

    public static function exists(string $code): bool
    {
        return isset(self::all()[$code]);
    }

    public static function isActive(string $code): bool
    {
        return (self::all()[$code]['is_active'] ?? false) === true;
    }

    public static function name(string $code): string
    {
        return self::all()[$code]['name'] ?? $code;
    }

    /** Nama di judul cetak rekap: "TK / KB", bila kosong memakai kode ("SD"). */
    public static function printName(string $code): string
    {
        $l = self::all()[$code] ?? null;
        return $l === null ? $code : ($l['print_name'] ?? $l['code']);
    }

    /** Kelas bawaan sebagai saran: angka → "1A".."NA"; label → daftar nama. @return array<string,string[]> */
    public static function defaultClasses(): array
    {
        $out = [];
        foreach (self::all() as $code => $l) {
            $out[$code] = self::defaultFor($l);
        }
        return $out;
    }

    /** @return string[] */
    public static function defaultFor(array $l): array
    {
        if ($l['kind'] === 'label') {
            return $l['labels'];
        }
        $out = [];
        $sections = $l['sections'] !== [] ? $l['sections'] : ['A'];
        for ($i = 1; $i <= $l['count']; $i++) {
            foreach ($sections as $s) {
                $out[] = $i . $s;
            }
        }
        return $out;
    }

    /** Peta kosong kode → [] (untuk mengelompokkan kelas per jenjang). @return array<string,array> */
    public static function emptyMap(): array
    {
        return array_fill_keys(array_keys(self::all()), []);
    }

    /** Daftar ringkas untuk JavaScript/filter: [{code,name,active}] berurutan. */
    public static function listing(): array
    {
        return array_values(array_map(
            static fn (array $l): array => ['code' => $l['code'], 'name' => $l['name'], 'active' => $l['is_active']],
            self::all()
        ));
    }

    /** "TK A,tk b , TK A" → ["TK A","TK B"] (rapi, huruf besar, tanpa duplikat). @return string[] */
    public static function splitLabels(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $p) {
            $p = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $p)));
            if ($p !== '' && !in_array($p, $out, true)) {
                $out[] = $p;
            }
        }
        return $out;
    }

    /** "a, B ,b" → ["A","B"] (huruf besar A–Z, 1–3 huruf, tanpa duplikat; yang tidak sah dibuang). @return string[] */
    public static function splitSections(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $p) {
            $p = strtoupper(trim($p));
            if (preg_match('/^[A-Z]{1,3}$/', $p) && !in_array($p, $out, true)) {
                $out[] = $p;
            }
        }
        return $out;
    }

    /** Pemakaian tiap jenjang. @return array<string,array{students:int,active:int,tx:int,batches:int,next_from:string[]}> */
    public static function usage(): array
    {
        $out = [];
        foreach (self::all() as $code => $l) {
            $out[$code] = ['students' => 0, 'active' => 0, 'tx' => 0, 'batches' => 0, 'next_from' => []];
            foreach (self::all() as $o) {
                if ($o['next_code'] === $code) {
                    $out[$code]['next_from'][] = $o['code'];
                }
            }
        }
        foreach (Database::fetchAll("SELECT jenjang, COUNT(*) AS n, SUM(status = 'aktif') AS a FROM students WHERE deleted_at IS NULL GROUP BY jenjang") as $r) {
            if (isset($out[$r['jenjang']])) {
                $out[$r['jenjang']]['students'] = (int) $r['n'];
                $out[$r['jenjang']]['active']   = (int) $r['a'];
            }
        }
        foreach (Database::fetchAll('SELECT jenjang, COUNT(*) AS n FROM savings_transactions GROUP BY jenjang') as $r) {
            if (isset($out[$r['jenjang']])) {
                $out[$r['jenjang']]['tx'] = (int) $r['n'];
            }
        }
        foreach (Database::fetchAll('SELECT jenjang_asal AS j, COUNT(*) AS n FROM class_promotions GROUP BY jenjang_asal') as $r) {
            if (isset($out[$r['j']])) {
                $out[$r['j']]['batches'] = (int) $r['n'];
            }
        }
        return $out;
    }

    public static function insert(array $d): int
    {
        if (self::$hasSections) {
            Database::execute(
                'INSERT INTO levels (code, name, kind, grades, sections, next_code, print_name, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)',
                [$d['code'], $d['name'], $d['kind'], $d['grades'], $d['sections'], $d['next_code'], $d['print_name'], $d['sort_order']]
            );
        } else {
            Database::execute(
                'INSERT INTO levels (code, name, kind, grades, next_code, print_name, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
                [$d['code'], $d['name'], $d['kind'], $d['grades'], $d['next_code'], $d['print_name'], $d['sort_order']]
            );
        }
        self::flush();
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        if (self::$hasSections) {
            Database::execute(
                'UPDATE levels SET name = ?, kind = ?, grades = ?, sections = ?, next_code = ?, print_name = ?, sort_order = ?, is_active = ? WHERE id = ?',
                [$d['name'], $d['kind'], $d['grades'], $d['sections'], $d['next_code'], $d['print_name'], $d['sort_order'], $d['is_active'] ? 1 : 0, $id]
            );
        } else {
            Database::execute(
                'UPDATE levels SET name = ?, kind = ?, grades = ?, next_code = ?, print_name = ?, sort_order = ?, is_active = ? WHERE id = ?',
                [$d['name'], $d['kind'], $d['grades'], $d['next_code'], $d['print_name'], $d['sort_order'], $d['is_active'] ? 1 : 0, $id]
            );
        }
        self::flush();
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM levels WHERE id = ?', [$id]);
        self::flush();
    }

    public static function nextSort(): int
    {
        return (int) Database::fetchValue('SELECT COALESCE(MAX(sort_order), 0) FROM levels') + 10;
    }
}
