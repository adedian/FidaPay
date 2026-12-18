<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\SyncState;
use App\Services\FeatureService;
use App\Core\View;

/** Endpoint polling realtime: satu pembacaan ringan atas tabel sync_state. */
final class SyncController extends Controller
{
    public function check(Request $request): Response
    {
        Session::close(); // lepas session lock: polling tidak boleh memblokir request lain
        $scopes = array_filter(explode(',', (string) $request->query('scopes', 'savings')));
        // 'features' = pengaturan global (Menu Tabungan, dst.): klien membandingkannya agar sidebar langsung mengikuti perubahan
        return $this->success(['rev' => SyncState::revision($scopes), 'features' => FeatureService::all()]);
    }

    /** GET /api/nav — isi sidebar terkini untuk pengguna ini (dipakai saat pengaturan fitur berubah). */
    public function nav(Request $request): Response
    {
        $path = (string) $request->query('path', '');
        $path = preg_match('#^/[A-Za-z0-9/_\-]{0,100}$#', $path) ? $path : null; // hanya untuk menandai menu aktif; tidak pernah ditampilkan
        Auth::user(); // muat pengguna dari sesi sebelum sesi dilepas
        Session::close();
        return $this->success(['html' => View::render('partials/nav', ['groups' => nav_groups($path)], null), 'features' => FeatureService::all()]);
    }
}
