<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\SyncState;
use PDOException;

/** Master Kas & Rekening (Super Admin): sumber dana, saldo awal, dan Atur Saldo. Pemasukan lain/pengeluaran ada di MutationService (menu Pembayaran). */
final class BankAccountService
{
    public static function snapshot(): array
    {
        return ['ready' => BankAccount::ready(), 'items' => BankAccount::ready() ? BankAccount::all() : []];
    }

    /** @return array{ok:bool,errors?:array,message?:string,created?:bool,notfound?:bool} */
    public static function save(?int $id, array $in, array $actor): array
    {
        $errors = [];
        $clean = static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));
        $name   = $clean($in['name'] ?? '');
        $bank   = $clean($in['bank_name'] ?? '');
        $number = $clean($in['account_number'] ?? '');
        $holder = $clean($in['account_holder'] ?? '');
        $type   = strtolower($clean($in['type'] ?? ''));
        $active = !array_key_exists('is_active', $in) || filter_var($in['is_active'], FILTER_VALIDATE_BOOLEAN);

        if ($type !== '' && !in_array($type, ['bank', 'kas'], true)) {
            $errors['type'] = 'Tipe harus Kas atau Bank.';
        }
        if ($name === '') {
            $errors['name'] = 'Nama kas/rekening wajib diisi.';
        } elseif (mb_strlen($name) > 80) {
            $errors['name'] = 'Nama rekening maksimal 80 karakter.';
        }
        if (mb_strlen($bank) > 60) {
            $errors['bank_name'] = 'Nama bank maksimal 60 karakter.';
        }
        if ($number !== '' && !preg_match('/^[0-9A-Za-z .\-\/]{3,40}$/', $number)) {
            $errors['account_number'] = 'Nomor rekening hanya boleh huruf, angka, spasi, titik, atau strip (3–40 karakter).';
        }
        if (mb_strlen($holder) > 100) {
            $errors['account_holder'] = 'Nama pemilik maksimal 100 karakter.';
        }
        // Saldo awal (opsional; hanya bila form mengirimkannya — permintaan lama tanpa kolom ini tidak mengubah saldo awal)
        $withOpening = array_key_exists('opening_balance', $in);
        $opening = 0;
        $openingDate = null;
        if ($withOpening) {
            $raw = preg_replace('/\D+/', '', (string) $in['opening_balance']);
            $opening = $raw === '' ? 0 : (int) $raw;
            if ($opening > self::MAX_AMOUNT) {
                $errors['opening_balance'] = 'Saldo awal terlalu besar.';
            }
            $od = trim((string) ($in['opening_date'] ?? ''));
            if ($od !== '') {
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $od);
                if (!$dt || $dt->format('Y-m-d') !== $od) {
                    $errors['opening_date'] = 'Tanggal saldo awal tidak valid.';
                } else {
                    $openingDate = $od;
                }
            }
            if ($opening > 0 && $openingDate === null) {
                $openingDate = date('Y-m-d');
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        $existing = null;
        if ($id !== null) {
            $existing = BankAccount::find($id);
            if ($existing === null) {
                return ['ok' => false, 'notfound' => true];
            }
        }
        if ($type === '') {
            $type = $existing['type'] ?? 'bank';   // permintaan lama tanpa tipe: pertahankan tipe yang ada
        }
        if ($type === 'kas') {
            $bank = $number = '';                   // kas = uang tunai, tanpa bank / no. rekening
        }
        $d = ['name' => $name, 'type' => $type, 'bank_name' => $bank !== '' ? $bank : null, 'account_number' => $number !== '' ? $number : null,
              'account_holder' => $holder !== '' ? $holder : null, 'is_active' => $active];
        if ($withOpening) {
            $d['opening_balance'] = $opening;
            $d['opening_date'] = $openingDate;
        }

        $newId = 0;
        try {
            Database::transaction(function () use ($id, $d, $existing, $actor, $withOpening, &$newId): void {
                if (BankAccount::nameTaken($d['name'], $id ?? 0)) {
                    throw new \DomainException('Nama rekening sudah dipakai rekening lain.');
                }
                if ($id === null) {
                    $newId = BankAccount::insert($d);
                    AuditLog::record('Menambahkan ' . ($d['type'] === 'kas' ? 'kas' : 'rekening'), 'Master Rekening', (string) $newId, $d['name'] . ($d['account_number'] ? ' (' . $d['account_number'] . ')' : ''), $actor);
                } else {
                    BankAccount::update($id, $d);
                    $changes = [];
                    foreach (['name' => 'nama', 'type' => 'tipe', 'bank_name' => 'bank', 'account_number' => 'no. rekening', 'account_holder' => 'pemilik'] as $k => $label) {
                        if ((string) $existing[$k] !== (string) $d[$k]) {
                            $changes[] = $label . ' “' . $existing[$k] . '” → “' . $d[$k] . '”';
                        }
                    }
                    if ($withOpening && (int) $existing['opening'] !== (int) $d['opening_balance']) {
                        $changes[] = 'saldo awal ' . rupiah((int) $existing['opening']) . ' → ' . rupiah((int) $d['opening_balance']);
                    }
                    if ($existing['is_active'] !== $d['is_active']) {
                        $changes[] = $d['is_active'] ? 'diaktifkan' : 'dinonaktifkan';
                    }
                    AuditLog::record('Mengubah rekening', 'Master Rekening', (string) $id, $existing['name'] . ': ' . ($changes ? implode('; ', $changes) : 'tanpa perubahan'), $actor);
                }
                SyncState::bump('accounts', 'payments');
            });
        } catch (\DomainException $e) {
            return ['ok' => false, 'errors' => ['name' => $e->getMessage()], 'message' => $e->getMessage()];
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                return ['ok' => false, 'errors' => ['name' => 'Nama rekening sudah dipakai rekening lain.'], 'message' => 'Nama rekening sudah dipakai rekening lain.'];
            }
            throw $e;
        }
        return ['ok' => true, 'created' => $id === null, 'id' => $id ?? (int) $newId];
    }

    /** Hapus hanya bila belum pernah dipakai; yang sudah dipakai cukup dinonaktifkan (riwayat tetap utuh). */
    public static function delete(int $id, array $actor): array
    {
        $b = BankAccount::find($id);
        if ($b === null) {
            return ['ok' => false, 'notfound' => true];
        }
        if ($b['adj_count'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Kas/rekening ini memiliki ' . $b['adj_count'] . ' penyesuaian saldo dan tidak dapat dihapus. Nonaktifkan saja agar tidak muncul sebagai pilihan baru.'];
        }
        if ($b['mut_count'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Kas/rekening ini memiliki ' . $b['mut_count'] . ' catatan mutasi dan tidak dapat dihapus. Nonaktifkan saja agar tidak muncul sebagai pilihan baru.'];
        }
        if ($b['used_ever'] > 0) {
            return ['ok' => false, 'in_use' => true, 'message' => 'Rekening ini sudah tercatat pada ' . $b['used_ever'] . ' pembayaran dan tidak dapat dihapus. Nonaktifkan saja agar tidak muncul sebagai pilihan baru.'];
        }
        Database::transaction(function () use ($b, $actor): void {
            BankAccount::delete($b['id']);
            SyncState::bump('accounts');
            AuditLog::record('Menghapus rekening', 'Master Rekening', (string) $b['id'], $b['name'], $actor);
        });
        return ['ok' => true];
    }

    public const MAX_AMOUNT = 999999999999;

    /** Riwayat + saldo untuk dialog "Atur Saldo". */
    public static function adjustmentOverview(int $id): ?array
    {
        $b = BankAccount::find($id);
        return $b === null ? null : ['account' => $b, 'items' => BankAccount::adjustments($id)];
    }

    /**
     * Atur saldo kas/rekening. mode: 'atur' (saldo menjadi nominal), 'tambah', 'kurang'.
     * Disimpan sebagai penyesuaian bertanda (riwayat tidak dihapus); saldo tidak boleh menjadi negatif.
     * @return array{ok:bool,errors?:array,message?:string,notfound?:bool,saldo?:int}
     */
    public static function adjust(int $id, array $in, array $actor): array
    {
        $errors = [];
        $mode = (string) ($in['mode'] ?? '');
        if (!in_array($mode, ['atur', 'tambah', 'kurang'], true)) {
            $errors['mode'] = 'Pilih cara pengaturan saldo.';
        }
        $raw = preg_replace('/\D+/', '', (string) ($in['amount'] ?? ''));
        $amount = $raw === '' ? -1 : (int) $raw;
        if ($amount < 0 || $raw === '') {
            $errors['amount'] = 'Nominal wajib diisi.';
        } elseif ($amount > self::MAX_AMOUNT) {
            $errors['amount'] = 'Nominal terlalu besar.';
        } elseif ($mode !== 'atur' && $amount === 0) {
            $errors['amount'] = 'Nominal harus lebih dari 0.';
        }
        $date = trim((string) ($in['date'] ?? ''));
        $d = $date === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date === '') {
            $date = date('Y-m-d');
        } elseif (!$d || $d->format('Y-m-d') !== $date) {
            $errors['date'] = 'Tanggal tidak valid.';
        } elseif ($date > date('Y-m-d')) {
            $errors['date'] = 'Tanggal tidak boleh di masa depan.';
        }
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) ($in['note'] ?? '')));
        if (mb_strlen($note) > 150) {
            $errors['note'] = 'Catatan maksimal 150 karakter.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors, 'message' => 'Periksa kembali isian Anda.'];
        }

        $result = null;
        try {
            $result = Database::transaction(function () use ($id, $mode, $amount, $date, $note, $actor): array {
                $before = BankAccount::balanceLocked($id);
                if ($before === null) {
                    return ['notfound' => true];
                }
                $delta = match ($mode) {
                    'atur'   => $amount - $before,
                    'tambah' => $amount,
                    default  => -$amount,
                };
                if ($delta === 0) {
                    return ['error' => ['amount' => 'Saldo sudah ' . rupiah($before) . '; tidak ada yang perlu diubah.']];
                }
                if ($before + $delta < 0) {
                    return ['error' => ['amount' => 'Saldo tidak boleh menjadi minus (saldo saat ini ' . rupiah($before) . ').']];
                }
                $acc = BankAccount::find($id);
                BankAccount::insertAdjustment($id, $delta, $mode, $date, $note !== '' ? $note : null, (int) $actor['id']);
                AuditLog::record(
                    'Mengatur saldo ' . ($acc['type'] === 'kas' ? 'kas' : 'rekening'), 'Master Rekening', (string) $id,
                    $acc['name'] . ': ' . rupiah($before) . ' → ' . rupiah($before + $delta) . ' (' . ($delta > 0 ? '+' : '-') . rupiah(abs($delta)) . ')' . ($note !== '' ? ' — ' . $note : ''),
                    $actor
                );
                SyncState::bump('accounts', 'payments');
                return ['saldo' => $before + $delta];
            });
        } catch (PDOException $e) {
            throw $e;
        }
        if (!empty($result['notfound'])) {
            return ['ok' => false, 'notfound' => true];
        }
        if (!empty($result['error'])) {
            return ['ok' => false, 'errors' => $result['error'], 'message' => (string) reset($result['error'])];
        }
        return ['ok' => true, 'saldo' => (int) $result['saldo']];
    }
}
