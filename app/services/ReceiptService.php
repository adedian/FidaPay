<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\SyncState;
use DateTimeImmutable;
use PDOException;
use RuntimeException;

/** Pelanggaran aturan bisnis di dalam transaksi DB: memicu rollback, lalu diubah menjadi respons 422/404. */
final class ReceiptRuleException extends RuntimeException
{
    public function __construct(public array $errors, string $message, public bool $notFound = false)
    {
        parent::__construct($message);
    }
}

/**
 * Aturan bisnis PEMBAYARAN: mencatat uang yang benar-benar diterima dari santri untuk mengurangi sisa tagihan.
 * Satu transaksi = satu santri + satu rekening tujuan + beberapa detail (tagihan yang dibayar & nominalnya).
 * Pembayaran yang tersimpan otomatis menjadi uang masuk (menambah saldo rekening tujuan) pada daftar transaksi menu Pembayaran;
 * saldo selalu dihitung dari transaksi aktif, jadi satu pembayaran tidak pernah mengubah saldo dua kali dan tidak ada pemasukan ganda.
 * Keamanan data: transaksi DB, penguncian baris tagihan (urut id) lalu rekening, token anti klik-ganda, dan pembatalan yang
 * menjaga riwayat (detail ditandai batal, bukan dihapus) serta tidak membiarkan saldo rekening menjadi minus.
 */
final class ReceiptService
{
    public const PER_PAGE   = [10, 25, 50];
    public const MAX_DETAIL = 50;

    /**
     * @param array{id:int,name:string} $actor
     * @return array{ok:bool,receipt?:array,duplicate?:bool,errors?:array,message?:string}
     */
    public static function create(array $in, array $actor): array
    {
        [$d, $errors] = self::clean($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        try {
            $result = Database::transaction(function () use ($d, $actor): array {
                // 1) kunci SEMUA tagihan yang dibayar dulu (urut id). Pembacaan sesudah ini selalu melihat pembayaran yang
                //    baru di-commit pihak lain, jadi dua kasir yang membayar tagihan sama tidak bisa sama-sama lolos.
                $ids    = array_column($d['lines'], 'item_id');
                $locked = Invoice::lockItems($ids);

                // 2) token form sudah pernah dipakai = klik ganda / kirim ulang: kembalikan transaksi yang sama, jangan simpan lagi
                if ($d['request_key'] !== null && ($existing = Receipt::idByKey($d['request_key'])) !== null) {
                    return ['id' => $existing, 'duplicate' => true];
                }

                $bank = $d['bank_id'] > 0 ? BankAccount::find($d['bank_id']) : null;
                if ($bank === null || !$bank['is_active']) {
                    $msg = $bank === null ? 'Rekening tujuan tidak ditemukan.' : 'Rekening tujuan "' . $bank['name'] . '" sudah dinonaktifkan.';
                    throw new ReceiptRuleException(['bank_account_id' => $msg], $msg);
                }
                $student = Student::find($d['student_id']);
                if ($student === null) {
                    throw new ReceiptRuleException(['student_id' => 'Santri tidak ditemukan.'], 'Santri tidak ditemukan.');
                }
                if (count($locked) !== count(array_unique($ids))) {
                    $msg = 'Ada tagihan yang sudah dihapus atau tidak ditemukan. Muat ulang daftar tagihan santri.';
                    throw new ReceiptRuleException(['lines' => $msg], $msg);
                }

                $items = Invoice::rawMany($ids);
                $total = 0;
                $parts = [];
                foreach ($d['lines'] as $n => $line) {
                    $it = $items[$line['item_id']] ?? null;
                    $pre = 'Tagihan #' . ($n + 1) . ': ';
                    if ($it === null) {
                        $msg = $pre . 'tidak ditemukan atau sudah dihapus. Muat ulang daftar tagihan santri.';
                        throw new ReceiptRuleException(['lines.' . $n => $msg], $msg);
                    }
                    if ((int) $it['student_id'] !== $d['student_id']) {
                        $msg = $pre . 'bukan milik santri yang dipilih.';
                        throw new ReceiptRuleException(['lines.' . $n => $msg], $msg);
                    }
                    $label = Invoice::present($it)['label'];
                    $sisa  = (int) $it['amount_due'] - (int) $it['paid'];
                    if ($sisa <= 0) {
                        $msg = $pre . $label . ' sudah lunas dan tidak dapat dibayar lagi.';
                        throw new ReceiptRuleException(['lines.' . $n => $msg], $msg);
                    }
                    if ($line['amount'] > $sisa) {
                        $msg = $pre . 'nominal ' . rupiah($line['amount']) . ' melebihi sisa tagihan ' . $label . ' (' . rupiah($sisa) . ').';
                        throw new ReceiptRuleException(['lines.' . $n => $msg], $msg);
                    }
                    $total += $line['amount'];
                    $parts[] = $label . ' ' . rupiah($line['amount']) . ($line['amount'] === $sisa ? ' (lunas)' : ' (sisa ' . rupiah($sisa - $line['amount']) . ')');
                }
                if ($total > SavingsService::MAX_AMOUNT) {
                    $msg = 'Total pembayaran melebihi batas Rp ' . number_format(SavingsService::MAX_AMOUNT, 0, ',', '.') . ' per transaksi.';
                    throw new ReceiptRuleException(['lines' => $msg], $msg);
                }

                $code = Receipt::nextCode($d['date']);
                $rid  = Receipt::insert([
                    'code' => $code, 'student_id' => $d['student_id'], 'bank_account_id' => $bank['id'], 'date' => $d['date'], 'total' => $total,
                    'jenjang' => $student['jenjang'], 'kelas' => $student['kelas'], 'notes' => $d['notes'], 'request_key' => $d['request_key'], 'created_by' => $actor['id'],
                ]);
                foreach ($d['lines'] as $line) {
                    Receipt::insertDetail($rid, $line['item_id'], $d['date'], $line['amount'], $actor['id']);
                }

                SyncState::bump('payments', 'accounts');
                AuditLog::record(
                    'Mencatat pembayaran', 'Pembayaran', $code,
                    $student['name'] . ' — ' . rupiah($total) . ' via ' . $bank['name'] . ' (' . tanggal_id($d['date'], true) . '): ' . implode('; ', $parts),
                    $actor
                );
                return ['id' => $rid, 'duplicate' => false];
            });
        } catch (ReceiptRuleException $e) {
            return ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            // dua permintaan dengan token yang sama lolos bersamaan: yang kedua ditolak indeks unik -> tampilkan yang pertama
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && $d['request_key'] !== null && ($existing = Receipt::idByKey($d['request_key'])) !== null) {
                return ['ok' => true, 'duplicate' => true, 'receipt' => Receipt::find($existing)];
            }
            throw $e;
        }
        return ['ok' => true, 'duplicate' => $result['duplicate'], 'receipt' => Receipt::find($result['id'])];
    }

    /**
     * Batalkan pembayaran: detail ditandai batal sehingga sisa tagihan kembali; riwayat tetap tersimpan, dan siapa/kapan/alasan dicatat.
     * @return array{ok:bool,receipt?:array,notfound?:bool,message?:string}
     */
    public static function void(int $id, mixed $reason, array $actor): array
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));
        if (mb_strlen($reason) < 3) {
            return ['ok' => false, 'errors' => ['reason' => 'Alasan pembatalan wajib diisi (minimal 3 karakter).'], 'message' => 'Alasan pembatalan wajib diisi.'];
        }
        if (mb_strlen($reason) > 255) {
            return ['ok' => false, 'errors' => ['reason' => 'Alasan maksimal 255 karakter.'], 'message' => 'Alasan maksimal 255 karakter.'];
        }
        if (Database::fetchValue('SELECT 1 FROM payment_receipts WHERE id = ? AND deleted_at IS NULL', [$id]) === null) {
            return ['ok' => false, 'notfound' => true];
        }

        try {
            Database::transaction(function () use ($id, $reason, $actor): void {
                // urutan kunci: tagihan (urut id) lebih dulu, baru baris transaksi — sama dengan jalur simpan, jadi tidak saling buntu
                Invoice::lockItems(Receipt::activeItemIds($id));
                $r = Receipt::lock($id);
                if ($r === null || $r['deleted_at'] !== null) {
                    throw new ReceiptRuleException([], 'Transaksi tidak ditemukan.', true);
                }
                if ($r['voided_at'] !== null) {
                    $msg = 'Transaksi ini sudah dibatalkan sebelumnya.';
                    throw new ReceiptRuleException(['reason' => $msg], $msg);
                }
                self::lockAccount($r);
                Receipt::void($id, $actor['id'], $reason);
                self::assertBalanceNotNegative($r, 'dibatalkan');
                SyncState::bump('payments', 'accounts');
                $name = (string) Database::fetchValue('SELECT name FROM students WHERE id = ?', [$r['student_id']]);
                AuditLog::record(
                    'Membatalkan pembayaran', 'Pembayaran', $r['receipt_code'],
                    $name . ' — ' . rupiah((int) $r['total_amount']) . ' (' . tanggal_id((string) $r['receipt_date'], true) . '). Alasan: ' . $reason,
                    $actor
                );
            });
        } catch (ReceiptRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        }
        return ['ok' => true, 'receipt' => Receipt::find($id)];
    }

    /**
     * Hapus transaksi pembayaran (salah input / tidak jadi). Berbeda dari pembatalan: transaksi tidak lagi tampil di daftar,
     * detail, atau cetak. Dampaknya ditangani konsisten di satu transaksi DB: detail pembayaran dibatalkan sehingga sisa
     * tagihan kembali dan statusnya dihitung ulang (terbayar = jumlah detail aktif), saldo kas/rekening tidak lagi
     * menghitungnya. Jejak (siapa, kapan, nomor, nominal, rincian) tersimpan di Audit Log dan di baris transaksi.
     * Penghapusan ganda ditolak oleh penguncian baris + pemeriksaan deleted_at.
     * @return array{ok:bool,notfound?:bool,message?:string,errors?:array,deleted?:array}
     */
    public static function delete(int $id, mixed $reason, array $actor): array
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));
        if (mb_strlen($reason) > 255) {
            return ['ok' => false, 'errors' => ['reason' => 'Alasan maksimal 255 karakter.'], 'message' => 'Alasan maksimal 255 karakter.'];
        }
        if ($reason === '') {
            $reason = 'Dihapus oleh ' . $actor['name'];
        }
        if (Database::fetchValue('SELECT 1 FROM payment_receipts WHERE id = ? AND deleted_at IS NULL', [$id]) === null) {
            return ['ok' => false, 'notfound' => true];
        }

        try {
            $info = Database::transaction(function () use ($id, $reason, $actor): array {
                // urutan kunci sama dengan simpan/batalkan: tagihan (urut id) dulu, baru baris transaksi -> tidak saling buntu
                Invoice::lockItems(Receipt::activeItemIds($id));
                $r = Receipt::lock($id);
                if ($r === null || $r['deleted_at'] !== null) {
                    throw new ReceiptRuleException([], 'Transaksi sudah dihapus sebelumnya.', true);
                }
                $before = Receipt::find($id); // rincian untuk jejak audit (dibaca setelah terkunci)
                self::lockAccount($r);
                Receipt::softDelete($id, $actor['id'], $reason);
                self::assertBalanceNotNegative($r, 'dihapus');
                SyncState::bump('payments', 'accounts');

                $parts = [];
                foreach (($before['details'] ?? []) as $d) {
                    $parts[] = $d['uraian'] . ' ' . rupiah($d['amount']);
                }
                $wasVoid = $r['voided_at'] !== null;
                $bankName = $before['bank']['name'] ?? '—';
                AuditLog::record(
                    'Menghapus pembayaran', 'Pembayaran', (string) $r['receipt_code'],
                    ($before['student']['name'] ?? '') . ' — ' . rupiah((int) $r['total_amount']) . ' via ' . $bankName
                    . ' (' . tanggal_id((string) $r['receipt_date'], true) . ')' . ($wasVoid ? ' [sudah dibatalkan]' : '')
                    . ($parts ? ': ' . implode('; ', $parts) : '') . '. Sisa tagihan dikembalikan. Alasan: ' . $reason,
                    $actor
                );
                return ['code' => (string) $r['receipt_code'], 'total' => (int) $r['total_amount'], 'student' => (string) ($before['student']['name'] ?? '')];
            });
        } catch (ReceiptRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => $e->getMessage()];
        }
        return ['ok' => true, 'deleted' => $info];
    }

    /** Kunci baris rekening tujuan (setelah baris transaksi) agar pembatalan & pengeluaran yang bersamaan tidak saling melewati pemeriksaan saldo. */
    private static function lockAccount(array $receipt): void
    {
        if ($receipt['bank_account_id'] !== null) {
            BankAccount::balanceLocked((int) $receipt['bank_account_id']);
        }
    }

    /** Pembatalan/penghapusan mengurangi saldo rekening tujuan; tolak (rollback) bila dana itu sudah terpakai sehingga saldo menjadi minus. */
    private static function assertBalanceNotNegative(array $receipt, string $verb): void
    {
        if ($receipt['bank_account_id'] === null) {
            return;   // transaksi lama tanpa rekening
        }
        if ($verb === 'dihapus' && $receipt['voided_at'] !== null) {
            return;   // sudah dibatalkan: saldo memang sudah tidak menghitungnya
        }
        $after = BankAccount::balanceLocked((int) $receipt['bank_account_id']);
        if ($after !== null && $after < 0) {
            $acc = BankAccount::find((int) $receipt['bank_account_id']);
            $msg = 'Transaksi tidak dapat ' . $verb . ': saldo ' . ($acc['name'] ?? 'rekening') . ' akan menjadi minus (' . rupiah($after)
                 . ') karena sebagian dananya sudah dipakai. Batalkan pengeluaran terkait atau tambah saldo terlebih dahulu.';
            throw new ReceiptRuleException(['reason' => $msg], $msg);
        }
    }

    /* ---------- Baca ---------- */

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
        $str  = static fn (string $k): string => is_string($q[$k] ?? null) ? $q[$k] : '';
        $sort = in_array($str('sort'), ['date', 'code', 'name', 'total'], true) ? $str('sort') : 'date';
        $dir  = strtolower($str('dir') ?: ($sort === 'date' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc';
        $per  = (int) ($q['per_page'] ?? 25);

        return [
            'q'          => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $str('q'))), 0, 100),
            'category'   => PaymentCategory::exists($str('category')) ? $str('category') : '',
            'status'     => isset(Receipt::STATUSES[$str('status')]) ? $str('status') : '',
            'bank_id'    => max(0, (int) ($q['bank_id'] ?? 0)),
            'student_id' => max(0, (int) ($q['student_id'] ?? 0)),
            'from'       => $from,
            'to'         => $to,
            'sort'       => $sort,
            'dir'        => $dir,
            'page'       => max(1, (int) ($q['page'] ?? 1)),
            'per_page'   => in_array($per, self::PER_PAGE, true) ? $per : 25,
        ];
    }

    public static function listing(array $query): array
    {
        $rev = SyncState::revision(['payments', 'students', 'accounts']);
        $f   = self::filtersFromQuery($query);

        $res   = Receipt::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) {
            $f['page'] = $pages;
            $res = Receipt::paginate($f, $f['sort'], $f['dir'], $f['page'], $f['per_page']);
        }
        $student = null;
        if ($f['student_id'] > 0 && ($s = Student::find($f['student_id'])) !== null) {
            $student = ['id' => $s['id'], 'name' => $s['name']];
        }
        return [
            'rev'     => $rev,
            'items'   => $res['items'],
            'total'   => $res['total'],
            'summary' => $res['summary'],
            'page'    => $f['page'],
            'pages'   => $pages,
            'filters' => $f,
            'student' => $student,
        ];
    }

    /** Santri + tagihan aktifnya yang masih bersisa (langkah 2–3 form Pembayaran). */
    public static function studentOutstanding(int $studentId): ?array
    {
        $s = Student::find($studentId);
        if ($s === null) {
            return null;
        }
        return [
            'student'  => ['id' => $s['id'], 'name' => $s['name'], 'nis' => $s['nis'], 'code' => $s['code'], 'jenjang' => $s['jenjang'], 'kelas' => $s['kelas'], 'status' => $s['status']],
            'invoices' => Invoice::outstanding($studentId),
        ];
    }

    /* ---------- Validasi & normalisasi ---------- */

    /** @return array{0:array,1:array<string,string>} */
    private static function clean(array $in): array
    {
        $e = [];
        $d = ['bank_id' => 0, 'student_id' => 0, 'date' => '', 'notes' => null, 'lines' => [], 'request_key' => null];

        $bank = $in['bank_account_id'] ?? null;
        if (!is_numeric($bank) || (int) $bank < 1) {
            $e['bank_account_id'] = 'Rekening tujuan wajib dipilih.';
        } else {
            $d['bank_id'] = (int) $bank;
        }
        $sid = $in['student_id'] ?? null;
        if (!is_numeric($sid) || (int) $sid < 1) {
            $e['student_id'] = 'Nama santri wajib dipilih dari data santri.';
        } else {
            $d['student_id'] = (int) $sid;
        }

        $date = trim((string) ($in['payment_date'] ?? ''));
        $dt   = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date === '') {
            $e['payment_date'] = 'Tanggal pembayaran wajib diisi.';
        } elseif (!$dt || $dt->format('Y-m-d') !== $date) {
            $e['payment_date'] = 'Tanggal pembayaran tidak valid.';
        } elseif ($date > date('Y-m-d')) {
            $e['payment_date'] = 'Tanggal pembayaran tidak boleh melewati hari ini.';
        } elseif ($date < '2000-01-01') {
            $e['payment_date'] = 'Tanggal pembayaran terlalu lama.';
        } else {
            $d['date'] = $date;
        }

        $notes = trim((string) preg_replace('/\s+/u', ' ', (string) ($in['notes'] ?? '')));
        if (mb_strlen($notes) > 255) {
            $e['notes'] = 'Keterangan maksimal 255 karakter.';
        }
        $d['notes'] = $notes !== '' ? $notes : null;

        $key = (string) ($in['request_key'] ?? '');
        $d['request_key'] = preg_match('/^[A-Za-z0-9\-]{8,64}$/', $key) ? $key : null;

        $raw = $in['lines'] ?? null;
        if (!is_array($raw) || $raw === []) {
            $e['lines'] = 'Pilih minimal satu tagihan yang dibayar.';
            return [$d, $e];
        }
        $raw = array_values($raw);
        if (count($raw) > self::MAX_DETAIL) {
            $e['lines'] = 'Maksimal ' . self::MAX_DETAIL . ' tagihan per transaksi.';
            return [$d, $e];
        }
        $seen = [];
        foreach ($raw as $n => $r) {
            $pre = 'Tagihan #' . ($n + 1) . ': ';
            $itemId = is_array($r) ? ($r['item_id'] ?? null) : null;
            if (!is_numeric($itemId) || (int) $itemId < 1) {
                $e['lines.' . $n] = $pre . 'tagihan tidak valid.';
                continue;
            }
            $itemId = (int) $itemId;
            if (isset($seen[$itemId])) {
                $e['lines.' . $n] = $pre . 'tagihan yang sama dipilih dua kali.';
                continue;
            }
            $seen[$itemId] = true;
            $amount = SavingsService::parseAmount($r['amount'] ?? '');
            if ($amount === null || $amount < 1) {
                $e['lines.' . $n] = $pre . 'nominal pembayaran harus lebih dari 0.';
                continue;
            }
            $d['lines'][] = ['item_id' => $itemId, 'amount' => $amount];
        }
        return [$d, $e];
    }
}
