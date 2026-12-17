<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentCategory;
use App\Models\StudentFee;
use App\Models\Student;
use App\Models\SyncState;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/** Pelanggaran aturan bisnis di dalam transaksi DB: memicu rollback, lalu diubah menjadi respons 422/404. */
final class PaymentRuleException extends RuntimeException
{
    public function __construct(public array $errors, string $message, public bool $notFound = false)
    {
        parent::__construct($message);
    }
}

/**
 * Aturan bisnis pembayaran. Satu transaksi = satu santri + beberapa komponen (SPP / antar jemput / lain-lain).
 * Nominal dibayar = jumlah riwayat cicilan (payment_installments); sisa & status selalu dihitung, tidak disimpan.
 * Semua penulisan memakai transaksi database + penguncian baris, dan dicatat ke Audit Log.
 */
final class PaymentService
{
    public const MAX_ITEMS = 20;
    public const PER_PAGE  = [10, 25, 50];

    /** @param array{id:int,name:string} $actor */
    public static function create(array $in, array $actor): array
    {
        [$d, $errors] = self::cleanHeader($in);
        $studentId = $in['student_id'] ?? null;
        if (!is_numeric($studentId) || (int) $studentId < 1) {
            $errors['student_id'] = 'Nama santri wajib dipilih dari data santri.';
        }
        [$items, $itemErrors] = self::cleanItems($in['items'] ?? null, (int) $studentId);
        $errors += $itemErrors;
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            $id = Database::transaction(function () use ($d, $items, $studentId, $actor): int {
                $student = Payment::lockStudent((int) $studentId); // serialisasi per santri (mencegah tagihan ganda)
                if ($student === null) {
                    throw new PaymentRuleException(['student_id' => 'Santri tidak ditemukan.'], 'Santri tidak ditemukan.');
                }
                if ($student['status'] !== 'aktif') {
                    $msg = $student['status'] === 'alumni'
                        ? 'Santri ini sudah lulus (alumni) dan tidak dapat menerima tagihan baru.'
                        : 'Santri nonaktif tidak dapat menerima tagihan baru.';
                    throw new PaymentRuleException(['student_id' => $msg], $msg);
                }

                // Cek duplikat terhadap data yang sudah ada (dalam kunci santri, jadi aman dari balapan)
                foreach ($items as $n => $it) {
                    self::assertNotDuplicate($it, (int) $student['id'], 0, $n);
                }

                $code = Payment::nextCode($d['date']);
                $pid  = Payment::insertPayment([
                    'code' => $code, 'student_id' => (int) $student['id'], 'date' => $d['date'],
                    'jenjang' => $student['jenjang'], 'kelas' => $student['kelas'], 'notes' => $d['notes'], 'created_by' => $actor['id'],
                ]);
                foreach ($items as $it) {
                    $itemId = Payment::insertItem($pid, $it, Payment::dupKey($it['category'], (int) $student['id'], $it['period_month'], $it['period_year'], $it['description']));
                    if ($it['amount_paid'] > 0) {
                        Payment::insertInstallment($itemId, $d['date'], $it['amount_paid'], null, $actor['id']);
                    }
                }

                SyncState::bump('payments');
                $due  = array_sum(array_column($items, 'amount_due'));
                $paid = array_sum(array_column($items, 'amount_paid'));
                AuditLog::record(
                    'Menambahkan pembayaran', 'Pembayaran', $code,
                    $student['name'] . ' — ' . count($items) . ' komponen (' . self::summarize($items) . ') — tagihan ' . rupiah($due) . ', dibayar ' . rupiah($paid),
                    $actor
                );
                return $pid;
            });
        } catch (PaymentRuleException $e) {
            return ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            if (self::isDuplicateKey($e)) {
                return ['ok' => false, 'errors' => [], 'message' => 'Tagihan yang sama baru saja dicatat oleh pengguna lain. Muat ulang halaman lalu periksa kembali.'];
            }
            throw $e;
        }

        return ['ok' => true, 'payment' => Payment::find($id)];
    }

    /**
     * Ubah transaksi. Santri tetap. Komponen berid = diperbarui (tagihan tidak boleh di bawah yang sudah dibayar);
     * komponen baru = ditambahkan (dengan pembayaran awal, bertanggal hari ini); komponen yang tidak dikirim = dihapus,
     * hanya bila belum ada pembayaran. Riwayat cicilan tidak pernah ditimpa (kelola dari halaman detail).
     */
    public static function update(int $id, array $in, array $actor): array
    {
        $head = Database::fetchOne('SELECT student_id FROM payments WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($head === null) {
            return ['ok' => false, 'notfound' => true];
        }
        [$d, $errors] = self::cleanHeader($in);
        [$items, $itemErrors] = self::cleanItems($in['items'] ?? null, (int) $head['student_id'], true);
        $errors += $itemErrors;
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            Database::transaction(function () use ($id, $d, $items, $actor): void {
                $pay = Payment::lockPayment($id);
                if ($pay === null) {
                    throw new PaymentRuleException([], 'Transaksi tidak ditemukan atau sudah dihapus.', true);
                }
                $studentId = (int) $pay['student_id'];
                $existing  = [];
                foreach (Payment::itemsRaw($id) as $r) {
                    $existing[(int) $r['id']] = $r;
                }

                $kept = [];
                foreach ($items as $it) {
                    if ($it['id'] !== null) {
                        $kept[$it['id']] = true;
                    }
                }
                $notes = [];

                // 1) komponen yang dibuang
                foreach ($existing as $itemId => $r) {
                    if (isset($kept[$itemId])) {
                        continue;
                    }
                    if ((int) $r['paid'] > 0) {
                        $msg = 'Komponen "' . self::itemLabel($r) . '" sudah memiliki pembayaran ' . rupiah((int) $r['paid'])
                             . ' dan tidak dapat dihapus. Hapus dahulu riwayat pembayarannya di halaman detail.';
                        throw new PaymentRuleException(['items' => $msg], $msg);
                    }
                    Payment::softDeleteItem($itemId);
                    $notes[] = 'hapus ' . self::itemLabel($r);
                }

                // 2) komponen yang diubah / ditambah
                foreach ($items as $n => $it) {
                    if ($it['id'] !== null) {
                        if (!isset($existing[$it['id']])) {
                            throw new PaymentRuleException(['items.' . $n => 'Komponen #' . ($n + 1) . ' tidak ditemukan. Muat ulang halaman.'], 'Komponen tidak ditemukan. Muat ulang halaman.');
                        }
                        $r = $existing[$it['id']];
                        if ($it['category'] !== $r['category']) { // kategori komponen yang sudah ada tidak dapat diganti
                            $msg = 'Komponen #' . ($n + 1) . ': kategori tidak dapat diubah. Hapus komponen lalu tambahkan kembali dengan kategori yang benar.';
                            throw new PaymentRuleException(['items.' . $n => $msg], $msg);
                        }
                        if ($it['amount_due'] < (int) $r['paid']) {
                            $msg = 'Komponen #' . ($n + 1) . ' (' . self::itemLabel($r) . '): tagihan tidak boleh kurang dari yang sudah dibayar (' . rupiah((int) $r['paid']) . ').';
                            throw new PaymentRuleException(['items.' . $n => $msg], $msg);
                        }
                        self::assertNotDuplicate($it, $studentId, $it['id'], $n);
                        Payment::updateItem($it['id'], $it, Payment::dupKey($it['category'], $studentId, $it['period_month'], $it['period_year'], $it['description']));
                        if (self::itemChanged($r, $it)) {
                            $notes[] = 'ubah ' . self::itemLabel($r) . ' → ' . self::itemLabel($it) . ' ' . rupiah($it['amount_due']);
                        }
                    } else {
                        self::assertNotDuplicate($it, $studentId, 0, $n);
                        $newId = Payment::insertItem($id, $it, Payment::dupKey($it['category'], $studentId, $it['period_month'], $it['period_year'], $it['description']));
                        if ($it['amount_paid'] > 0) {
                            Payment::insertInstallment($newId, date('Y-m-d'), $it['amount_paid'], null, $actor['id']);
                        }
                        $notes[] = 'tambah ' . self::itemLabel($it) . ' ' . rupiah($it['amount_due']);
                    }
                }

                if ((string) $pay['payment_date'] !== $d['date']) {
                    $notes[] = 'tanggal ' . tanggal_id((string) $pay['payment_date'], true) . ' → ' . tanggal_id($d['date'], true);
                }
                if ((string) ($pay['notes'] ?? '') !== (string) ($d['notes'] ?? '')) {
                    $notes[] = 'keterangan diubah';
                }
                Payment::updatePayment($id, $d['date'], $d['notes'], $actor['id']);

                SyncState::bump('payments');
                $name = (string) Database::fetchValue('SELECT name FROM students WHERE id = ?', [$studentId]);
                AuditLog::record('Mengubah pembayaran', 'Pembayaran', $pay['payment_code'], $name . ': ' . ($notes ? implode('; ', $notes) : 'tanpa perubahan data'), $actor);
            });
        } catch (PaymentRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            if (self::isDuplicateKey($e)) {
                return ['ok' => false, 'errors' => [], 'message' => 'Tagihan yang sama baru saja dicatat oleh pengguna lain. Muat ulang halaman lalu periksa kembali.'];
            }
            throw $e;
        }

        return ['ok' => true, 'payment' => Payment::find($id)];
    }

    /** Batalkan (soft delete) transaksi beserta komponennya. Riwayat cicilan tetap tersimpan; Audit Log mencatat nominalnya. */
    public static function delete(int $id, array $actor): array
    {
        try {
            Database::transaction(function () use ($id, $actor): void {
                $pay = Payment::lockPayment($id);
                if ($pay === null) {
                    throw new PaymentRuleException([], 'Transaksi tidak ditemukan atau sudah dihapus.', true);
                }
                $full = Payment::find($id);
                Payment::softDeletePayment($id, $actor['id']);
                SyncState::bump('payments');
                AuditLog::record(
                    'Menghapus pembayaran', 'Pembayaran', $pay['payment_code'],
                    $full['student']['name'] . ' — ' . count($full['items']) . ' komponen — tagihan ' . rupiah($full['totals']['due'])
                    . ', dibayar ' . rupiah($full['totals']['paid']) . ' (' . tanggal_id($pay['payment_date'], true) . ')',
                    $actor
                );
            });
        } catch (PaymentRuleException $e) {
            return ['ok' => false, 'notfound' => true];
        }
        return ['ok' => true];
    }

    /**
     * Catat pembayaran/cicilan baru pada satu komponen. Tidak menimpa riwayat sebelumnya.
     * @param array{paid_at?:mixed, amount?:mixed, note?:mixed} $in
     */
    public static function addInstallment(int $itemId, array $in, array $actor): array
    {
        $probe = Payment::itemRaw($itemId);
        if ($probe === null) {
            return ['ok' => false, 'notfound' => true];
        }

        $e = [];
        $date = self::cleanDate($in['paid_at'] ?? '', 'paid_at', $e, 'Tanggal pembayaran');
        $amount = SavingsService::parseAmount($in['amount'] ?? '');
        if ($amount === null || $amount < 1) {
            $e['amount'] = 'Nominal pembayaran harus lebih dari 0.';
        } elseif ($amount > SavingsService::MAX_AMOUNT) {
            $e['amount'] = 'Nominal melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
        }
        $note = self::squish($in['note'] ?? '');
        if (mb_strlen($note) > 255) {
            $e['note'] = 'Catatan maksimal 255 karakter.';
        }
        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            $paymentId = Database::transaction(function () use ($itemId, $probe, $date, $amount, $note, $actor): int {
                Payment::lockPayment((int) $probe['payment_id']);
                $item = Payment::itemRaw($itemId); // baca ulang setelah terkunci: total dibayar terbaru
                if ($item === null) {
                    throw new PaymentRuleException([], 'Komponen tidak ditemukan atau sudah dihapus.', true);
                }
                $sisa = (int) $item['amount_due'] - (int) $item['paid'];
                if ($sisa <= 0) {
                    $msg = 'Komponen ini sudah lunas.';
                    throw new PaymentRuleException(['amount' => $msg], $msg);
                }
                if ($amount > $sisa) {
                    $msg = 'Nominal pembayaran melebihi sisa tagihan (' . rupiah($sisa) . ').';
                    throw new PaymentRuleException(['amount' => $msg], $msg);
                }
                Payment::insertInstallment($itemId, $date, $amount, $note !== '' ? $note : null, $actor['id']);
                SyncState::bump('payments');
                $sisaBaru = $sisa - $amount;
                AuditLog::record(
                    'Mencatat pembayaran', 'Pembayaran', $item['payment_code'],
                    self::studentName((int) $item['student_id']) . ' — ' . self::itemLabel($item) . ' — ' . rupiah($amount)
                    . ' (' . tanggal_id($date, true) . ') — ' . ($sisaBaru === 0 ? 'LUNAS' : 'sisa ' . rupiah($sisaBaru)),
                    $actor
                );
                return (int) $item['payment_id'];
            });
        } catch (PaymentRuleException $ex) {
            return $ex->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $ex->errors, 'message' => $ex->getMessage()];
        }
        return ['ok' => true, 'payment' => Payment::find($paymentId)];
    }

    /** Hapus (soft delete) satu catatan pembayaran/cicilan; sisa & status komponen otomatis dihitung ulang. */
    public static function deleteInstallment(int $id, array $actor): array
    {
        $probe = Payment::installmentRaw($id);
        if ($probe === null) {
            return ['ok' => false, 'notfound' => true];
        }
        try {
            $paymentId = Database::transaction(function () use ($id, $probe, $actor): int {
                Payment::lockPayment((int) $probe['payment_id']);
                $n = Payment::installmentRaw($id);
                if ($n === null) {
                    throw new PaymentRuleException([], 'Catatan pembayaran tidak ditemukan atau sudah dihapus.', true);
                }
                Payment::softDeleteInstallment($id, $actor['id']);
                SyncState::bump('payments');
                AuditLog::record(
                    'Menghapus catatan pembayaran', 'Pembayaran', $n['payment_code'],
                    self::studentName((int) $n['student_id']) . ' — ' . self::itemLabel($n) . ' — ' . rupiah((int) $n['amount'])
                    . ' (' . tanggal_id((string) $n['paid_at'], true) . ')',
                    $actor
                );
                return (int) $n['payment_id'];
            });
        } catch (PaymentRuleException $ex) {
            return ['ok' => false, 'notfound' => true];
        }
        return ['ok' => true, 'payment' => Payment::find($paymentId)];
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
        $sort  = in_array($str('sort'), ['date', 'code', 'name', 'due', 'paid', 'sisa'], true) ? $str('sort') : 'date';
        $dir   = strtolower($str('dir') ?: ($sort === 'date' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc';
        $per   = (int) ($q['per_page'] ?? 25);

        return [
            'q'          => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $str('q'))), 0, 100),
            'category'   => PaymentCategory::exists($str('category')) ? $str('category') : '',
            'status'     => isset(Payment::STATUSES[$str('status')]) ? $str('status') : '',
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

        $res   = Payment::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) {
            $f['page'] = $pages;
            $res = Payment::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        }
        return [
            'rev'     => $rev,
            'items'   => $res['items'],
            'total'   => $res['total'],
            'summary' => $res['summary'],
            'page'    => $f['page'],
            'pages'   => $pages,
            'filters' => $f,
            'options' => ['years' => Payment::periodYears()],
        ];
    }

    /** Komponen aktif satu santri + ringkasan tunggakan (untuk form: cek duplikat & daftar tunggakan). */
    public static function studentSnapshot(int $studentId): array
    {
        $items = Payment::studentItems($studentId);
        return [
            'fees'    => StudentFee::forStudents([$studentId])[$studentId] ?? [],
            'items'   => $items,
            'arrears' => array_values(array_filter($items, static fn (array $i): bool => $i['sisa'] > 0)),
        ];
    }

    /* ---------- Validasi & normalisasi ---------- */

    /** @return array{0:array{date:string,notes:?string},1:array<string,string>} */
    private static function cleanHeader(array $in): array
    {
        $e = [];
        $date  = self::cleanDate($in['payment_date'] ?? '', 'payment_date', $e, 'Tanggal pembayaran');
        $notes = self::squish($in['notes'] ?? '');
        if (mb_strlen($notes) > 255) {
            $e['notes'] = 'Keterangan maksimal 255 karakter.';
        }
        return [['date' => $date, 'notes' => $notes !== '' ? $notes : null], $e];
    }

    /**
     * Rapikan & validasi komponen. Galat dikembalikan per komponen: kunci "items.N" (N = indeks), atau "items" (umum).
     * @return array{0:array<int,array>,1:array<string,string>}
     */
    private static function cleanItems(mixed $raw, int $studentId, bool $update = false): array
    {
        if (!is_array($raw) || $raw === []) {
            return [[], ['items' => 'Tambahkan minimal satu komponen pembayaran.']];
        }
        $raw = array_values($raw);
        if (count($raw) > self::MAX_ITEMS) {
            return [[], ['items' => 'Maksimal ' . self::MAX_ITEMS . ' komponen per transaksi.']];
        }

        $maxYear = (int) date('Y') + 2;
        $out = [];
        $errors = [];
        $seen = [];
        foreach ($raw as $n => $r) {
            if (!is_array($r)) {
                $errors['items.' . $n] = 'Komponen #' . ($n + 1) . ' tidak valid.';
                continue;
            }
            $pre = 'Komponen #' . ($n + 1) . ': ';
            $cat = (string) ($r['category'] ?? '');
            $def = PaymentCategory::find($cat);
            if ($def === null) {
                $errors['items.' . $n] = $pre . 'kategori pembayaran tidak valid.';
                continue;
            }

            $id = null;
            if ($update && isset($r['id']) && $r['id'] !== '' && $r['id'] !== null) {
                $id = is_numeric($r['id']) && (int) $r['id'] > 0 ? (int) $r['id'] : null;
                if ($id === null) {
                    $errors['items.' . $n] = $pre . 'komponen tidak valid.';
                    continue;
                }
            }
            if ($id === null && !$def['is_active']) { // komponen baru hanya untuk kategori aktif; yang lama tetap boleh diubah
                $errors['items.' . $n] = $pre . 'kategori "' . $def['name'] . '" sudah dinonaktifkan di Master Data.';
                continue;
            }
            $type = $def['type'];

            $month = $year = null;
            if ($type !== 'lainnya') {
                $m = $r['period_month'] ?? null;
                $y = $r['period_year'] ?? null;
                if (!is_numeric($m) || (int) $m < 1 || (int) $m > 12 || (string) (int) $m !== (string) $m) {
                    $errors['items.' . $n] = $pre . 'bulan periode wajib dipilih.';
                    continue;
                }
                if (!is_numeric($y) || (string) (int) $y !== (string) $y || (int) $y < 2000 || (int) $y > $maxYear) {
                    $errors['items.' . $n] = $pre . 'tahun periode tidak valid (2000–' . $maxYear . ').';
                    continue;
                }
                $month = (int) $m;
                $year  = (int) $y;
            }

            $desc = self::squish($r['description'] ?? '');
            if ($type === 'spp') {
                $desc = '';
            } elseif ($desc === '') {
                $errors['items.' . $n] = $pre . ($type === 'antar_jemput' ? 'jenis/keterangan ' . mb_strtolower($def['name']) . ' wajib diisi.' : 'nama/jenis pembayaran wajib diisi.');
                continue;
            } elseif (mb_strlen($desc) > 150) {
                $errors['items.' . $n] = $pre . 'nama/jenis maksimal 150 karakter.';
                continue;
            }

            $notes = self::squish($r['notes'] ?? '');
            if (mb_strlen($notes) > 255) {
                $errors['items.' . $n] = $pre . 'keterangan maksimal 255 karakter.';
                continue;
            }

            $due = SavingsService::parseAmount($r['amount_due'] ?? '');
            if ($due === null || $due < 1) {
                $errors['items.' . $n] = $pre . 'nominal tagihan harus lebih dari 0.';
                continue;
            }
            if ($due > SavingsService::MAX_AMOUNT) {
                $errors['items.' . $n] = $pre . 'nominal tagihan melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . '.';
                continue;
            }

            $paid = 0;
            if ($id === null) { // komponen lama: nominal dibayar mengikuti riwayat cicilan, kiriman klien diabaikan
                $rawPaid = $r['amount_paid'] ?? 0;
                $paid = ($rawPaid === '' || $rawPaid === null) ? 0 : SavingsService::parseAmount($rawPaid);
                if ($paid === null || $paid < 0) {
                    $errors['items.' . $n] = $pre . 'nominal dibayarkan tidak valid.';
                    continue;
                }
                if ($paid > $due) {
                    $errors['items.' . $n] = $pre . 'nominal dibayarkan (' . rupiah($paid) . ') melebihi nominal tagihan (' . rupiah($due) . ').';
                    continue;
                }
            }

            $key = Payment::dupKey($cat, $studentId, $month, $year, $desc);
            if ($key !== null) {
                if (isset($seen[$key])) {
                    $errors['items.' . $n] = $pre . $def['name'] . ' "' . Payment::detailLabel($cat, $month, $year, $desc) . '" muncul dua kali dalam satu transaksi.';
                    continue;
                }
                $seen[$key] = true;
            }

            $out[] = [
                'id' => $id, 'category' => $cat, 'period_month' => $month, 'period_year' => $year,
                'description' => $desc !== '' ? $desc : null, 'notes' => $notes !== '' ? $notes : null,
                'amount_due' => $due, 'amount_paid' => $paid,
            ];
        }
        return [$out, $errors];
    }

    /** @throws PaymentRuleException bila tagihan SPP / antar jemput yang sama sudah ada (selain komponen ini sendiri) */
    private static function assertNotDuplicate(array $it, int $studentId, int $exceptItemId, int $n): void
    {
        $key = Payment::dupKey($it['category'], $studentId, $it['period_month'], $it['period_year'], $it['description']);
        if ($key === null) {
            return;
        }
        $dup = Payment::findDuplicate($key, $exceptItemId);
        if ($dup !== null) {
            $msg = PaymentCategory::name($it['category']) . ' "' . Payment::detailLabel($it['category'], $it['period_month'], $it['period_year'], $it['description'])
                 . '" untuk santri ini sudah tercatat pada transaksi ' . $dup['payment_code'] . '. Gunakan transaksi tersebut untuk mencatat cicilan.';
            throw new PaymentRuleException(['items.' . $n => 'Komponen #' . ($n + 1) . ': ' . $msg], $msg);
        }
    }

    private static function itemChanged(array $old, array $new): bool
    {
        return (int) $old['amount_due'] !== $new['amount_due']
            || (int) $old['period_month'] !== (int) $new['period_month'] || (int) $old['period_year'] !== (int) $new['period_year']
            || (string) $old['description'] !== (string) $new['description'] || (string) $old['notes'] !== (string) $new['notes'];
    }

    /** Label singkat komponen dari baris mentah/hasil clean: "SPP Desember 2026". */
    private static function itemLabel(array $r): string
    {
        $m = isset($r['period_month']) ? (int) $r['period_month'] : null;
        $y = isset($r['period_year']) ? (int) $r['period_year'] : null;
        $detail = Payment::detailLabel((string) $r['category'], $m ?: null, $y ?: null, $r['description'] ?? null);
        return trim(PaymentCategory::name((string) $r['category']) . ' ' . $detail);
    }

    private static function summarize(array $items): string
    {
        return implode(', ', array_map(static fn (array $i): string => self::itemLabel($i), array_slice($items, 0, 4))) . (count($items) > 4 ? ', …' : '');
    }

    private static function studentName(int $studentId): string
    {
        return (string) Database::fetchValue('SELECT name FROM students WHERE id = ?', [$studentId]);
    }

    private static function squish(mixed $v): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $v));
    }

    /** Tanggal Y-m-d, tidak boleh melewati hari ini. Mengisi $errors[$key] bila tidak sah; mengembalikan '' bila tidak sah. */
    private static function cleanDate(mixed $v, string $key, array &$errors, string $label): string
    {
        $date = self::squish($v);
        $dt   = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date === '') {
            $errors[$key] = $label . ' wajib diisi.';
        } elseif (!$dt || $dt->format('Y-m-d') !== $date) {
            $errors[$key] = $label . ' tidak valid.';
        } elseif ($date > date('Y-m-d')) {
            $errors[$key] = $label . ' tidak boleh melewati hari ini.';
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
