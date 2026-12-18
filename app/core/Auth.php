<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;

/** Status login berbasis sesi. Pengguna dimuat ulang dari DB tiap request (akun dinonaktifkan = langsung keluar). */
final class Auth
{
    private const ROLE_LABELS = [
        'super_admin' => 'Super Admin',
        'super_admin2' => 'Super Admin 2',
        'admin'       => 'Admin',
        'operator'    => 'Operator',
    ];

    /** Izin yang TIDAK dimiliki Super Admin 2. */
    private const SUPER_ADMIN_ONLY = ['features.manage'];

    private static ?array $user = null;
    private static bool $loaded = false;

    /** Dipanggil setelah kredensial terverifikasi. */
    public static function login(array $user): void
    {
        Session::regenerate(); // cegah session fixation
        Session::set('auth_user_id', (int) $user['id']);
        Csrf::rotate();
        unset($user['password']);
        self::$user   = $user;
        self::$loaded = true;
    }

    public static function logout(): void
    {
        Session::flush();
        Csrf::rotate();
        self::$user   = null;
        self::$loaded = true;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = Session::get('auth_user_id');
        if (!is_int($id)) {
            return self::$user = null;
        }
        self::$user = User::findActiveById($id);
        if (self::$user === null) {
            Session::forget('auth_user_id'); // akun dihapus/dinonaktifkan
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    /** Super Admin atau Super Admin 2. */
    public static function isSuper(): bool
    {
        return in_array(self::role(), ['super_admin', 'super_admin2'], true);
    }

    public static function roleLabel(?string $role = null): string
    {
        return self::ROLE_LABELS[$role ?? (string) self::role()] ?? '-';
    }

    public static function can(string $permission): bool
    {
        $role = self::role();
        if ($role === null) {
            return false;
        }
        if ($role === 'super_admin') {
            return true;
        }
        if ($role === 'super_admin2') {
            // sama persis dengan Super Admin, kecuali izin yang khusus Super Admin (mis. saklar Menu Tabungan)
            return !in_array($permission, self::SUPER_ADMIN_ONLY, true);
        }
        $map = (array) Config::get('permissions', []);
        return in_array($role, $map[$permission] ?? [], true);
    }
}
