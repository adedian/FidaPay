<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Session;
use App\Core\Url;

/** Escape output HTML (XSS). Gunakan untuk SEMUA data dinamis di view. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return Url::to($path);
}

function asset(string $path): string
{
    return Url::asset($path);
}

function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/**
 * Pilihan <option> jenjang dari Master Jenjang (jenjang nonaktif diberi tanda). $placeholder ditaruh paling atas
 * dengan nilai kosong ("Semua", "Pilih jenjang"); null = tanpa placeholder.
 */
function jenjang_options(?string $placeholder = null): string
{
    $html = $placeholder === null ? '' : '<option value="">' . e($placeholder) . '</option>';
    foreach (\App\Models\Level::all() as $code => $l) {
        $html .= '<option value="' . e($code) . '">' . e($code) . ($l['is_active'] ? '' : ' (nonaktif)') . '</option>';
    }
    return $html;
}

/** Ikon dari sprite (public/assets/icons/sprite.svg). Hanya nama statis dari kode, bukan input pengguna. */
function icon(string $name, string $class = ''): string
{
    return '<svg class="icon' . ($class !== '' ? ' ' . e($class) : '') . '" aria-hidden="true" focusable="false">'
        . '<use href="' . e(Url::asset('icons/sprite.svg')) . '#' . e($name) . '"></use></svg>';
}

/** JSON aman untuk <script type="application/json"> (mencegah penutupan tag / injeksi). */
function json_for_script(mixed $data): string
{
    return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** Inisial untuk avatar: "Ahmad Fauzan" -> "AF". */
function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

/**
 * Menu sidebar yang boleh dilihat pengguna saat ini.
 * Item biasa: {label, icon, path, perm, ready, active}. Menu induk: {label, icon, id, children[], active, open}.
 * @return array<int, array{label:?string, items:array}>
 */
function nav_groups(?string $path = null): array
{
    $current = $path ?? App\Core\Request::current()?->path() ?? '/';
    $showPlanned = (bool) Config::get('app.show_planned_menu', false);
    $nav = (array) Config::get('navigation', []);

    // Hanya item dengan kecocokan TERPANJANG yang aktif (/tabungan/tambah tidak ikut menyorot /tabungan).
    $best = '';
    foreach ($nav as $group) {
        foreach ($group['items'] as $item) {
            foreach (isset($item['children']) ? $item['children'] : [$item] as $leaf) {
                $p = $leaf['path'];
                if ($leaf['ready'] && ($current === $p || str_starts_with($current, $p . '/')) && strlen($p) > strlen($best)) {
                    $best = $p;
                }
            }
        }
    }

    $visible = static fn (array $leaf): bool => Auth::can($leaf['perm']) && ($leaf['ready'] || $showPlanned);

    $groups = [];
    foreach ($nav as $group) {
        $items = [];
        foreach ($group['items'] as $item) {
            if (isset($item['feature']) && !feature_enabled((string) $item['feature'])) {
                continue; // fitur dimatikan Super Admin: menu induk beserta submenunya tidak tampil untuk siapa pun
            }
            if (isset($item['children'])) {
                $kids = [];
                foreach ($item['children'] as $child) {
                    if ($visible($child)) {
                        $child['active'] = $child['ready'] && $child['path'] === $best;
                        $kids[] = $child;
                    }
                }
                if ($kids) {
                    $item['children'] = $kids;
                    $item['active']   = in_array(true, array_column($kids, 'active'), true);
                    $items[] = $item;
                }
                continue;
            }
            if ($visible($item)) {
                $item['active'] = $item['ready'] && $item['path'] === $best;
                $items[] = $item;
            }
        }
        if ($items) {
            $groups[] = ['label' => $group['label'], 'items' => $items];
        }
    }
    return $groups;
}

/**
 * Tab bar bawah (tampilan ponsel/tablet): pintasan ke halaman yang paling sering dibuka, sesuai izin pengguna.
 * Tab "Menu" (membuka daftar menu lengkap) ditambahkan oleh layout.
 * @return array<int, array{label:string, icon:string, path:string, active:bool}>
 */
function mobile_tabs(?string $path = null): array
{
    $current = $path ?? App\Core\Request::current()?->path() ?? '/';
    $defs = [
        ['Beranda',    'layout-dashboard', '/dashboard',  'dashboard.view'],
        ['Pembayaran', 'banknote',         '/pembayaran', 'payments.view'],
        ['Tagihan',    'file-text',        '/tagihan',    'payments.view'],
        ['Santri',     'users',            '/santri',     'students.view'],
    ];
    $tabs = [];
    foreach ($defs as [$label, $icon, $p, $perm]) {
        if (Auth::can($perm) && nav_ready($p)) {
            $tabs[] = ['label' => $label, 'icon' => $icon, 'path' => $p, 'active' => $current === $p || str_starts_with($current, $p . '/')];
        }
    }
    return $tabs;
}

/**
 * Tujuan cadangan tombol "Kembali" (halaman induk yang logis). Tombol memakai riwayat browser bila pengunjung datang dari
 * halaman lain di aplikasi ini, jadi tujuan ini hanya dipakai saat halaman dibuka langsung. null = tanpa tombol (Dashboard).
 * @return array{url:string,label:string}|null
 */
function back_target(): ?array
{
    $path = App\Core\Request::current()?->path() ?? '/';
    $rules = [
        '#^/dashboard$#'              => null,
        '#^/tabungan/alumni/\d+$#'    => ['/tabungan/alumni', 'Tabungan Alumni'],
        '#^/tabungan/santri/\d+$#'    => ['/tabungan', 'Riwayat Tabungan'],
        '#^/laporan/alumni$#'         => ['/laporan', 'Laporan Tabungan'],
        '#^/pembayaran/.+#'           => ['/pembayaran', 'Pembayaran'],
        '#^/tagihan/.+#'              => ['/tagihan', 'Tagihan'],
        '#^/santri/kenaikan$#'        => ['/santri', 'Data Santri'],
    ];
    foreach ($rules as $re => $target) {
        if (preg_match($re, $path)) {
            return $target === null ? null : ['url' => $target[0], 'label' => $target[1]];
        }
    }
    return ['url' => '/dashboard', 'label' => 'Dashboard'];
}

/** Apakah halaman dengan path ini sudah dibangun (menurut config/navigation.php)? */
function nav_ready(string $path): bool
{
    foreach ((array) Config::get('navigation', []) as $group) {
        foreach ($group['items'] as $item) {
            foreach (isset($item['children']) ? $item['children'] : [$item] as $leaf) {
                if ($leaf['path'] === $path) {
                    return (bool) $leaf['ready'];
                }
            }
        }
    }
    return false;
}

/** Fitur yang bisa dimatikan Super Admin (Pengaturan), mis. feature_enabled('tabungan'). Berlaku untuk semua peran. */
function feature_enabled(string $feature): bool
{
    return \App\Services\FeatureService::enabled($feature);
}

/** Pengguna yang sedang login (tanpa hash password) atau null. */
function auth_user(): ?array
{
    return Auth::user();
}

/** Cek izin pengguna saat ini, mis. can('savings.edit'). */
function can(string $permission): bool
{
    return Auth::can($permission);
}

/** Pesan flash dari request sebelumnya. */
function flash(string $key, mixed $default = null): mixed
{
    return Session::flashed($key, $default);
}

/** Nilai input lama (setelah validasi gagal & redirect). */
function old(string $key, mixed $default = ''): mixed
{
    $old = Session::flashed('old', []);
    return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
}
