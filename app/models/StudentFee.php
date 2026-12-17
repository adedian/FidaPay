<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOException;

/**
 * Tarif tagihan per santri per kategori (student_fees). Tarif inilah yang mengisi otomatis "Nominal Tagihan"
 * di form Pembayaran; transaksi yang sudah tercatat tidak ikut berubah bila tarif diubah.
 */
final class StudentFee
{
    /**
     * @param int[] $studentIds
     * @return array<int,array<string,array{amount:int,description:?string}>> santri => kode kategori => tarif
     */
    public static function forStudents(array $studentIds): array
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        if ($studentIds === []) {
            return [];
        }
        try {
            $in   = implode(',', array_fill(0, count($studentIds), '?'));
            $rows = Database::fetchAll("SELECT student_id, category_code, amount, description FROM student_fees WHERE student_id IN ({$in})", $studentIds);
        } catch (PDOException) { // migrasi 004 belum dijalankan
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['student_id']][$r['category_code']] = ['amount' => (int) $r['amount'], 'description' => $r['description']];
        }
        return $out;
    }

    /** Taruh kunci "fees" pada setiap baris santri hasil Student::present(). */
    public static function attach(array $students): array
    {
        $map = self::forStudents(array_column($students, 'id'));
        foreach ($students as &$s) {
            $s['fees'] = $map[$s['id']] ?? [];
        }
        unset($s);
        return $students;
    }

    /** Simpan atau perbarui satu tarif. Panggil di dalam transaksi DB. */
    public static function upsert(int $studentId, string $code, int $amount, ?string $description, ?int $userId): void
    {
        Database::execute(
            'INSERT INTO student_fees (student_id, category_code, amount, description, updated_by) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), description = VALUES(description), updated_by = VALUES(updated_by)',
            [$studentId, $code, $amount, $description, $userId]
        );
    }

    public static function remove(int $studentId, string $code): void
    {
        Database::execute('DELETE FROM student_fees WHERE student_id = ? AND category_code = ?', [$studentId, $code]);
    }

    /** Id santri aktif pada jenjang/kelas tertentu (untuk "terapkan ke kelas"), terkunci agar konsisten. */
    public static function targetStudentIds(string $jenjang, string $kelas): array
    {
        $sql = "SELECT id FROM students WHERE deleted_at IS NULL AND status = 'aktif'";
        $p   = [];
        if ($jenjang !== '') {
            $sql .= ' AND jenjang = ?';
            $p[] = $jenjang;
        }
        if ($kelas !== '') {
            $sql .= ' AND kelas = ?';
            $p[] = $kelas;
        }
        return array_map('intval', array_column(Database::fetchAll($sql . ' ORDER BY id FOR UPDATE', $p), 'id'));
    }

    /** Santri dari daftar $ids yang sudah punya tarif untuk kategori ini. @return int[] */
    public static function haveFee(array $ids, string $code): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_map('intval', array_column(
            Database::fetchAll("SELECT student_id FROM student_fees WHERE category_code = ? AND student_id IN ({$in})", array_merge([$code], $ids)),
            'student_id'
        ));
    }
}
