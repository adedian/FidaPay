<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Auth;
use App\Models\AuditLog;
use App\Models\ClassRoom;
use App\Models\Level;
use App\Models\PaymentCategory;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\SyncState;
use PDOException;

/** Aturan bisnis master santri: validasi, normalisasi, simpan + naikkan revisi + audit (satu transaksi). */
final class StudentService
{
    public const PER_PAGE = [10, 25, 50];
    public const MSG_ALUMNI = 'Santri ini sudah lulus (alumni). Datanya dikelola di menu Tabungan Alumni.';

    /** Rapikan parameter query dari klien menjadi filter yang aman. */
    public static function filtersFromQuery(array $q): array
    {
        $jenjang = Level::exists((string) ($q['jenjang'] ?? '')) ? (string) $q['jenjang'] : '';
        $status  = in_array($q['status'] ?? '', ['aktif', 'nonaktif', 'semua'], true) ? $q['status'] : 'aktif';
        $sort    = in_array($q['sort'] ?? '', ['name', 'code', 'kelas', 'urut', 'saldo'], true) ? $q['sort'] : 'name';
        $per     = (int) ($q['per_page'] ?? 25);

        return [
            'q'        => mb_substr(self::squish((string) ($q['q'] ?? '')), 0, 100),
            'jenjang'  => $jenjang,
            'kelas'    => mb_substr(self::squish((string) ($q['kelas'] ?? '')), 0, 20),
            'status'   => $status,
            'sort'     => $sort,
            'dir'      => strtolower((string) ($q['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc',
            'page'     => max(1, (int) ($q['page'] ?? 1)),
            'per_page' => in_array($per, self::PER_PAGE, true) ? $per : 25,
        ];
    }

    /** Hasil daftar + pilihan kelas untuk filter/form. */
    public static function listing(array $query): array
    {
        $rev = SyncState::revision(['students', 'savings']);
        $f   = self::filtersFromQuery($query);

        $res   = Student::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) { // halaman melebihi jumlah (mis. data berkurang): ambil halaman terakhir
            $f['page'] = $pages;
            $res = Student::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        }

        return [
            'rev'     => $rev,
            'items'   => $res['items'],
            'total'   => $res['total'],
            'page'    => $f['page'],
            'pages'   => $pages,
            'filters' => $f,
            'classes' => self::classOptions(),
            'fee_categories' => self::feeCategories(),
        ];
    }

    /** Kategori aktif untuk isian tarif di form santri & kolom tarif: [{code, name, type, default_amount, presets[]}]. */
    public static function feeCategories(): array
    {
        $meta = PaymentCategory::meta();
        $out  = [];
        foreach (PaymentCategory::active() as $code => $c) {
            $out[] = [
                'code' => $code, 'name' => $c['name'], 'type' => $c['type'],
                'default_amount' => $c['default_amount'], 'presets' => $meta[$code]['presets'] ?? [],
            ];
        }
        return $out;
    }

    /** Kelas yang sudah dipakai + saran bawaan, untuk datalist/filter. */
    public static function classOptions(): array
    {
        $used = Student::classes();
        $out  = [];
        $defaults = Level::defaultClasses();
        foreach (Level::codes() as $j) {
            $all = array_values(array_unique(array_merge($used[$j] ?? [], $defaults[$j] ?? [])));
            foreach (ClassRoom::all() as $c) { // kelas tambahan yang didaftarkan di Master Kelas
                if ($c['jenjang'] === $j) { $all[] = $c['kelas']; }
            }
            $all = array_values(array_filter(array_unique($all), static fn (string $k): bool => ClassRoom::isActive($j, $k))); // kelas nonaktif tidak ditawarkan
            usort($all, static fn (string $a, string $b): int => ((int) $a <=> (int) $b) ?: strnatcasecmp($a, $b));
            $out[$j] = ['used' => $used[$j] ?? [], 'all' => $all];
        }
        return $out;
    }

    /** @return array{ok:bool, errors?:array<string,string>, student?:array} */
    public static function create(array $in): array
    {
        [$d, $errors] = self::clean($in, null);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        for ($try = 0; $try < 5; $try++) {
            $code = $d['student_code'] ?? Student::nextCode();
            try {
                $id = Database::transaction(function () use ($d, $code): int {
                    $id = Student::insert(array_merge($d, ['student_code' => $code, 'status' => 'aktif']));
                    $feeNotes = self::applyFees($id, $d['fees'], []);
                    SyncState::bump('students');
                    AuditLog::record('Menambahkan santri', 'Santri', $code, "{$d['name']} — {$d['jenjang']} {$d['kelas']}" . ($feeNotes ? ' — ' . implode('; ', $feeNotes) : ''));
                    return $id;
                });
                return ['ok' => true, 'student' => Student::find($id)];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000' || !str_contains($e->getMessage(), 'uq_students_code')) {
                    throw $e;
                }
                if ($d['student_code'] !== null) { // kode ditentukan pengguna & bentrok
                    return ['ok' => false, 'errors' => ['student_code' => 'ID santri sudah dipakai.']];
                }
                // kode otomatis bentrok (dua admin bersamaan): coba lagi dengan angka berikutnya
            }
        }
        throw new \RuntimeException('Gagal membuat kode santri unik.');
    }

    /** @return array{ok:bool, errors?:array<string,string>, student?:array, notfound?:bool} */
    public static function update(int $id, array $in): array
    {
        $old = Student::find($id);
        if ($old === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if ($old['status'] === 'alumni') {
            return ['ok' => false, 'message' => self::MSG_ALUMNI];
        }
        [$d, $errors] = self::clean($in, $old);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $changes = self::diff($old, $d);
        try {
            Database::transaction(function () use ($id, $d, $old, $changes): void {
                Student::update($id, $d);
                $changes = array_merge($changes, self::applyFees($id, $d['fees'], $old['fees'] ?? []));
                SyncState::bump('students');
                if ($changes !== []) {
                    AuditLog::record('Mengubah santri', 'Santri', $old['code'], $old['name'] . ': ' . implode('; ', $changes));
                }
            });
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uq_students_nis')) {
                return ['ok' => false, 'errors' => ['nis' => 'NIS/NISN sudah dipakai santri lain.']];
            }
            throw $e;
        }
        return ['ok' => true, 'student' => Student::find($id)];
    }

    /** @return array{ok:bool, student?:array, notfound?:bool} */
    public static function setStatus(int $id, string $status): array
    {
        $old = Student::find($id);
        if ($old === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if ($old['status'] === 'alumni') {
            return ['ok' => false, 'message' => self::MSG_ALUMNI];
        }
        if ($old['status'] !== $status) {
            Database::transaction(static function () use ($id, $status, $old): void {
                Student::setStatus($id, $status);
                SyncState::bump('students');
                AuditLog::record($status === 'aktif' ? 'Mengaktifkan santri' : 'Menonaktifkan santri', 'Santri', $old['code'], $old['name']);
            });
        }
        return ['ok' => true, 'student' => Student::find($id)];
    }

    /**
     * Hapus massal santri = ARSIP (soft delete): data, riwayat kelas, dan transaksi tetap utuh di database,
     * hanya tidak tampil lagi. Santri yang masih punya saldo tidak diarsipkan (dananya tidak boleh "hilang dari layar").
     * Alumni tidak dapat diarsipkan dari sini. Tiap santri independen: yang gagal dilaporkan, yang lain tetap diproses.
     *
     * @param int[] $ids
     * @return array{ok:bool, message?:string, deleted?:int, skipped?:array<int,array{id:int,name:string,reason:string}>}
     */
    public static function bulkArchive(array $ids, array $actor): array
    {
        if ($ids === []) {
            return ['ok' => false, 'message' => 'Pilih minimal satu santri.'];
        }
        if (count($ids) > SavingsService::BULK_MAX) {
            return ['ok' => false, 'message' => 'Maksimal ' . SavingsService::BULK_MAX . ' santri per proses.'];
        }
        sort($ids);

        return Database::transaction(static function () use ($ids, $actor): array {
            $in   = implode(',', array_fill(0, count($ids), '?'));
            $rows = Database::fetchAll(
                "SELECT s.id, s.student_code, s.name, s.jenjang, s.kelas, s.status, COALESCE(b.saldo, 0) AS saldo
                   FROM students s LEFT JOIN " . Database::STUDENT_BALANCES . " b ON b.student_id = s.id
                  WHERE s.id IN ({$in}) AND s.deleted_at IS NULL ORDER BY s.id FOR UPDATE",
                $ids
            );
            $found   = array_column($rows, null, 'id');
            $deleted = 0;
            $skipped = [];

            foreach ($ids as $id) {
                $r = $found[$id] ?? null;
                if ($r === null) {
                    $skipped[] = ['id' => $id, 'name' => '#' . $id, 'reason' => 'Tidak ditemukan atau sudah diarsipkan.'];
                } elseif ($r['status'] === 'alumni') {
                    $skipped[] = ['id' => $id, 'name' => $r['name'], 'reason' => 'Alumni tidak dapat dihapus dari daftar santri.'];
                } elseif ((int) $r['saldo'] !== 0) {
                    $skipped[] = ['id' => $id, 'name' => $r['name'], 'reason' => 'Masih memiliki saldo ' . rupiah((int) $r['saldo']) . '. Nonaktifkan saja bila tidak lagi menabung.'];
                } else {
                    Database::execute('UPDATE students SET deleted_at = NOW(), deleted_by = ? WHERE id = ? AND deleted_at IS NULL', [(int) $actor['id'], $id]);
                    AuditLog::record('Menghapus (arsip) santri', 'Santri', $r['student_code'], $r['name'] . ' — ' . $r['jenjang'] . ' ' . $r['kelas'] . ' [hapus massal]', $actor);
                    $deleted++;
                }
            }
            if ($deleted > 0) {
                SyncState::bump('students');
            }
            return ['ok' => true, 'deleted' => $deleted, 'skipped' => $skipped];
        });
    }

    /**
     * Validasi & normalisasi. $existing = null saat membuat baru.
     * @return array{0:array,1:array<string,string>}
     */
    private static function clean(array $in, ?array $existing): array
    {
        $e   = [];
        $id  = $existing['id'] ?? null;
        $str = static fn (string $k): string => self::squish((string) ($in[$k] ?? ''));

        $name = $str('name');
        if ($name === '') {
            $e['name'] = 'Nama santri wajib diisi.';
        } elseif (mb_strlen($name) > 100) {
            $e['name'] = 'Nama santri maksimal 100 karakter.';
        }

        $jenjang = strtoupper($str('jenjang'));
        if (!Level::exists($jenjang)) {
            $e['jenjang'] = 'Jenjang wajib dipilih.';
        } elseif (!Level::isActive($jenjang) && ($existing === null || $existing['jenjang'] !== $jenjang)) {
            $e['jenjang'] = 'Jenjang ' . $jenjang . ' sedang nonaktif.';
        }

        $kelas = mb_strtoupper($str('kelas'));
        if ($kelas === '') {
            $e['kelas'] = 'Kelas wajib diisi.';
        } elseif (mb_strlen($kelas) > 20 || !preg_match('/^[A-Z0-9][A-Z0-9 .\-\/]*$/', $kelas)) {
            $e['kelas'] = 'Kelas hanya boleh huruf, angka, spasi, titik, atau tanda hubung (maks. 20 karakter).';
        } elseif (!isset($e['jenjang']) && ($existing === null || $existing['jenjang'] !== $jenjang || mb_strtoupper((string) $existing['kelas']) !== $kelas)
            && ClassLadder::parse($jenjang, $kelas) === null) {
            $sample = array_slice(Level::defaultFor(Level::find($jenjang)), 0, 6);
            $e['kelas'] = 'Kelas ' . $kelas . ' tidak dikenal di jenjang ' . $jenjang . ' (mis. ' . implode(', ', $sample) . '). Kelas diatur di Master Data → Jenjang.';
        }

        if (!isset($e['kelas']) && !isset($e['jenjang']) && $kelas !== ''
            && ($existing === null || $existing['jenjang'] !== $jenjang || mb_strtoupper((string) $existing['kelas']) !== $kelas)
            && !ClassRoom::isActive($jenjang, $kelas)) {
            $e['kelas'] = 'Kelas ' . $kelas . ' sedang nonaktif. Aktifkan di Master Data → Kelas, atau pilih kelas lain.';
        }

        $code = null;
        if ($existing === null) {
            $raw = $str('student_code');
            if ($raw !== '') {
                if (mb_strlen($raw) > 20 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]*$/', $raw)) {
                    $e['student_code'] = 'ID santri hanya boleh huruf, angka, titik, garis bawah, atau tanda hubung (maks. 20).';
                } elseif (Student::codeExists($raw)) {
                    $e['student_code'] = 'ID santri sudah dipakai.';
                } else {
                    $code = $raw;
                }
            }
        }

        $nis = $str('nis');
        if ($nis !== '') {
            if (mb_strlen($nis) > 30 || !preg_match('/^[A-Za-z0-9._\-\/]+$/', $nis)) {
                $e['nis'] = 'NIS/NISN hanya boleh huruf, angka, atau tanda hubung (maks. 30).';
            } elseif (Student::nisExists($nis, $id)) {
                $e['nis'] = 'NIS/NISN sudah dipakai santri lain.';
            }
        }

        $urutRaw = $str('no_urut');
        $urut    = null;
        if ($urutRaw !== '') {
            if (!ctype_digit($urutRaw) || (int) $urutRaw < 1 || (int) $urutRaw > 9999) {
                $e['no_urut'] = 'No. urut harus angka 1–9999.';
            } else {
                $urut = (int) $urutRaw;
            }
        }

        $dawis = $str('dawis_blok');
        if (mb_strlen($dawis) > 100) {
            $e['dawis_blok'] = 'Dawis/Blok maksimal 100 karakter.';
        }

        $fees = self::cleanFees($in['fees'] ?? null, $e);

        $status = $existing['status'] ?? 'aktif';
        if ($existing !== null && isset($in['status'])) {
            if (!in_array($in['status'], ['aktif', 'nonaktif'], true)) {
                $e['status'] = 'Status tidak valid.';
            } else {
                $status = (string) $in['status'];
            }
        }

        if (!isset($e['name']) && !isset($e['jenjang']) && !isset($e['kelas'])
            && Student::duplicateExists($name, $jenjang, $kelas, $id)) {
            $e['name'] = 'Santri dengan nama, jenjang, dan kelas yang sama sudah ada. Bedakan nama (mis. tambahkan inisial) bila memang berbeda orang.';
        }

        return [[
            'student_code' => $code,
            'nis'          => $nis === '' ? null : $nis,
            'no_urut'      => $urut,
            'name'         => $name,
            'jenjang'      => $jenjang,
            'kelas'        => $kelas,
            'dawis_blok'   => $dawis === '' ? null : $dawis,
            'status'       => $status,
            'fees'         => $fees,
        ], $e];
    }

    /**
     * Tarif tagihan dari form: {kode: {amount, description}}. Hanya kategori aktif yang diproses; kategori yang tidak dikirim
     * dibiarkan apa adanya. amount kosong/0 = hapus tarif (null).
     * @return array<string,array{amount:?int,description:?string}>
     */
    public static function cleanFees(mixed $raw, array &$errors): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach (PaymentCategory::active() as $code => $cat) {
            if (!isset($raw[$code])) {
                continue;
            }
            $row = is_array($raw[$code]) ? $raw[$code] : ['amount' => $raw[$code]];
            $key = 'fee_' . $code;

            $amountRaw = $row['amount'] ?? '';
            $amount = null;
            if ($amountRaw !== '' && $amountRaw !== null && $amountRaw !== 0 && $amountRaw !== '0') {
                $amount = SavingsService::parseAmount(is_int($amountRaw) ? $amountRaw : (string) $amountRaw);
                if ($amount === null || $amount < 1) {
                    $errors[$key] = 'Tarif ' . $cat['name'] . ' harus berupa angka lebih dari 0.';
                    continue;
                }
                if ($amount > SavingsService::MAX_AMOUNT) {
                    $errors[$key] = 'Tarif ' . $cat['name'] . ' melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
                    continue;
                }
            }

            $desc = $cat['type'] === 'spp' ? '' : self::squish((string) ($row['description'] ?? ''));
            if (mb_strlen($desc) > 150) {
                $errors[$key] = 'Jenis/nama ' . $cat['name'] . ' maksimal 150 karakter.';
                continue;
            }
            $out[$code] = ['amount' => $amount, 'description' => ($amount !== null && $desc !== '') ? $desc : null];
        }
        return $out;
    }

    /**
     * Simpan tarif (di dalam transaksi pemanggil). @return string[] ringkasan perubahan untuk audit log
     * @param array<string,array{amount:?int,description:?string}> $fees
     * @param array<string,array{amount:int,description:?string}> $old
     */
    public static function applyFees(int $studentId, array $fees, array $old): array
    {
        $notes  = [];
        $userId = Auth::id();
        foreach ($fees as $code => $f) {
            $label  = 'Tarif ' . PaymentCategory::name($code);
            $before = $old[$code]['amount'] ?? null;
            if ($f['amount'] === null) {
                if ($before !== null) {
                    StudentFee::remove($studentId, $code);
                    $notes[] = $label . ': ' . rupiah($before) . ' → -';
                }
                continue;
            }
            if ($before !== $f['amount'] || ($old[$code]['description'] ?? null) !== $f['description']) {
                StudentFee::upsert($studentId, $code, $f['amount'], $f['description'], $userId);
                $notes[] = $label . ': ' . ($before === null ? '-' : rupiah($before)) . ' → ' . rupiah($f['amount']) . ($f['description'] ? ' (' . $f['description'] . ')' : '');
            }
        }
        return $notes;
    }

    /** Ringkasan perubahan untuk audit log. */
    private static function diff(array $old, array $new): array
    {
        $labels = ['name' => 'Nama', 'jenjang' => 'Jenjang', 'kelas' => 'Kelas', 'nis' => 'NIS', 'no_urut' => 'No. urut', 'dawis_blok' => 'Dawis/Blok', 'status' => 'Status'];
        $out = [];
        foreach ($labels as $k => $label) {
            if ((string) ($old[$k] ?? '') !== (string) ($new[$k] ?? '')) {
                $out[] = $label . ': ' . (($old[$k] ?? '') === '' || $old[$k] === null ? '-' : $old[$k]) . ' → ' . (($new[$k] ?? '') === '' || $new[$k] === null ? '-' : $new[$k]);
            }
        }
        return $out;
    }

    private static function squish(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
