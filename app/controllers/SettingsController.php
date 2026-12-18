<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\FeatureService;
use App\Services\SettingsService;

final class SettingsController extends Controller
{
    /** GET /pengaturan */
    public function index(Request $request): Response
    {
        return $this->view('settings/index', ['initial' => SettingsService::current() + ['can_features' => \App\Core\Auth::can('features.manage')]]);
    }

    /** PUT /api/settings */
    public function update(Request $request): Response
    {
        $u = Auth::user();
        $r = SettingsService::update($request->post(), ['id' => (int) $u['id'], 'name' => (string) $u['name']]);
        return $r['ok'] ? $this->success($r['settings'], 'Pengaturan berhasil disimpan.')
                        : $this->error('Periksa kembali isian Anda.', 422, $r['errors']);
    }

    /** PUT /api/settings/features/{feature}  {enabled: bool} — ON/OFF fitur untuk SEMUA pengguna (Super Admin saja) */
    public function feature(Request $request, string $feature): Response
    {
        $enabled = $request->post('enabled');
        if (!in_array($feature, array_keys(FeatureService::all()), true) || !is_bool($enabled) && !in_array($enabled, ['0', '1', 0, 1], true)) {
            return $this->error('Pengaturan tidak dikenal.', 422);
        }
        $u = Auth::user();
        $r = FeatureService::set($feature, filter_var($enabled, FILTER_VALIDATE_BOOLEAN), ['id' => (int) $u['id'], 'name' => (string) $u['name']]);
        $label = $r['features'][$feature] ? 'diaktifkan' : 'dinonaktifkan';
        return $this->success(['features' => $r['features']], $r['changed'] ? 'Menu Tabungan berhasil ' . $label . ' untuk semua pengguna.' : 'Menu Tabungan sudah ' . $label . '.');
    }

    /** GET /brand/logo — publik (dipakai halaman login); isi tetap berupa PNG yang sudah divalidasi saat diunggah. */
    public function logo(Request $request): Response
    {
        if (SettingsService::logoVersion() === null || ($png = @file_get_contents(SettingsService::logoPath())) === false) {
            return Response::error('Logo belum diatur.', 404);
        }
        return (new Response($png, 200, [
            'Content-Type'            => 'image/png',
            'Content-Length'          => (string) strlen($png),
            'Cache-Control'           => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]));
    }
}
