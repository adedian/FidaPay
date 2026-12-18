<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\SyncState;
use PDOException;

/** Master Rekening (Super Admin): rekening sumber pembayaran. Hanya data acuan; tidak ada saldo/mutasi. */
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

        try {
            Database::transaction(function () use ($id, $d, $existing, $actor, &$newId): void {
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
        return ['ok' => true, 'created' => $id === null];
    }

    /** Hapus hanya bila belum pernah dipakai; yang sudah dipakai cukup dinonaktifkan (riwayat tetap utuh). */
    public static function delete(int $id, array $actor): array
    {
        $b = BankAccount::find($id);
        if ($b === null) {
            return ['ok' => false, 'notfound' => true];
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
}
