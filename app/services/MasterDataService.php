<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ClassRoom;
use App\Models\Level;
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
            'levels'     => self::levelRows(),
            'level_kinds' => Level::KINDS,
            'years'      => self::yearRows(),
            'classrooms' => self::classRows(),
            'ready'      => ['levels' => self::tableReady('levels'), 'years' => AcademicYear::available(), 'classrooms' => ClassRoom::available()],
        ];
    }

    /** Apakah tabel master ada (migrasi 005 sudah dijalankan). */
    private static function tableReady(string $table): bool
    {
        try {
            Database::fetchValue("SELECT 1 FROM {$table} LIMIT 1");
            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /** Ringkasan yang dikirim ulang ke klien setelah Jenjang/Tahun Ajaran berubah. */
    public static function academicSnapshot(): array
    {
        return [
            'rev'     => SyncState::revision(['master', 'students']),
            'levels'  => self::levelRows(),
            'years'   => self::yearRows(),
            'classrooms' => self::classRows(),
            'classes' => StudentService::classOptions(),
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
                'ever'       => $u['ever'],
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
        $jenjang = Level::exists((string) ($in['jenjang'] ?? '')) ? (string) $in['jenjang'] : '';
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
            return ['ok' => false, 'in_use' => true, 'message' => 'Kategori ini sudah dipakai pada ' . $ever . ' tagihan, jadi tidak dapat dihapus agar riwayat tetap utuh. Nonaktifkan saja agar tidak muncul di transaksi baru.'];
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

    /**
     * Hapus jenis item. Jenis yang pernah dipakai tagihan (termasuk yang sudah dihapus) tidak dihapus permanen supaya riwayat tetap
     * terbaca; cukup dinonaktifkan. Jenis yang hanya menjadi tarif santri boleh dihapus (nama di tarif itu tetap tersimpan sebagai teks).
     */
    public static function deletePreset(int $id, array $actor): array
    {
        $p = PaymentPreset::find($id);
        if ($p === null) {
            return ['ok' => false, 'notfound' => true];
        }
        $u = PaymentPreset::usage()[$id] ?? ['items' => 0, 'ever' => 0, 'fees' => 0];
        if ($u['ever'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Jenis ini sudah dipakai pada ' . $u['ever'] . ' tagihan, jadi tidak dapat dihapus agar riwayat tetap utuh. Nonaktifkan saja agar tidak muncul sebagai pilihan baru.'];
        }
        Database::transaction(static function () use ($id, $p): void {
            PaymentPreset::delete($id);
            SyncState::bump('master');
            AuditLog::record('Menghapus jenis item pembayaran', self::MODULE, $p['category_code'], PaymentCategory::name($p['category_code']) . ' — ' . $p['name']);
        });
        return ['ok' => true];
    }

    /* ---------- Tarif Massal (jenis Antar Jemput & Lain-lain) ---------- */

    /**
     * Simpan nominal tarif banyak jenis sekaligus (menu Master Data → Tarif Massal).
     * Baris: {kind:'preset'|'category', id, amount}. Preset = tarif satu jenis; category = nominal dasar kategori (dipakai bila jenis tidak
     * punya nominal). Hanya baris yang berubah ditulis. Tagihan & pembayaran lama TIDAK disentuh: tagihan menyimpan nominalnya sendiri
     * (payment_items.amount_due); tarif baru hanya dipakai untuk tagihan yang dibuat sesudahnya.
     * $syncStudents = ikut memperbarui tarif per-santri (student_fees) yang memakai jenis yang sama, supaya tidak menutupi tarif baru.
     * @return array{ok:bool, message?:string, errors?:array<string,string>, changed?:int, students?:int, dry_run?:bool, details?:array}
     */
    public static function saveTariffs(mixed $rows, bool $syncStudents, bool $dry, array $actor): array
    {
        if (!is_array($rows) || $rows === []) {
            return ['ok' => false, 'message' => 'Tidak ada tarif yang dikirim.'];
        }
        if (count($rows) > 300) {
            return ['ok' => false, 'message' => 'Terlalu banyak baris sekaligus (maksimal 300).'];
        }
        $errors = [];
        $plan   = []; // baris yang benar-benar berubah
        $seen   = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $kind = (string) ($row['kind'] ?? '');
            $id   = (int) ($row['id'] ?? 0);
            $key  = $kind . '-' . $id;
            if (isset($seen[$key]) || !in_array($kind, ['preset', 'category'], true) || $id < 1) {
                continue;
            }
            $seen[$key] = true;

            $old = $kind === 'preset' ? PaymentPreset::find($id) : PaymentCategory::findById($id);
            if ($old === null) {
                $errors[$key] = 'Data tarif tidak ditemukan (mungkin sudah dihapus pengguna lain). Muat ulang halaman.';
                continue;
            }
            $cat = PaymentCategory::find($kind === 'preset' ? $old['category_code'] : $old['code']);
            if ($cat === null || $cat['type'] === 'spp') {
                $errors[$key] = 'Tarif massal hanya untuk kategori Antar Jemput dan Lain-lain.';
                continue;
            }
            $tmp = [];
            $amount = self::cleanOptionalAmount($row['amount'] ?? '', 'amount', 'Nominal tarif', $tmp);
            if ($tmp) {
                $errors[$key] = $tmp['amount'];
                continue;
            }
            $current = $kind === 'preset' ? $old['amount'] : $old['default_amount'];
            if ($amount === $current) {
                continue;
            }
            $plan[] = ['kind' => $kind, 'id' => $id, 'old' => $old, 'cat' => $cat, 'from' => $current, 'to' => $amount];
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali nominal tarif yang ditandai.'];
        }
        if ($plan === []) {
            return ['ok' => true, 'dry_run' => $dry, 'changed' => 0, 'students' => 0, 'details' => []];
        }

        $run = static function () use ($plan, $syncStudents, $dry): array {
            $students = 0;
            $details  = [];
            foreach ($plan as $it) {
                $label = $it['kind'] === 'preset' ? $it['cat']['name'] . ' — ' . $it['old']['name'] : $it['cat']['name'] . ' (nominal dasar)';
                $n = 0;
                if ($syncStudents && $it['kind'] === 'preset' && $it['to'] !== null) {
                    $cond = "f.category_code = ? AND f.description = ? AND f.amount <> ? AND s.deleted_at IS NULL AND s.status = 'aktif'";
                    $par  = [$it['old']['category_code'], $it['old']['name'], $it['to']];
                    $n = (int) Database::fetchValue("SELECT COUNT(*) FROM student_fees f JOIN students s ON s.id = f.student_id WHERE {$cond}", $par);
                    if (!$dry && $n > 0) {
                        Database::execute(
                            "UPDATE student_fees f JOIN students s ON s.id = f.student_id SET f.amount = ?, f.updated_by = ? WHERE {$cond}",
                            [$it['to'], Auth::id(), $it['old']['category_code'], $it['old']['name'], $it['to']]
                        );
                    }
                }
                $students += $n;
                if (!$dry) {
                    if ($it['kind'] === 'preset') {
                        PaymentPreset::setAmount($it['id'], $it['to']);
                    } else {
                        Database::execute('UPDATE payment_categories SET default_amount = ? WHERE id = ?', [$it['to'], $it['id']]);
                        PaymentCategory::flush();
                    }
                }
                $details[] = ['label' => $label, 'from' => $it['from'], 'to' => $it['to'], 'students' => $n];
            }
            if (!$dry) {
                SyncState::bump('master', 'students');
                $parts = array_map(static fn (array $d): string => $d['label'] . ': ' . ($d['from'] ? rupiah($d['from']) : 'kosong') . ' → ' . ($d['to'] ? rupiah($d['to']) : 'kosong')
                    . ($d['students'] ? ' (+' . $d['students'] . ' tarif santri)' : ''), $details);
                AuditLog::record('Mengubah tarif massal', self::MODULE, null, count($details) . ' tarif — ' . implode('; ', $parts) . '. Tagihan lama tidak berubah.');
            }
            return ['changed' => count($details), 'students' => $students, 'details' => $details];
        };

        $result = $dry ? $run() : Database::transaction($run);
        return ['ok' => true, 'dry_run' => $dry] + $result;
    }

    /* ---------- Jenjang ---------- */

    /** Jenjang + pemakaiannya + pratinjau tangga kelas, untuk tabel Master Data. */
    public static function levelRows(): array
    {
        $usage = Level::usage();
        $rows  = [];
        foreach (Level::all() as $code => $l) {
            $u = $usage[$code] ?? ['students' => 0, 'active' => 0, 'tx' => 0, 'batches' => 0, 'next_from' => []];
            $next = $l['next_code'] !== null ? Level::find($l['next_code']) : null;
            $rows[] = $l + [
                'kind_label' => Level::KINDS[$l['kind']] ?? $l['kind'],
                'classes'    => Level::defaultFor($l),
                'next_name'  => $next['name'] ?? null,
                'students'   => $u['students'],
                'active_students' => $u['active'],
                'tx'         => $u['tx'],
                'next_from'  => $u['next_from'],
                'can_delete' => $u['students'] === 0 && $u['tx'] === 0 && $u['batches'] === 0 && $u['next_from'] === [] && count(Level::all()) > 1,
            ];
        }
        return $rows;
    }

    public static function createLevel(array $in, array $actor): array
    {
        [$d, $errors] = self::cleanLevel($in, null);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['sort_order'] = $d['sort_order'] ?? Level::nextSort();
        try {
            Database::transaction(static function () use ($d): void {
                Level::insert($d);
                SyncState::bump('master');
                AuditLog::record('Menambahkan jenjang', self::MODULE, $d['code'], $d['name'] . ' — ' . self::levelRule($d));
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['code' => 'Kode atau nama jenjang sudah dipakai.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true];
    }

    public static function updateLevel(int $id, array $in, array $actor): array
    {
        $old = Level::findById($id);
        if ($old === null) {
            return ['ok' => false, 'notfound' => true];
        }
        [$d, $errors] = self::cleanLevel($in, $old);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d['sort_order'] = $d['sort_order'] ?? $old['sort_order'];

        $notes = [];
        if ($old['name'] !== $d['name']) { $notes[] = 'Nama: ' . $old['name'] . ' → ' . $d['name']; }
        if ($old['kind'] !== $d['kind'] || $old['grades'] !== $d['grades'] || implode(',', $old['sections']) !== $d['sections']) { $notes[] = 'Aturan kelas: ' . self::levelRule($old) . ' → ' . self::levelRule($d); }
        if ($old['next_code'] !== $d['next_code']) { $notes[] = 'Setelah kelas terakhir: ' . ($old['next_code'] ?? 'lulus') . ' → ' . ($d['next_code'] ?? 'lulus'); }
        if (($old['print_name'] ?? '') !== ($d['print_name'] ?? '')) { $notes[] = 'Nama cetak: ' . ($old['print_name'] ?? '-') . ' → ' . ($d['print_name'] ?? '-'); }
        if ($old['sort_order'] !== $d['sort_order']) { $notes[] = 'Urutan: ' . $old['sort_order'] . ' → ' . $d['sort_order']; }
        if ($old['is_active'] !== $d['is_active']) { $notes[] = $d['is_active'] ? 'diaktifkan' : 'dinonaktifkan'; }

        try {
            Database::transaction(static function () use ($id, $d, $old, $notes): void {
                Level::update($id, $d);
                SyncState::bump('master', 'students');
                if ($notes) {
                    AuditLog::record('Mengubah jenjang', self::MODULE, $old['code'], $old['name'] . ': ' . implode('; ', $notes));
                }
            });
        } catch (PDOException $e) {
            if (self::isDuplicate($e)) {
                return ['ok' => false, 'errors' => ['name' => 'Nama jenjang sudah dipakai.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $e;
        }
        return ['ok' => true];
    }

    public static function deleteLevel(int $id, array $actor): array
    {
        $l = Level::findById($id);
        if ($l === null) {
            return ['ok' => false, 'notfound' => true];
        }
        $u = Level::usage()[$l['code']] ?? ['students' => 0, 'tx' => 0, 'batches' => 0, 'next_from' => []];
        if ($u['students'] > 0 || $u['tx'] > 0 || $u['batches'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Jenjang ini sudah dipakai santri, tabungan, atau kenaikan kelas, jadi tidak dapat dihapus. Nonaktifkan saja agar tidak muncul untuk data baru.'];
        }
        if ($u['next_from']) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Jenjang ini menjadi jenjang tujuan dari ' . implode(', ', $u['next_from']) . '. Ubah dulu aturan "setelah kelas terakhir" jenjang tersebut.'];
        }
        if (count(Level::all()) <= 1) {
            return ['ok' => false, 'message' => 'Jenjang terakhir tidak dapat dihapus.'];
        }
        Database::transaction(static function () use ($id, $l): void {
            Level::delete($id);
            SyncState::bump('master');
            AuditLog::record('Menghapus jenjang', self::MODULE, $l['code'], $l['name']);
        });
        return ['ok' => true];
    }

    /* ---------- Kelas ---------- */

    public const MAX_CAPACITY = 999;

    /**
     * Seluruh kelas per jenjang: yang dibentuk aturan jenjang + yang dipakai santri + yang terdaftar di tabel kelas,
     * beserta wali kelas, kapasitas, dan jumlah santri. Dipakai tabel tab "Kelas".
     */
    public static function classRows(): array
    {
        $heads = ClassRoom::headcounts();
        $used  = Student::classes();
        $rows  = [];
        foreach (Level::all() as $code => $l) {
            $names = array_merge(Level::defaultFor($l), $used[$code] ?? []);
            foreach (ClassRoom::all() as $c) {
                if ($c['jenjang'] === $code) {
                    $names[] = $c['kelas'];
                }
            }
            $names = array_values(array_unique($names));
            $rank  = array_flip($l['kind'] === 'label' ? $l['labels'] : []);
            usort($names, static function (string $a, string $b) use ($rank): int {
                return (($rank[$a] ?? PHP_INT_MAX) <=> ($rank[$b] ?? PHP_INT_MAX)) ?: ((int) $a <=> (int) $b) ?: strnatcasecmp($a, $b);
            });
            foreach ($names as $k) {
                $meta = ClassRoom::find($code, $k);
                $h    = $heads[ClassRoom::key($code, $k)] ?? ['active' => 0, 'total' => 0];
                if (($meta['is_hidden'] ?? false) && $h['total'] === 0) {
                    continue; // sudah dihapus dari daftar
                }
                $rows[] = [
                    'id'            => $meta['id'] ?? null,
                    'jenjang'       => $code,
                    'jenjang_name'  => $l['name'],
                    'kelas'         => $k,
                    'homeroom'      => $meta['homeroom'] ?? null,
                    'capacity'      => $meta['capacity'] ?? null,
                    'note'          => $meta['note'] ?? null,
                    'is_active'     => $meta['is_active'] ?? true,
                    'in_rule'       => ClassLadder::parse($code, $k) !== null,
                    'students'      => $h['total'],
                    'active_students' => $h['active'],
                    'can_delete'    => $h['total'] === 0,
                ];
            }
        }
        return $rows;
    }

    /**
     * Simpan data satu kelas (tambah atau ubah — kunci jenjang + kelas). Kelas harus dikenali aturan Master Jenjang.
     * @return array{ok:bool, errors?:array<string,string>, message?:string, created?:bool}
     */
    public static function saveClass(array $in, array $actor): array
    {
        $e = [];
        $jenjang = strtoupper(trim((string) ($in['jenjang'] ?? '')));
        if (!Level::exists($jenjang)) {
            $e['jenjang'] = 'Jenjang wajib dipilih.';
        }
        $kelas = mb_strtoupper(self::squish((string) ($in['kelas'] ?? '')));
        $old   = null;
        if ($kelas === '') {
            $e['kelas'] = 'Nama kelas wajib diisi.';
        } elseif (mb_strlen($kelas) > 20 || !preg_match('/^[A-Z0-9][A-Z0-9 .\-\/]*$/', $kelas)) {
            $e['kelas'] = 'Kelas hanya boleh huruf, angka, spasi, titik, atau tanda hubung (maks. 20 karakter).';
        } elseif (!isset($e['jenjang'])) {
            $old = ClassRoom::find($jenjang, $kelas);
            if ($old === null && ClassLadder::parse($jenjang, $kelas) === null) {
                $sample = array_slice(Level::defaultFor(Level::find($jenjang)), 0, 6);
                $e['kelas'] = 'Kelas ' . $kelas . ' tidak dikenal di jenjang ' . $jenjang . ' (mis. ' . implode(', ', $sample) . '). Aturan kelas diatur di tab Jenjang.';
            }
        }

        $homeroom = self::squish((string) ($in['homeroom'] ?? ''));
        if (mb_strlen($homeroom) > 100) {
            $e['homeroom'] = 'Nama wali kelas maksimal 100 karakter.';
        }
        $capRaw = trim((string) ($in['capacity'] ?? ''));
        $cap    = null;
        if ($capRaw !== '') {
            if (!ctype_digit($capRaw) || (int) $capRaw < 1 || (int) $capRaw > self::MAX_CAPACITY) {
                $e['capacity'] = 'Kapasitas harus angka 1–' . self::MAX_CAPACITY . ' (kosong = tanpa batas).';
            } else {
                $cap = (int) $capRaw;
            }
        }
        $note = self::squish((string) ($in['note'] ?? ''));
        if (mb_strlen($note) > 150) {
            $e['note'] = 'Catatan maksimal 150 karakter.';
        }
        $active = !array_key_exists('is_active', $in) ? ($old['is_active'] ?? true) : filter_var($in['is_active'], FILTER_VALIDATE_BOOLEAN);

        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }
        $d = ['jenjang' => $jenjang, 'kelas' => $kelas, 'homeroom' => $homeroom === '' ? null : $homeroom, 'capacity' => $cap,
              'note' => $note === '' ? null : $note, 'is_active' => (bool) $active];

        $notes = [];
        if ($old === null) {
            $notes[] = 'dibuat' . ($d['homeroom'] ? ', wali kelas ' . $d['homeroom'] : '') . ($cap ? ', kapasitas ' . $cap : '') . ($active ? '' : ', nonaktif');
        } else {
            if (($old['homeroom'] ?? '') !== ($d['homeroom'] ?? '')) { $notes[] = 'Wali kelas: ' . ($old['homeroom'] ?? '-') . ' → ' . ($d['homeroom'] ?? '-'); }
            if ($old['capacity'] !== $cap) { $notes[] = 'Kapasitas: ' . ($old['capacity'] ?? 'tanpa batas') . ' → ' . ($cap ?? 'tanpa batas'); }
            if (($old['note'] ?? '') !== ($d['note'] ?? '')) { $notes[] = 'Catatan diubah'; }
            if ($old['is_active'] !== $d['is_active']) { $notes[] = $d['is_active'] ? 'diaktifkan' : 'dinonaktifkan'; }
        }
        try {
            Database::transaction(static function () use ($old, $d, $notes): void {
                if ($old === null) {
                    ClassRoom::insert($d);
                } else {
                    ClassRoom::update($old['id'], $d);
                    if ($old['is_hidden']) {
                        ClassRoom::unhide($old['id']); // kelas yang pernah dihapus ditambahkan lagi
                    }
                }
                SyncState::bump('master', 'students');
                if ($notes) {
                    AuditLog::record($old === null ? 'Menambahkan kelas' : 'Mengubah kelas', self::MODULE, $d['jenjang'] . ' ' . $d['kelas'], implode('; ', $notes));
                }
            });
        } catch (PDOException $ex) {
            if (self::isDuplicate($ex)) {
                return ['ok' => false, 'errors' => ['kelas' => 'Kelas ini sudah terdaftar.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $ex;
        }
        return ['ok' => true, 'created' => $old === null];
    }

    /** Hapus kelas lewat id barisnya (tabel kelas). */
    public static function deleteClass(int $id, array $actor): array
    {
        $c = ClassRoom::findById($id);
        if ($c === null) {
            return ['ok' => false, 'notfound' => true];
        }
        return self::removeClass($c['jenjang'], $c['kelas'], $actor);
    }

    /**
     * Hapus kelas dari daftar. Kelas tambahan (di luar aturan jenjang) dihapus barisnya; kelas bentukan aturan jenjang
     * disembunyikan (aturan jenjang tidak diubah) dan dapat ditambahkan lagi lewat "Tambah Kelas". Kelas yang masih
     * dipakai santri tidak boleh dihapus.
     */
    public static function removeClass(string $jenjang, string $kelas, array $actor): array
    {
        $jenjang = strtoupper(trim($jenjang));
        $kelas   = mb_strtoupper(self::squish($kelas));
        $row     = ClassRoom::find($jenjang, $kelas);
        $inRule  = Level::exists($jenjang) && ClassLadder::parse($jenjang, $kelas) !== null;
        if ($kelas === '' || ($row === null && !$inRule)) {
            return ['ok' => false, 'notfound' => true];
        }
        $n = (int) Database::fetchValue("SELECT COUNT(*) FROM students WHERE deleted_at IS NULL AND status <> 'alumni' AND jenjang = ? AND kelas = ?", [$jenjang, $kelas]);
        if ($n > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Kelas ini masih dipakai ' . $n . ' santri, jadi tidak dapat dihapus. Pindahkan santrinya dulu, atau nonaktifkan kelasnya.'];
        }
        if ($inRule) {
            ClassRoom::ensureHiddenColumn();
        }
        Database::transaction(static function () use ($row, $inRule, $jenjang, $kelas): void {
            if ($inRule) {
                ClassRoom::hide($jenjang, $kelas);
            } else {
                ClassRoom::delete($row['id']);
            }
            SyncState::bump('master', 'students');
            AuditLog::record('Menghapus kelas', self::MODULE, $jenjang . ' ' . $kelas, 'Kelas dihapus dari daftar');
        });
        return ['ok' => true];
    }

    /** Ringkasan aturan untuk audit: "Bernomor 1–6" / "TK A, TK B". */
    private static function levelRule(array $l): string
    {
        if ($l['kind'] !== 'angka') {
            return implode(', ', Level::splitLabels((string) $l['grades']));
        }
        $sec = is_array($l['sections'] ?? null) ? $l['sections'] : Level::splitSections((string) ($l['sections'] ?? ''));
        return 'kelas 1–' . (int) $l['grades'] . ($sec ? ', rombel ' . implode('/', $sec) : ', rombel bebas');
    }

    /** @return array{0:array,1:array<string,string>} */
    private static function cleanLevel(array $in, ?array $existing): array
    {
        $e = [];

        if ($existing === null) {
            $code = strtoupper(preg_replace('/\s+/', '', (string) ($in['code'] ?? '')));
            if (!preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $code)) {
                $e['code'] = 'Kode 2–10 karakter: huruf dan angka, diawali huruf (mis. SMP).';
            } elseif (Level::exists($code)) {
                $e['code'] = 'Kode jenjang sudah dipakai.';
            }
        } else {
            $code = $existing['code'];
        }

        $name = self::squish((string) ($in['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            $e['name'] = 'Nama jenjang 2–60 karakter.';
        } elseif (Database::fetchValue('SELECT 1 FROM levels WHERE name = ? AND id <> ? LIMIT 1', [$name, $existing['id'] ?? 0])) {
            $e['name'] = 'Nama jenjang sudah dipakai.';
        }

        $kind = (string) ($existing['kind'] ?? '');
        $kind = isset($in['kind']) ? (string) $in['kind'] : $kind;
        if (!isset(Level::KINDS[$kind])) {
            $e['kind'] = 'Pilih bentuk kelas.';
        }

        $grades = '';
        if ($kind === 'angka') {
            $n = (string) ($in['grades'] ?? '');
            if (!preg_match('/^\d{1,2}$/', $n) || (int) $n < 1 || (int) $n > Level::MAX_GRADES) {
                $e['grades'] = 'Jumlah tingkat harus angka 1–' . Level::MAX_GRADES . '.';
            } else {
                $grades = (string) (int) $n;
            }
        } elseif ($kind === 'label') {
            $labels = Level::splitLabels((string) ($in['grades'] ?? ''));
            if ($labels === [] || count($labels) > Level::MAX_GRADES) {
                $e['grades'] = 'Isi 1–' . Level::MAX_GRADES . ' nama kelas, dipisah koma (mis. TK A, TK B).';
            } else {
                foreach ($labels as $lb) {
                    if (mb_strlen($lb) > 20 || !preg_match('/^[A-Z0-9][A-Z0-9 .\-\/]*$/u', $lb)) {
                        $e['grades'] = 'Nama kelas "' . $lb . '" tidak valid (huruf/angka, maks. 20 karakter).';
                        break;
                    }
                }
                $grades = implode(',', $labels);
            }
        }

        $sections = '';
        if ($kind === 'angka') {
            $rawSec = trim((string) ($in['sections'] ?? ''));
            $list   = Level::splitSections($rawSec);
            $given  = array_filter(array_map('trim', explode(',', $rawSec)), static fn (string $p): bool => $p !== '');
            if (count($list) !== count(array_unique(array_map('strtoupper', $given)))) {
                $e['sections'] = 'Rombel hanya huruf A–Z (maks. 3 huruf per rombel), dipisah koma (mis. A, B, C).';
            } elseif (count($list) > Level::MAX_SECTIONS) {
                $e['sections'] = 'Maksimal ' . Level::MAX_SECTIONS . ' rombel.';
            } else {
                $sections = implode(',', $list);
            }
        }

        $next = trim((string) ($in['next_code'] ?? ''));
        $next = $next === '' ? null : strtoupper($next);
        if ($next !== null) {
            if ($next === $code) {
                $e['next_code'] = 'Jenjang tujuan tidak boleh sama dengan jenjang ini.';
            } elseif (!Level::exists($next)) {
                $e['next_code'] = 'Jenjang tujuan tidak dikenal.';
            } else {
                for ($cur = $next, $i = 0; $cur !== null && $i < 20; $i++) { // cegah putaran: A → B → A
                    if ($cur === $code) {
                        $e['next_code'] = 'Jenjang tujuan membentuk putaran (jenjang itu sudah menuju jenjang ini).';
                        break;
                    }
                    $cur = Level::find($cur)['next_code'] ?? null;
                }
            }
        }

        $print = self::squish((string) ($in['print_name'] ?? ''));
        if (mb_strlen($print) > 60) {
            $e['print_name'] = 'Nama cetak maksimal 60 karakter.';
        }
        $sort   = self::cleanSort($in['sort_order'] ?? '', $e);
        $active = !array_key_exists('is_active', $in) ? ($existing['is_active'] ?? true) : filter_var($in['is_active'], FILTER_VALIDATE_BOOLEAN);
        if ($existing !== null && !$active && $existing['is_active']) {
            $others = array_filter(Level::all(), static fn (array $l): bool => $l['is_active'] && $l['code'] !== $code);
            if ($others === []) {
                $e['is_active'] = 'Minimal satu jenjang harus tetap aktif.';
            }
        }

        // Aturan kelas baru tidak boleh membuat kelas santri yang tadinya dikenali menjadi tidak dikenali.
        $oldSections = implode(',', $existing['sections'] ?? []);
        if ($existing !== null && $kind !== '' && $grades !== '' && ($kind !== $existing['kind'] || $grades !== $existing['grades'] || $sections !== $oldSections) && !isset($e['grades']) && !isset($e['sections'])) {
            $probe = ['kind' => $kind, 'grades' => $grades, 'labels' => $kind === 'label' ? explode(',', $grades) : [], 'count' => $kind === 'angka' ? (int) $grades : count(explode(',', $grades)), 'sections' => $kind === 'angka' ? explode(',', $sections === '' ? '' : $sections) : []];
            $probe['sections'] = array_values(array_filter($probe['sections'], static fn (string $s): bool => $s !== ''));
            $broken = [];
            foreach (Student::classes()[$code] ?? [] as $k) {
                if (ClassLadder::parseWith($existing, $k) !== null && ClassLadder::parseWith($probe, $k) === null) {
                    $broken[] = $k;
                }
            }
            if ($broken) {
                $key = $kind === 'angka' && $grades === $existing['grades'] && $kind === $existing['kind'] ? 'sections' : 'grades';
                $e[$key] = 'Aturan ini tidak cocok dengan kelas yang masih dipakai santri (' . implode(', ', array_slice($broken, 0, 4)) . '). Pindahkan santri tersebut dulu atau sesuaikan aturannya.';
            }
        }

        return [[
            'code' => $code, 'name' => $name, 'kind' => $kind, 'grades' => $grades, 'sections' => $sections, 'next_code' => $next,
            'print_name' => $print === '' ? null : $print, 'sort_order' => $sort, 'is_active' => (bool) $active,
        ], $e];
    }

    /* ---------- Tahun ajaran ---------- */

    /** Tahun ajaran + pemakaiannya, untuk tabel Master Data. */
    public static function yearRows(): array
    {
        $usage = AcademicYear::all() ? AcademicYear::usage() : [];
        $rows  = [];
        foreach (AcademicYear::all() as $label => $y) {
            $u = $usage[$label] ?? ['batches' => 0, 'history' => 0, 'alumni' => 0];
            $rows[] = $y + [
                'batches'    => $u['batches'],
                'history'    => $u['history'],
                'alumni'     => $u['alumni'],
                'can_delete' => !$y['is_active'] && $u['batches'] === 0 && $u['history'] === 0 && $u['alumni'] === 0,
            ];
        }
        return $rows;
    }

    public static function createYear(array $in, array $actor): array
    {
        $e = [];
        $start = (string) ($in['start_year'] ?? '');
        $max   = (int) date('Y') + 2;
        if (!preg_match('/^\d{4}$/', $start) || (int) $start < 2000 || (int) $start > $max) {
            $e['start_year'] = 'Tahun mulai harus 2000–' . $max . ' (mis. 2026 untuk 2026/2027).';
        }
        $dates = self::cleanDates($in, $e, (int) $start);
        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }
        $label = ClassLadder::yearLabel((int) $start);
        if (AcademicYear::exists($label)) {
            return ['ok' => false, 'errors' => ['start_year' => 'Tahun ajaran ' . $label . ' sudah ada.'], 'message' => 'Periksa kembali isian Anda.'];
        }
        try {
            Database::transaction(static function () use ($label, $start, $dates): void {
                AcademicYear::insert(['label' => $label, 'start_year' => (int) $start] + $dates);
                SyncState::bump('master');
                AuditLog::record('Menambahkan tahun ajaran', self::MODULE, $label, 'TA ' . $label);
            });
        } catch (PDOException $ex) {
            if (self::isDuplicate($ex)) {
                return ['ok' => false, 'errors' => ['start_year' => 'Tahun ajaran ' . $label . ' sudah ada.'], 'message' => 'Periksa kembali isian Anda.'];
            }
            throw $ex;
        }
        return ['ok' => true];
    }

    public static function updateYear(int $id, array $in, array $actor): array
    {
        $y = AcademicYear::findById($id);
        if ($y === null) {
            return ['ok' => false, 'notfound' => true];
        }
        $e = [];
        $dates = self::cleanDates($in, $e, $y['start_year']);
        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }
        if ((string) $y['start_date'] !== $dates['start_date'] || (string) $y['end_date'] !== $dates['end_date']) {
            Database::transaction(static function () use ($id, $y, $dates): void {
                AcademicYear::update($id, $dates);
                SyncState::bump('master');
                AuditLog::record('Mengubah tahun ajaran', self::MODULE, $y['label'], 'TA ' . $y['label'] . ': ' . $dates['start_date'] . ' s/d ' . $dates['end_date']);
            });
        }
        return ['ok' => true];
    }

    /** Jadikan tahun ajaran ini yang aktif (berjalan); tahun ajaran aktif sebelumnya otomatis tidak aktif. */
    public static function activateYear(int $id, array $actor): array
    {
        $y = AcademicYear::findById($id);
        if ($y === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if (!$y['is_active']) {
            $prev = AcademicYear::activeLabel();
            Database::transaction(static function () use ($id, $y, $prev): void {
                AcademicYear::activate($id);
                SyncState::bump('master');
                AuditLog::record('Mengaktifkan tahun ajaran', self::MODULE, $y['label'], 'TA aktif: ' . ($prev ?? '-') . ' → ' . $y['label']);
            });
        }
        return ['ok' => true];
    }

    public static function deleteYear(int $id, array $actor): array
    {
        $y = AcademicYear::findById($id);
        if ($y === null) {
            return ['ok' => false, 'notfound' => true];
        }
        $u = AcademicYear::usage()[$y['label']] ?? ['batches' => 0, 'history' => 0, 'alumni' => 0];
        if ($y['is_active']) {
            return ['ok' => false, 'message' => 'Tahun ajaran aktif tidak dapat dihapus. Aktifkan tahun ajaran lain lebih dulu.'];
        }
        if ($u['batches'] + $u['history'] + $u['alumni'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Tahun ajaran ini sudah dipakai pada kenaikan kelas atau data alumni, jadi tidak dapat dihapus agar riwayat tetap utuh.'];
        }
        Database::transaction(static function () use ($id, $y): void {
            AcademicYear::delete($id);
            SyncState::bump('master');
            AuditLog::record('Menghapus tahun ajaran', self::MODULE, $y['label'], 'TA ' . $y['label']);
        });
        return ['ok' => true];
    }

    /** Tanggal mulai/selesai opsional; bawaan 1 Juli – 30 Juni. @return array{start_date:string,end_date:string} */
    private static function cleanDates(array $in, array &$e, int $startYear): array
    {
        $parse = static function (mixed $v): ?string {
            $v = trim((string) $v);
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return ($d && $d->format('Y-m-d') === $v) ? $v : null;
        };
        $sRaw = trim((string) ($in['start_date'] ?? ''));
        $eRaw = trim((string) ($in['end_date'] ?? ''));
        $s = $sRaw === '' ? $startYear . '-07-01' : $parse($sRaw);
        $en = $eRaw === '' ? ($startYear + 1) . '-06-30' : $parse($eRaw);
        if ($s === null) { $e['start_date'] = 'Tanggal mulai tidak valid.'; }
        if ($en === null) { $e['end_date'] = 'Tanggal selesai tidak valid.'; }
        if ($s !== null && $en !== null && $en <= $s) { $e['end_date'] = 'Tanggal selesai harus setelah tanggal mulai.'; }
        return ['start_date' => (string) $s, 'end_date' => (string) $en];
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
        $note   = array_key_exists('note', $in) ? self::squish((string) $in['note']) : (string) ($existing['note'] ?? '');
        if (mb_strlen($note) > 150) {
            $e['note'] = 'Keterangan maksimal 150 karakter.';
        }

        return [['category_code' => $code, 'name' => $name, 'amount' => $amount, 'note' => $note === '' ? null : $note, 'sort_order' => $sort, 'is_active' => $active], $e];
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
