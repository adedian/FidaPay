<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Master kelas: data tiap kelas (wali kelas, kapasitas, catatan, aktif/nonaktif). Daftar kelas itu sendiri dibentuk aturan
 * Master Jenjang (Level); baris di sini hanya melengkapinya, atau mendaftarkan kelas tambahan pada jenjang berrombel bebas.
 * Dibaca sekali per request (cache statis); tanpa tabel (migrasi 007 belum jalan) semua kelas dianggap aktif tanpa data.
 */
final class ClassRoom
{
    /** @var array<string,array>|null kunci "JENJANG|KELAS" */
    private static ?array $cache = null;
    private static bool $available = true;

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function available(): bool
    {
        self::all();
        return self::$available;
    }

    public static function key(string $jenjang, string $kelas): string
    {
        return $jenjang . '|' . mb_strtoupper(trim($kelas));
    }

    /** @return array<string,array> kunci "JENJANG|KELAS" => baris */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        try {
            foreach (Database::fetchAll('SELECT * FROM classrooms') as $r) {
                $out[self::key((string) $r['jenjang'], (string) $r['kelas'])] = [
                    'id'        => (int) $r['id'],
                    'jenjang'   => (string) $r['jenjang'],
                    'kelas'     => (string) $r['kelas'],
                    'homeroom'  => $r['homeroom'] === null || $r['homeroom'] === '' ? null : (string) $r['homeroom'],
                    'capacity'  => $r['capacity'] === null ? null : (int) $r['capacity'],
                    'note'      => $r['note'] === null || $r['note'] === '' ? null : (string) $r['note'],
                    'is_active' => (bool) $r['is_active'],
                    'is_hidden' => !empty($r['is_hidden']), // kelas bentukan aturan jenjang yang dihapus dari daftar
                ];
            }
            self::$available = true;
        } catch (PDOException) {
            self::$available = false;
        }
        return self::$cache = $out;
    }

    public static function find(string $jenjang, string $kelas): ?array
    {
        return self::all()[self::key($jenjang, $kelas)] ?? null;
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

    /** Kelas boleh dipilih untuk santri baru/pindah? (tanpa baris = aktif) */
    public static function isActive(string $jenjang, string $kelas): bool
    {
        $c = self::find($jenjang, $kelas);
        return $c === null ? true : ($c['is_active'] && !$c['is_hidden']);
    }

    /** Santri per kelas (belum arsip, bukan alumni). @return array<string,array{active:int,total:int}> */
    public static function headcounts(): array
    {
        $out = [];
        foreach (Database::fetchAll("SELECT jenjang, kelas, COUNT(*) AS n, SUM(status = 'aktif') AS a FROM students WHERE deleted_at IS NULL AND status <> 'alumni' GROUP BY jenjang, kelas") as $r) {
            $out[self::key((string) $r['jenjang'], (string) $r['kelas'])] = ['active' => (int) $r['a'], 'total' => (int) $r['n']];
        }
        return $out;
    }

    public static function insert(array $d): int
    {
        Database::execute(
            'INSERT INTO classrooms (jenjang, kelas, homeroom, capacity, note, is_active) VALUES (?, ?, ?, ?, ?, ?)',
            [$d['jenjang'], $d['kelas'], $d['homeroom'], $d['capacity'], $d['note'], $d['is_active'] ? 1 : 0]
        );
        self::flush();
        return Database::lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::execute(
            'UPDATE classrooms SET homeroom = ?, capacity = ?, note = ?, is_active = ? WHERE id = ?',
            [$d['homeroom'], $d['capacity'], $d['note'], $d['is_active'] ? 1 : 0, $id]
        );
        self::flush();
    }

    /**
     * Kolom is_hidden dibuat saat pertama dibutuhkan (hosting tanpa terminal: tidak perlu menjalankan migrasi 015 lebih dulu).
     * DDL menutup transaksi otomatis di MySQL, jadi panggil SEBELUM Database::transaction().
     */
    public static function ensureHiddenColumn(): void
    {
        try {
            Database::fetchValue('SELECT is_hidden FROM classrooms LIMIT 1');
        } catch (PDOException) {
            Database::execute('ALTER TABLE classrooms ADD COLUMN is_hidden TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active');
        }
        self::flush();
    }

    /** Sembunyikan kelas dari daftar & pilihan (membuat barisnya bila belum ada); wali, kapasitas, catatan dikosongkan. */
    public static function hide(string $jenjang, string $kelas): void
    {
        $old = self::find($jenjang, $kelas);
        if ($old === null) {
            Database::execute('INSERT INTO classrooms (jenjang, kelas, is_active, is_hidden) VALUES (?, ?, 1, 1)', [$jenjang, $kelas]);
        } else {
            Database::execute('UPDATE classrooms SET homeroom = NULL, capacity = NULL, note = NULL, is_active = 1, is_hidden = 1 WHERE id = ?', [$old['id']]);
        }
        self::flush();
    }

    /** Tampilkan kembali kelas yang disembunyikan. */
    public static function unhide(int $id): void
    {
        Database::execute('UPDATE classrooms SET is_hidden = 0 WHERE id = ?', [$id]);
        self::flush();
    }

    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM classrooms WHERE id = ?', [$id]);
        self::flush();
    }
}
