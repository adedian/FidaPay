<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\SyncState;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/** Pelanggaran aturan bisnis di dalam transaksi DB: memicu rollback, lalu diubah menjadi respons 422/404. */
final class InvoiceRuleException extends RuntimeException
{
    public function __construct(public array $errors, string $message, public bool $notFound = false)
    {
        parent::__construct($message);
    }
}

/**
 * Aturan bisnis TAGIHAN: kewajiban pembayaran santri (SPP, Antar Jemput, Lain-lain). Tagihan hanya mencatat kewajiban;
 * uang yang diterima dicatat di modul Pembayaran (ReceiptService). Terbayar/sisa/status selalu dihitung dari detail
 * pembayaran, tidak disimpan. Semua penulisan memakai transaksi database + penguncian baris dan dicatat ke Audit Log.
 */
final class InvoiceService
{
    public const PER_PAGE = [10, 25, 50];

    /** @param array{id:int,name:string} $actor */
    public static function create(array $in, array $actor): array
    {
        $studentId = $in['student_id'] ?? null;
        $errors = [];
        if (!is_numeric($studentId) || (int) $studentId < 1) {
            $errors['student_id'] = 'Nama santri wajib dipilih dari data santri.';
        }
        [$d, $e] = self::clean($in, null);
        $errors += $e;
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            $id = Database::transaction(function () use ($d, $studentId, $actor): int {
                $student = Invoice::lockStudent((int) $studentId); // serialisasi per santri (mencegah tagihan ganda)
                if ($student === null) {
                    throw new InvoiceRuleException(['student_id' => 'Santri tidak ditemukan.'], 'Santri tidak ditemukan.');
                }
                if ($student['status'] !== 'aktif') {
                    $msg = $student['status'] === 'alumni'
                        ? 'Santri ini sudah lulus (alumni) dan tidak dapat menerima tagihan baru.'
                        : 'Santri nonaktif tidak dapat menerima tagihan baru.';
                    throw new InvoiceRuleException(['student_id' => $msg], $msg);
                }
                self::assertNotDuplicate($d, (int) $student['id'], 0);

                $code = Invoice::nextCode($d['date']);
                $pid  = Invoice::insertHeader([
                    'code' => $code, 'student_id' => (int) $student['id'], 'date' => $d['date'],
                    'jenjang' => $student['jenjang'], 'kelas' => $student['kelas'], 'notes' => null, 'created_by' => $actor['id'],
                ]);
                $itemId = Invoice::insertItem($pid, $d, Invoice::dupKey($d['category'], (int) $student['id'], $d['period_month'], $d['period_year'], $d['description']));

                SyncState::bump('payments');
                AuditLog::record(
                    'Menambahkan tagihan', 'Tagihan', $code,
                    $student['name'] . ' — ' . self::label($d) . ' — ' . rupiah($d['amount_due']) . ', jatuh tempo ' . tanggal_id($d['due_date'], true),
                    $actor
                );
                return $itemId;
            });
        } catch (InvoiceRuleException $e) {
            return ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            if (self::isDuplicateKey($e)) {
                return ['ok' => false, 'errors' => [], 'message' => 'Tagihan yang sama baru saja dibuat oleh pengguna lain. Muat ulang halaman lalu periksa kembali.'];
            }
            throw $e;
        }
        return ['ok' => true, 'invoice' => Invoice::find($id)];
    }

    /**
     * Ubah tagihan. Santri & kategori tetap. Nominal tagihan tidak boleh di bawah yang sudah dibayar.
     * Tanggal tagihan ikut kepala tagihan; pada kepala lama yang memuat tagihan lain, tanggal tidak diubah.
     */
    public static function update(int $id, array $in, array $actor): array
    {
        $head = Invoice::raw($id);
        if ($head === null) {
            return ['ok' => false, 'notfound' => true];
        }
        [$d, $errors] = self::clean($in, (string) $head['category']);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            Database::transaction(function () use ($id, $d, $actor): void {
                Invoice::lockItems([$id]);
                $old = Invoice::raw($id); // dibaca ulang SETELAH terkunci: total terbayar terkini
                if ($old === null) {
                    throw new InvoiceRuleException([], 'Tagihan tidak ditemukan atau sudah dihapus.', true);
                }
                $paid = (int) $old['paid'];
                if ($d['amount_due'] < $paid) {
                    $msg = 'Nominal tagihan tidak boleh kurang dari yang sudah dibayar (' . rupiah($paid) . ').';
                    throw new InvoiceRuleException(['amount_due' => $msg], $msg);
                }
                $studentId = (int) $old['student_id'];
                $d['category'] = (string) $old['category'];
                self::assertNotDuplicate($d, $studentId, $id);
                Invoice::updateItem($id, $d, Invoice::dupKey($d['category'], $studentId, $d['period_month'], $d['period_year'], $d['description']));

                $notes = [];
                if ((int) $old['amount_due'] !== $d['amount_due']) {
                    $notes[] = 'nominal ' . rupiah((int) $old['amount_due']) . ' → ' . rupiah($d['amount_due']);
                }
                if ((string) $old['due_date'] !== $d['due_date']) {
                    $notes[] = 'jatuh tempo ' . ($old['due_date'] ? tanggal_id((string) $old['due_date'], true) : '—') . ' → ' . tanggal_id($d['due_date'], true);
                }
                $oldLabel = self::label($old);
                if ($oldLabel !== self::label($d)) {
                    $notes[] = $oldLabel . ' → ' . self::label($d);
                }
                if ((string) $old['notes'] !== (string) ($d['notes'] ?? '')) {
                    $notes[] = 'keterangan diubah';
                }
                if ((string) $old['payment_date'] !== $d['date'] && Invoice::activeItemCount((int) $old['payment_id']) === 1) {
                    Invoice::updateHeader((int) $old['payment_id'], $d['date'], $actor['id']);
                    $notes[] = 'tanggal ' . tanggal_id((string) $old['payment_date'], true) . ' → ' . tanggal_id($d['date'], true);
                }
                SyncState::bump('payments');
                AuditLog::record('Mengubah tagihan', 'Tagihan', $old['payment_code'], $old['student_name'] . ' — ' . $oldLabel . ': ' . ($notes ? implode('; ', $notes) : 'tanpa perubahan data'), $actor);
            });
        } catch (InvoiceRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            if (self::isDuplicateKey($e)) {
                return ['ok' => false, 'errors' => [], 'message' => 'Tagihan yang sama baru saja dibuat oleh pengguna lain. Muat ulang halaman lalu periksa kembali.'];
            }
            throw $e;
        }
        return ['ok' => true, 'invoice' => Invoice::find($id)];
    }

    /** Hapus (soft delete) tagihan. Hanya bila belum ada pembayaran aktif; pembayaran harus dibatalkan lebih dulu. */
    public static function delete(int $id, array $actor): array
    {
        try {
            Database::transaction(function () use ($id, $actor): void {
                Invoice::lockItems([$id]);
                $it = Invoice::raw($id);
                if ($it === null) {
                    throw new InvoiceRuleException([], 'Tagihan tidak ditemukan atau sudah dihapus.', true);
                }
                if ((int) $it['paid'] > 0) {
                    $msg = 'Tagihan ini sudah dibayar ' . rupiah((int) $it['paid']) . ' dan tidak dapat dihapus. Batalkan dahulu transaksi pembayarannya di menu Pembayaran.';
                    throw new InvoiceRuleException(['id' => $msg], $msg);
                }
                Invoice::softDeleteItem($id);
                if (Invoice::activeItemCount((int) $it['payment_id']) === 0) {
                    Invoice::softDeleteHeader((int) $it['payment_id'], $actor['id']);
                }
                SyncState::bump('payments');
                AuditLog::record(
                    'Menghapus tagihan', 'Tagihan', $it['payment_code'],
                    $it['student_name'] . ' — ' . self::label($it) . ' — ' . rupiah((int) $it['amount_due']),
                    $actor
                );
            });
        } catch (InvoiceRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'message' => $e->getMessage()];
        }
        return ['ok' => true];
    }

    /* ---------- Baca ---------- */

    /** Parameter query klien -> filter aman (nilai tak sah diabaikan, bukan error). */
    public static function filtersFromQuery(array $q): array
    {
        $date = static function (mixed $v): string {
            $v = is_string($v) ? trim($v) : '';
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return ($d && $d->format('Y-m-d') === $v) ? $v : '';
        };
        $from = $date($q['from'] ?? '');
        $to   = $date($q['to'] ?? '');
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $month = (int) ($q['month'] ?? 0);
        $year  = (int) ($q['year'] ?? 0);
        $str   = static fn (string $k): string => is_string($q[$k] ?? null) ? $q[$k] : '';
        $sort  = in_array($str('sort'), ['date', 'code', 'name', 'due', 'paid', 'sisa', 'dued'], true) ? $str('sort') : 'date';
        $dir   = strtolower($str('dir') ?: ($sort === 'date' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc';
        $per   = (int) ($q['per_page'] ?? 25);

        return [
            'q'          => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $str('q'))), 0, 100),
            'category'   => PaymentCategory::exists($str('category')) ? $str('category') : '',
            'status'     => isset(Invoice::STATUSES[$str('status')]) ? $str('status') : '',
            'from'       => $from,
            'to'         => $to,
            'month'      => ($month >= 1 && $month <= 12) ? $month : 0,
            'year'       => ($year >= 2000 && $year <= 2100) ? $year : 0,
            'student_id' => max(0, (int) ($q['student_id'] ?? 0)),
            'sort'       => $sort,
            'dir'        => $dir,
            'page'       => max(1, (int) ($q['page'] ?? 1)),
            'per_page'   => in_array($per, self::PER_PAGE, true) ? $per : 25,
        ];
    }

    public static function listing(array $query): array
    {
        $rev = SyncState::revision(['payments', 'students']);
        $f   = self::filtersFromQuery($query);

        $res   = Invoice::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) {
            $f['page'] = $pages;
            $res = Invoice::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        }
        // Santri terpilih di kolom Cari (dropdown): dikirim agar kolom bisa diisi ulang saat halaman dibuka dengan ?student_id=
        $st = $f['student_id'] > 0 ? Student::find($f['student_id']) : null;
        return [
            'rev'     => $rev,
            'items'   => $res['items'],
            'total'   => $res['total'],
            'summary' => $res['summary'],
            'page'    => $f['page'],
            'pages'   => $pages,
            'filters' => $f,
            'options' => ['years' => Invoice::periodYears()],
            'student' => $st ? ['id' => $st['id'], 'name' => $st['name'], 'nis' => $st['nis'], 'code' => $st['code'], 'jenjang' => $st['jenjang'], 'kelas' => $st['kelas']] : null,
        ];
    }

    /** Tarif baku santri + tagihan yang sudah ada (untuk form: nominal otomatis & peringatan duplikat). */
    public static function studentSnapshot(int $studentId): array
    {
        $items = Invoice::forStudent($studentId);
        return [
            'fees'    => StudentFee::forStudents([$studentId])[$studentId] ?? [],
            'items'   => $items,
            'arrears' => array_values(array_filter($items, static fn (array $i): bool => $i['sisa'] > 0)),
        ];
    }

    /* ---------- Validasi & normalisasi ---------- */

    /**
     * Rapikan & validasi isian satu tagihan. $lockedCategory (mode ubah) memaksa kategori tetap.
     * @return array{0:array,1:array<string,string>}
     */
    private static function clean(array $in, ?string $lockedCategory): array
    {
        $e = [];
        $cat = $lockedCategory ?? (string) ($in['category'] ?? '');
        $def = PaymentCategory::find($cat);
        $d = [
            'category' => $cat, 'period_month' => null, 'period_year' => null, 'description' => null, 'notes' => null,
            'amount_due' => 0, 'date' => '', 'due_date' => '',
        ];
        if ($def === null) {
            $e['category'] = 'Kategori tagihan wajib dipilih.';
            return [$d, $e];
        }
        if ($lockedCategory === null && !$def['is_active']) {
            $e['category'] = 'Kategori "' . $def['name'] . '" sudah dinonaktifkan di Master Data.';
        }
        $type = $def['type'];

        if ($type !== 'lainnya') {
            $maxYear = (int) date('Y') + 2;
            $m = $in['period_month'] ?? null;
            $y = $in['period_year'] ?? null;
            if (!is_numeric($m) || (int) $m < 1 || (int) $m > 12 || (string) (int) $m !== (string) $m) {
                $e['period_month'] = $type === 'spp' ? 'Bulan SPP wajib dipilih.' : 'Periode (bulan) wajib dipilih.';
            } else {
                $d['period_month'] = (int) $m;
            }
            if (!is_numeric($y) || (string) (int) $y !== (string) $y || (int) $y < 2000 || (int) $y > $maxYear) {
                $e['period_year'] = 'Tahun tidak valid (2000–' . $maxYear . ').';
            } else {
                $d['period_year'] = (int) $y;
            }
        }

        $desc = self::squish($in['description'] ?? '');
        if ($type === 'spp') {
            $desc = '';
        } elseif ($type === 'lainnya' && $desc === '') {
            $e['description'] = 'Nama/jenis tagihan wajib diisi.';
        } elseif (mb_strlen($desc) > 150) {
            $e['description'] = 'Nama/jenis maksimal 150 karakter.';
        }
        $d['description'] = $desc !== '' ? $desc : null;

        $notes = self::squish($in['notes'] ?? '');
        if (mb_strlen($notes) > 255) {
            $e['notes'] = 'Keterangan maksimal 255 karakter.';
        }
        $d['notes'] = $notes !== '' ? $notes : null;

        $due = SavingsService::parseAmount($in['amount_due'] ?? '');
        if ($due === null || $due < 1) {
            $e['amount_due'] = 'Nominal tagihan harus lebih dari 0.';
        } elseif ($due > SavingsService::MAX_AMOUNT) {
            $e['amount_due'] = 'Nominal tagihan melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
        } else {
            $d['amount_due'] = $due;
        }

        $d['date'] = self::cleanDate($in['payment_date'] ?? '', 'payment_date', $e, 'Tanggal tagihan', date('Y-m-d', strtotime('+1 year')));
        $d['due_date'] = self::cleanDate($in['due_date'] ?? '', 'due_date', $e, 'Jatuh tempo', date('Y-m-d', strtotime('+5 years')));
        if ($d['date'] !== '' && $d['due_date'] !== '' && $d['due_date'] < $d['date']) {
            $e['due_date'] = 'Jatuh tempo tidak boleh sebelum tanggal tagihan.';
        }
        return [$d, $e];
    }

    /** @throws InvoiceRuleException bila tagihan SPP / antar jemput yang sama sudah ada (selain tagihan ini sendiri) */
    private static function assertNotDuplicate(array $d, int $studentId, int $exceptItemId): void
    {
        $key = Invoice::dupKey($d['category'], $studentId, $d['period_month'], $d['period_year'], $d['description']);
        if ($key === null) {
            return;
        }
        $dup = Invoice::findDuplicate($key, $exceptItemId);
        if ($dup !== null) {
            $msg = PaymentCategory::name($d['category']) . ' "' . Invoice::detailLabel($d['category'], $d['period_month'], $d['period_year'], $d['description'])
                 . '" untuk santri ini sudah ada pada tagihan ' . $dup['payment_code'] . '. Tidak boleh membuat tagihan ganda untuk periode yang sama.';
            throw new InvoiceRuleException(['period_month' => $msg], $msg);
        }
    }

    /** Label singkat tagihan dari baris mentah/hasil clean: "SPP Desember 2026". */
    private static function label(array $r): string
    {
        $m = isset($r['period_month']) ? (int) $r['period_month'] : null;
        $y = isset($r['period_year']) ? (int) $r['period_year'] : null;
        $detail = Invoice::detailLabel((string) $r['category'], $m ?: null, $y ?: null, $r['description'] ?? null);
        return trim(PaymentCategory::name((string) $r['category']) . ' ' . $detail);
    }

    private static function squish(mixed $v): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $v));
    }

    /** Tanggal Y-m-d antara 2000-01-01 dan $max. Mengisi $errors[$key] bila tidak sah; mengembalikan '' bila tidak sah. */
    private static function cleanDate(mixed $v, string $key, array &$errors, string $label, string $max): string
    {
        $date = self::squish($v);
        $dt   = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date === '') {
            $errors[$key] = $label . ' wajib diisi.';
        } elseif (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[$key] = $label . ' tidak valid.';
        } elseif ($date > $max) {
            $errors[$key] = $label . ' terlalu jauh ke depan.';
        } elseif ($date < '2000-01-01') {
            $errors[$key] = $label . ' terlalu lama.';
        } else {
            return $date;
        }
        return '';
    }

    private static function isDuplicateKey(PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
