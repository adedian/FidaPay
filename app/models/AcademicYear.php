<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master tahun ajaran ("2025/2026"). Satu tahun ajaran berstatus aktif (sedang berjalan); daftar ini dipakai pada
 * Kenaikan Kelas dan sebagai acuan tahun ajaran di seluruh aplikasi. Label tidak berubah setelah dibuat.
 */
final class AcademicYear
{
    /** @var array<string,array>|null */
    private static ?array $cache = null;
    private static ?bool $available = null;

    public static function flush(): void
    {
        self::$cache = null;
        self::$available = null;
    }

    /** Apakah tabel master tersedia (migrasi 005 sudah dijalankan). */
    public static function available(): bool
    {
        if (self::$available === null) {
            self::all();
        }
        return self::$available;
    }

    /** Semua tahun ajaran, terbaru dulu. @return array<string,array> label => baris */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        self::$available = true;
        try {
            $rows = Database::fetchAll('SELECT * FROM academic_years ORDER BY start_year DESC');
        } catch (PDOException) {
            $rows = [];
            self::$available = false;
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['label']] = [
                'id'         => (int) $r['id'],
                'label'      => (string) $r['label'],
                'start_year' => (int) $r['start_year'],
                'start_date' => $r['start_date'],
                'end_date'   => $r['end_date'],
                'is_active'  => (bool) $r['is_active'],
            ];
        }
        return self::$cache = $out;
    }

    public static function find(string $label): ?array
    {
        return self::all()[$label] ?? null;
    }

    public static function findById(int $id): ?array
    {
        foreach (self::all() as $y) {
            if ($y['id'] === $id) {
                return $y;
            }
        }
        return null;
    }

    public static function exists(string $label): bool
    {
        return isset(self::all()[$label]);
    }

    /** Tahun ajaran aktif, atau null bila belum ada yang ditandai. */
    public static function active(): ?array
    {
        foreach (self::all() as $y) {
            if ($y['is_active']) {
                return $y;
            }
        }
        return null;
    }

    public static function activeLabel(): ?string
    {
        return self::active()['label'] ?? null;
    }

    /** Pemakaian tiap tahun ajaran. @return array<string,array{batches:int,history:int,alumni:int}> */
    public static function usage(): array
    {
        $out = [];
        foreach (self::all() as $label => $y) {
            $out[$label] = ['batches' => 0, 'history' => 0, 'alumni' => 0];
        }
        $q = [
            'batches' => 'SELECT from_year AS y, COUNT(*) AS n FROM class_promotions GROUP BY from_year UNION ALL SELECT to_year, COUNT(*) FROM class_promotions GROUP BY to_year',
            'history' => 'SELECT academic_year AS y, COUNT(*) AS n FROM student_class_history GROUP BY academic_year UNION ALL SELECT from_year, COUNT(*) FROM student_class_history GROUP BY from_year',
            'alumni'  => 'SELECT graduation_academic_year AS y, COUNT(*) AS n FROM students WHERE graduation_academic_year IS NOT NULL GROUP BY graduation_academic_year',
        ];
        foreach ($q as $key => $sql) {
            foreach (Database::fetchAll($sql) as $r) {
                if (isset($out[$r['y']])) {
                    $out[$r['y']][$key] += (int) $r['n'];
                }
            }
        }
        return $out;
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO academic_years (label, start_year, start_date, end_date, is_active) VALUES (?, ?, ?, ?, 0)',
            [$d['label'], $d['start_year'], $d['start_date'], $d['end_date']]
        );
        self::flush();
        return Database::lastInsertId();
    }

    /** Daftarkan bila belum ada (dipakai proses kenaikan kelas untuk tahun ajaran tujuan). */
    public static function ensure(string $label, int $startYear): void
    {
        Database::execute(
            'INSERT IGNORE INTO academic_years (label, start_year, start_date, end_date, is_active) VALUES (?, ?, ?, ?, 0)',
            [$label, $startYear, $startYear . '-07-01', ($startYear + 1) . '-06-30']
        );
        self::flush();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute('UPDATE academic_years SET start_date = ?, end_date = ? WHERE id = ?', [$d['start_date'], $d['end_date'], $id]);
        self::flush();
    }

    /** Jadikan satu tahun ajaran aktif (yang lain otomatis tidak aktif). */
    public static function activate(int $id): void
    {
        Database::execute('UPDATE academic_years SET is_active = (id = ?)', [$id]);
        self::flush();
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM academic_years WHERE id = ?', [$id]);
        self::flush();
    }
}
