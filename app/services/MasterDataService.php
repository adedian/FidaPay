<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\AuditLog;
use App\Models\PaymentCategory;
use App\Models\PaymentPreset;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\SyncState;
use PDOException;

/**
 * Master Data (khusus Super Admin): kategori pembayaran, jenis/nama item beserta nominal bakunya, dan tarif tagihan
 * seluruh santri. Setiap perubahan dicatat ke Audit Log (modul "Master Data") dan menaikkan revisi sinkronisasi.
 * Kode kategori dibuat sekali dan tidak pernah berubah, karena dirujuk transaksi pembayaran & tarif santri.
 */
final class MasterDataService
{
    public const PER_PAGE   = [10, 25, 50];
    public const MAX_ROWS   = 100;   // jumlah santri per simpan massal di grid tarif
    public const MODULE     = 'Master Data';

    /* ---------- Baca ---------- */

    public static function overview(array $query): array
    {
        return [
            'rev'        => SyncState::revision(['master', 'students']),
            'categories' => self::categoryRows(),
            'presets'    => PaymentPreset::all(),
            'types'      => PaymentCategory::TYPES,
            'fees'       => self::feeListing($query),
            'classes'    => StudentService::classOptions(),
            'max_amount' => SavingsService::MAX_AMOUNT,
        ];
    }

    /** Kategori + pemakaiannya, untuk tabel Master Data. */
    public static function categoryRows(): array
    {
        $usage = PaymentCategory::usage();
        $rows  = [];
        foreach (PaymentCategory::all() as $code => $c) {
            $u = $usage[$code] ?? ['items' => 0, 'ever' => 0, 'fees' => 0];
            $rows[] = $c + [
                'type_label' => PaymentCategory::TYPES[$c['type']] ?? $c['type'],
                'items'      => $u['items'],
                'fees'       => $u['fees'],
                'can_delete' => !$c['is_system'] && $u['ever'] === 0,
            ];
        }
        return $rows;
    }

    public static function feeFilters(array $q): array
    {
        $f = StudentService::filtersFromQuery($q);
        $f['sort']    = in_array($q['sort'] ?? '', ['name', 'code', 'kelas'], true) ? (string) $q['sort'] : 'kelas';
        $f['dir']     = strtolower((string) ($q['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $missing      = (string) ($q['missing'] ?? '');
        $f['missing'] = PaymentCategory::find($missing) !== null ? $missing : '';
        return $f;
    }

    /** Daftar santri + tarifnya (grid "Tarif Santri"). */
    public static function feeListing(array $query): array
    {
        $f = self::feeFilters($query);
        $dbFilter = $f + ['missing_fee' => $f['missing']];

        $res   = Student::paginate($dbFilter, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) {
            $f['page'] = $pages;
            $res = Student::paginate($dbFilter, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        }
        return [
            'items'   => $res['items'],
            'total'   => $res['total'],
            'page'    => $f['page'],
            'pages'   => $pages,
            'filters' => $f,
            'fee_categories' => StudentService::feeCategories(),
        ];
    }

    /* ---------- Tarif santri ---------- */

    /**
     * Simpan tarif beberapa santri sekaligus (grid). Semua baris divalidasi dulu; bila ada yang salah tidak ada yang disimpan.
     * @param array $rows [{student_id, fees:{kode:{amount,description}}}]
     * @return array{ok:bool, message?:string, errors?:array<string,string>, saved?:int, students?:array}
     */
    public static function saveFees(mixed $rows, array $actor): array
    {
        if (!is_array($rows) || $rows === []) {
            return ['ok' => false, 'message' => 'Tidak ada perubahan untuk disimpan.'];
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['ok' => false, 'message' => 'Maksimal ' . self::MAX_ROWS . ' santri per simpan.'];
        }

        $clean  = [];
        $errors = [];
        foreach ($rows as $r) {
            $sid = is_array($r) && isset($r['student_id']) && is_numeric($r['student_id']) ? (int) $r['student_id'] : 0;
            if ($sid < 1) {
                return ['ok' => false, 'message' => 'Data santri tidak valid.'];
            }
            $e   = [];
            $fee = StudentService::cleanFees($r['fees'] ?? null, $e);
            foreach ($e as $msg) {
                $errors['row_' . $sid] = $msg;
            }
            $clean[$sid] = $fee;
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali nominal tarif: ' . reset($errors)];
        }

        $ids = array_keys($clean);
        sort($ids);
        $saved = Database::transaction(static function () use ($ids, $clean): int {
            $in   = implode(',', array_fill(0, count($ids), '?'));
            $stu  = array_column(Database::fetchAll(
                "SELECT id, student_code, name, status FROM students WHERE id IN ({$in}) AND deleted_at IS NULL ORDER BY id FOR UPDATE",
                $ids
            ), null, 'id');
            $old  = StudentFee::forStudents($ids);
            $n    = 0;
            foreach ($ids as $sid) {
                $s = $stu[$sid] ?? null;
                if ($s === null || $s['status'] === 'alumni') {
                    continue; // alumni & santri terarsip tidak diubah tarifnya
                }
                $notes = StudentService::applyFees($sid, $clean[$sid], $old[$sid] ?? []);
                if ($notes) {
                    AuditLog::record('Mengubah tarif santri', self::MODULE, $s['student_code'], $s['name'] . ': ' . implode('; ', $notes));
                    $n++;
                }
            }
            if ($n > 0) {
                SyncState::bump('students', 'master');
            }
            return $n;
        });

        $students = [];
        foreach ($ids as $sid) {
            if (($st = Student::find($sid)) !== null) {
                $students[] = $st;
            }
        }
        return ['ok' => true, 'saved' => $saved, 'students' => $students];
    }

    /**
     * Terapkan satu tarif ke banyak santri aktif sekaligus (per jenjang/kelas).
     * @param array $in {category, amount, description, jenjang, kelas, mode: 'all'|'empty', dry_run}
     * @return array{ok:bool, message?:string, errors?:array<string,string>, targets?:int, changed?:int, dry_run?:bool}
     */
    public static function applyFee(array $in, array $actor): array
    {
        $errors = [];
        $code = (string) ($in['category'] ?? '');
        $cat  = PaymentCategory::active()[$code] ?? null;
        if ($cat === null) {
            $errors['category'] = 'Pilih kategori pembayaran yang aktif.';
        }
        $amount = SavingsService::parseAmount(is_int($in['amount'] ?? null) ? $in['amount'] : (string) ($in['amount'] ?? ''));
        if ($amount === null || $amount < 1) {
            $errors['amount'] = 'Nominal tarif harus lebih dari 0.';
        } elseif ($amount > SavingsService::MAX_AMOUNT) {
            $errors['amount'] = 'Nominal melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
        }
        $desc = ($cat !== null && $cat['type'] !== 'spp') ? trim((string) preg_replace('/\s+/u', ' ', (string) ($in['description'] ?? ''))) : '';
        if (mb_strlen($desc) > 150) {
            $errors['description'] = 'Jenis/nama maksimal 150 karakter.';
        }
        $jenjang = in_array($in['jenjang'] ?? '', ['TK', 'SD'], true) ? (string) $in['jenjang'] : '';
        $kelas   = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($in['kelas'] ?? ''))), 0, 20);
        $mode    = ($in['mode'] ?? 'all') === 'empty' ? 'empty' : 'all';
        $dry     = !empty($in['dry_run']);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        $result = Database::transaction(static function () use ($code, $cat, $amount, $desc, $jenjang, $kelas, $mode, $dry): array {
            $targets = StudentFee::targetStudentIds($jenjang, $kelas);
            $skip    = $mode === 'empty' ? StudentFee::haveFee($targets, $code) : [];
            $apply   = array_values(array_diff($targets, $skip));
            if (!$dry) {
                $uid = Auth::id();
                foreach ($apply as $sid) {
                    StudentFee::upsert($sid, $code, $amount, $desc !== '' ? $desc : null, $uid);
                }
                if ($apply) {
                    SyncState::bump('students', 'master');
                    $where = ($jenjang !== '' ? $jenjang : 'semua jenjang') . ($kelas !== '' ? ' ' . $kelas : '');
                    AuditLog::record(
                        'Mengatur tarif massal', self::MODULE, $code,
                        'Tarif ' . $cat['name'] . ' ' . rupiah($amount) . ($desc !== '' ? ' (' . $desc . ')' : '') . ' untuk ' . count($apply) . ' santri (' . $where . ')'
                        . ($mode === 'empty' ? ', hanya yang belum bertarif' : ', menimpa tarif lama')
                    );
                }
            }
            return ['targets' => count($targets), 'changed' => count($apply)];
        });

        return ['ok' => true, 'dry_run' => $dry] + $result;
    }

    /* ---------- Kategori pembayaran ---------- */

    public static function createCategory(array $in, array $actor): array
    {
        [$d, $errors] = self::cleanCategory($in, null);
        $type = (string) ($in['type'] ?? '');
        if (!isset(PaymentCategory::TYPES[$type])) {
            $errors['type'] = 'Pilih bentuk isian kategori.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['type']       = $type;
        $d['code']       = self::makeCode($d['name']);
        $d['sort_order'] = $d['sort_order'] ?? PaymentCategory::nextSort();

        try {
            $id = Database::transaction(static function () use ($d): int {
                $id = PaymentCategory::insert($d);
                SyncState::bump('master');
                AuditLog::record('Menambahkan kategori pembayaran', self::MODULE, $d['code'], $d['name'] . ' — ' . PaymentCategory::TYPES[$d['type']]);
                return $id;
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['name' => 'Nama kategori sudah dipakai.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true, 'category' => PaymentCategory::findById($id)];
    }

    public static function updateCategory(int $id, array $in, array $actor): array
    {
        $old = PaymentCategory::findById($id);
        if ($old === null) {
            return ['ok' => false, 'notfound' => true];
        }
        [$d, $errors] = self::cleanCategory($in, $old);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['sort_order'] = $d['sort_order'] ?? $old['sort_order'];

        $notes = [];
        foreach (['name' => 'Nama', 'hint' => 'Keterangan', 'sort_order' => 'Urutan'] as $k => $label) {
            if ((string) ($old[$k] ?? '') !== (string) ($d[$k] ?? '')) {
                $notes[] = $label . ': ' . (($old[$k] ?? '') === '' || $old[$k] === null ? '-' : $old[$k]) . ' → ' . (($d[$k] ?? '') === '' || $d[$k] === null ? '-' : $d[$k]);
            }
        }
        if ($old['default_amount'] !== $d['default_amount']) {
            $notes[] = 'Nominal baku: ' . ($old['default_amount'] === null ? '-' : rupiah($old['default_amount'])) . ' → ' . ($d['default_amount'] === null ? '-' : rupiah($d['default_amount']));
        }

        try {
            Database::transaction(static function () use ($id, $d, $old, $notes): void {
                PaymentCategory::update($id, $d);
                SyncState::bump('master');
                if ($notes) {
                    AuditLog::record('Mengubah kategori pembayaran', self::MODULE, $old['code'], $old['name'] . ': ' . implode('; ', $notes));
                }
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['name' => 'Nama kategori sudah dipakai.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true, 'category' => PaymentCategory::findById($id)];
    }

    public static function setCategoryActive(int $id, bool $active, array $actor): array
    {
        $c = PaymentCategory::findById($id);
        if ($c === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if ($c['is_system'] && !$active) {
            return ['ok' => false, 'message' => 'Kategori bawaan sistem tidak dapat dinonaktifkan.'];
        }
        if ($c['is_active'] !== $active) {
            Database::transaction(static function () use ($id, $active, $c): void {
                PaymentCategory::setActive($id, $active);
                SyncState::bump('master');
                AuditLog::record($active ? 'Mengaktifkan kategori pembayaran' : 'Menonaktifkan kategori pembayaran', self::MODULE, $c['code'], $c['name']);
            });
        }
        return ['ok' => true, 'category' => PaymentCategory::findById($id)];
    }

    /** Hapus permanen: hanya kategori buatan yang belum pernah dipakai transaksi. Tarif santri untuk kategori itu ikut dihapus. */
    public static function deleteCategory(int $id, array $actor): array
    {
        $c = PaymentCategory::findById($id);
        if ($c === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if ($c['is_system']) {
            return ['ok' => false, 'message' => 'Kategori bawaan sistem tidak dapat dihapus.'];
        }
        $ever = (int) Database::fetchValue('SELECT COUNT(*) FROM payment_items WHERE category = ?', [$c['code']]);
        if ($ever > 0) {
            return ['ok' => false, 'message' => 'Kategori ini sudah dipakai pada transaksi pembayaran, jadi tidak dapat dihapus. Nonaktifkan saja agar tidak muncul di transaksi baru.'];
        }
        Database::transaction(static function () use ($id, $c): void {
            $fees = (int) Database::fetchValue('SELECT COUNT(*) FROM student_fees WHERE category_code = ?', [$c['code']]);
            Database::execute('DELETE FROM student_fees WHERE category_code = ?', [$c['code']]);
            PaymentCategory::delete($id);
            SyncState::bump('master', 'students');
            AuditLog::record('Menghapus kategori pembayaran', self::MODULE, $c['code'], $c['name'] . ($fees ? ' (' . $fees . ' tarif santri ikut dihapus)' : ''));
        });
        return ['ok' => true];
    }

    /* ---------- Jenis / nama item ---------- */

    public static function createPreset(array $in, array $actor): array
    {
        [$d, $errors] = self::cleanPreset($in, null);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['sort_order'] = $d['sort_order'] ?? PaymentPreset::nextSort($d['category_code']);
        try {
            $id = Database::transaction(static function () use ($d): int {
                $id = PaymentPreset::insert($d);
                SyncState::bump('master');
                AuditLog::record('Menambahkan jenis item pembayaran', self::MODULE, $d['category_code'], PaymentCategory::name($d['category_code']) . ' — ' . $d['name'] . ($d['amount'] ? ' ' . rupiah($d['amount']) : ''));
                return $id;
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['name' => 'Nama ini sudah ada pada kategori tersebut.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true, 'preset' => PaymentPreset::find($id)];
    }

    public static function updatePreset(int $id, array $in, array $actor): array
    {
        $old = PaymentPreset::find($id);
        if ($old === null) {
            return ['ok' => false, 'notfound' => true];
        }
        [$d, $errors] = self::cleanPreset($in + ['category_code' => $old['category_code']], $old);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['sort_order'] = $d['sort_order'] ?? $old['sort_order'];
        try {
            Database::transaction(static function () use ($id, $d, $old): void {
                PaymentPreset::update($id, $d);
                SyncState::bump('master');
                AuditLog::record(
                    'Mengubah jenis item pembayaran', self::MODULE, $old['category_code'],
                    PaymentCategory::name($old['category_code']) . ' — ' . $old['name'] . ' → ' . $d['name']
                    . ' (' . ($d['amount'] ? rupiah($d['amount']) : 'tanpa nominal baku') . ($d['is_active'] ? '' : ', nonaktif') . ')'
                );
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['name' => 'Nama ini sudah ada pada kategori tersebut.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true, 'preset' => PaymentPreset::find($id)];
    }

    /** Preset hanyalah saran isian, jadi dihapus permanen; transaksi yang pernah memakainya tidak terpengaruh. */
    public static function deletePreset(int $id, array $actor): array
    {
        $p = PaymentPreset::find($id);
        if ($p === null) {
            return ['ok' => false, 'notfound' => true];
        }
        Database::transaction(static function () use ($id, $p): void {
            PaymentPreset::delete($id);
            SyncState::bump('master');
            AuditLog::record('Menghapus jenis item pembayaran', self::MODULE, $p['category_code'], PaymentCategory::name($p['category_code']) . ' — ' . $p['name']);
        });
        return ['ok' => true];
    }

    /* ---------- Validasi ---------- */

    /** @return array{0:array,1:array<string,string>} */
    private static function cleanCategory(array $in, ?array $existing): array
    {
        $e    = [];
        $name = self::squish((string) ($in['name'] ?? ''));
        if ($name === '') {
            $e['name'] = 'Nama kategori wajib diisi.';
        } elseif (mb_strlen($name) > 60) {
            $e['name'] = 'Nama kategori maksimal 60 karakter.';
        } else {
            $dup = Database::fetchValue('SELECT 1 FROM payment_categories WHERE name = ? AND id <> ? LIMIT 1', [$name, $existing['id'] ?? 0]);
            if ($dup) {
                $e['name'] = 'Nama kategori sudah dipakai.';
            }
        }

        $hint = self::squish((string) ($in['hint'] ?? ''));
        if (mb_strlen($hint) > 80) {
            $e['hint'] = 'Keterangan maksimal 80 karakter.';
        }

        $amount = self::cleanOptionalAmount($in['default_amount'] ?? '', 'default_amount', 'Nominal baku', $e);
        $sort   = self::cleanSort($in['sort_order'] ?? '', $e);

        return [['name' => $name, 'hint' => $hint === '' ? null : $hint, 'default_amount' => $amount, 'sort_order' => $sort], $e];
    }

    /** @return array{0:array,1:array<string,string>} */
    private static function cleanPreset(array $in, ?array $existing): array
    {
        $e    = [];
        $code = (string) ($existing['category_code'] ?? $in['category_code'] ?? '');
        $cat  = PaymentCategory::find($code);
        if ($cat === null) {
            $e['category_code'] = 'Pilih kategori.';
        } elseif ($cat['type'] === 'spp') {
            $e['category_code'] = 'Kategori bertipe bulanan (seperti SPP) tidak memakai jenis/nama item.';
        }

        $name = self::squish((string) ($in['name'] ?? ''));
        if ($name === '') {
            $e['name'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($name) > 150) {
            $e['name'] = 'Nama maksimal 150 karakter.';
        } elseif ($cat !== null && PaymentPreset::nameExists($code, $name, $existing['id'] ?? 0)) {
            $e['name'] = 'Nama ini sudah ada pada kategori tersebut.';
        }

        $amount = self::cleanOptionalAmount($in['amount'] ?? '', 'amount', 'Nominal baku', $e);
        $sort   = self::cleanSort($in['sort_order'] ?? '', $e);
        $active = !array_key_exists('is_active', $in) ? ($existing['is_active'] ?? true) : filter_var($in['is_active'], FILTER_VALIDATE_BOOLEAN);

        return [['category_code' => $code, 'name' => $name, 'amount' => $amount, 'sort_order' => $sort, 'is_active' => $active], $e];
    }

    private static function cleanOptionalAmount(mixed $raw, string $key, string $label, array &$e): ?int
    {
        if ($raw === '' || $raw === null || $raw === 0 || $raw === '0') {
            return null;
        }
        $n = SavingsService::parseAmount(is_int($raw) ? $raw : (string) $raw);
        if ($n === null || $n < 1) {
            $e[$key] = $label . ' harus berupa angka lebih dari 0 (kosongkan bila tidak ada).';
            return null;
        }
        if ($n > SavingsService::MAX_AMOUNT) {
            $e[$key] = $label . ' melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
            return null;
        }
        return $n;
    }

    private static function cleanSort(mixed $raw, array &$e): ?int
    {
        if ($raw === '' || $raw === null) {
            return null;
        }
        if (!is_numeric($raw) || (string) (int) $raw !== (string) $raw || (int) $raw < 1 || (int) $raw > 999) {
            $e['sort_order'] = 'Urutan harus angka 1–999.';
            return null;
        }
        return (int) $raw;
    }

    /** Kode unik dari nama: "Uang Gedung" -> "c_uang_gedung" (maks. 24 karakter; angka ditambahkan bila bentrok). */
    private static function makeCode(string $name): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
        $slug  = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', $ascii));
        $slug = trim($slug, '_');
        $base = 'c_' . substr($slug !== '' ? $slug : 'kategori', 0, 18);
        $code = $base;
        for ($i = 2; PaymentCategory::exists($code); $i++) {
            $code = substr($base, 0, 24 - strlen((string) $i) - 1) . '_' . $i;
        }
        return $code;
    }

    private static function isDuplicate(PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    private static function squish(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
