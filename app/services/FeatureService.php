<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\SyncState;

/**
 * Fitur yang dapat dihidupkan/dimatikan Super Admin dari menu Pengaturan; berlaku global untuk SEMUA pengguna
 * (tidak bergantung peran). Mematikan fitur hanya menyembunyikan menu & menolak aksesnya, data tidak dihapus.
 */
final class FeatureService
{
    /** nama fitur => [kunci di tabel settings, label untuk Audit Log] */
    private const FEATURES = [
        'tabungan' => ['menu_tabungan', 'Menu Tabungan'],
    ];

    /** Fitur aktif? Bila belum pernah diatur: aktif. Nama fitur yang tidak dikenal dianggap aktif. */
    public static function enabled(string $feature): bool
    {
        $def = self::FEATURES[$feature] ?? null;
        return $def === null || Setting::get($def[0], '1') !== '0';
    }

    /** @return array<string,bool> semua fitur, untuk JSON klien */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::FEATURES) as $name) {
            $out[$name] = self::enabled($name);
        }
        return $out;
    }

    /** @param array{id:int,name:string} $actor @return array{ok:bool,changed:bool,features:array<string,bool>} */
    public static function set(string $feature, bool $enabled, array $actor): array
    {
        $def = self::FEATURES[$feature] ?? null;
        if ($def === null) {
            return ['ok' => false, 'changed' => false, 'features' => self::all()];
        }
        $changed = false;
        Database::transaction(function () use ($def, $enabled, $actor, &$changed): void {
            // kunci baris pengaturan agar dua Super Admin yang menekan bersamaan tidak saling menimpa tanpa jejak
            Database::fetchOne('SELECT setting_value FROM settings WHERE setting_key = ? FOR UPDATE', [$def[0]]);
            if (self::enabledByKey($def[0]) === $enabled) {
                return;
            }
            Setting::set($def[0], $enabled ? '1' : '0');
            SyncState::bump('settings');
            AuditLog::record(
                $enabled ? 'Mengaktifkan fitur' : 'Menonaktifkan fitur', 'Pengaturan', null,
                $def[1] . ($enabled ? ' diaktifkan' : ' dinonaktifkan') . ' untuk semua pengguna (data tidak dihapus)',
                $actor
            );
            $changed = true;
        });
        return ['ok' => true, 'changed' => $changed, 'features' => self::all()];
    }

    private static function enabledByKey(string $key): bool
    {
        // baca langsung dari DB (bukan cache Setting) agar membandingkan dengan nilai terkini setelah kunci baris
        $v = Database::fetchValue('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        return $v === null || $v === '' ? true : $v !== '0';
    }
}
