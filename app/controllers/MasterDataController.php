<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\PaymentPreset;
use App\Models\SyncState;
use App\Services\MasterDataService;

/** Master Data — khusus Super Admin (izin master.manage di setiap rute). */
final class MasterDataController extends Controller
{
    /** GET /master-data */
    public function index(Request $request): Response
    {
        return $this->view('master/index', ['initial' => MasterDataService::overview($request->query())]);
    }

    /** GET /api/master/fees — grid tarif santri (cari/filter/paginasi; polling realtime juga memakai ini) */
    public function fees(Request $request): Response
    {
        Session::close();
        return $this->success(MasterDataService::feeListing($request->query()) + ['rev' => SyncState::revision(['master', 'students'])]);
    }

    /** PUT /api/master/fees  {rows:[{student_id, fees:{kode:{amount, description}}}]} */
    public function saveFees(Request $request): Response
    {
        $r = MasterDataService::saveFees($request->post('rows'), $this->actor());
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success($r, $r['saved'] > 0 ? 'Tarif ' . $r['saved'] . ' santri berhasil disimpan.' : 'Tidak ada perubahan tarif.');
    }

    /** POST /api/master/fees/apply  {category, amount, description, jenjang, kelas, mode, dry_run} */
    public function applyFees(Request $request): Response
    {
        $r = MasterDataService::applyFee($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success($r, $r['dry_run'] ? '' : 'Tarif diterapkan ke ' . $r['changed'] . ' santri.');
    }

    /* ---------- Kategori ---------- */

    public function storeCategory(Request $request): Response
    {
        $r = MasterDataService::createCategory($request->post(), $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Kategori berhasil ditambahkan.', 201) : $this->fail($r);
    }

    public function updateCategory(Request $request, int $id): Response
    {
        $r = MasterDataService::updateCategory($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Kategori berhasil diperbarui.') : $this->fail($r, 'Kategori tidak ditemukan.');
    }

    public function categoryStatus(Request $request, int $id): Response
    {
        $active = filter_var($request->post('active', false), FILTER_VALIDATE_BOOLEAN);
        $r = MasterDataService::setCategoryActive($id, $active, $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), $active ? 'Kategori diaktifkan.' : 'Kategori dinonaktifkan.') : $this->fail($r, 'Kategori tidak ditemukan.');
    }

    public function destroyCategory(Request $request, int $id): Response
    {
        $r = MasterDataService::deleteCategory($id, $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Kategori berhasil dihapus.') : $this->fail($r, 'Kategori tidak ditemukan.');
    }

    /* ---------- Jenis / nama item ---------- */

    public function storePreset(Request $request): Response
    {
        $r = MasterDataService::createPreset($request->post(), $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Jenis item berhasil ditambahkan.', 201) : $this->fail($r);
    }

    public function updatePreset(Request $request, int $id): Response
    {
        $r = MasterDataService::updatePreset($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Jenis item berhasil diperbarui.') : $this->fail($r, 'Jenis item tidak ditemukan.');
    }

    public function destroyPreset(Request $request, int $id): Response
    {
        $r = MasterDataService::deletePreset($id, $this->actor());
        return $r['ok'] ? $this->success($this->snapshot(), 'Jenis item berhasil dihapus.') : $this->fail($r, 'Jenis item tidak ditemukan.');
    }

    /* ---------- Util ---------- */

    private function snapshot(): array
    {
        return [
            'rev'        => SyncState::revision(['master', 'students']),
            'categories' => MasterDataService::categoryRows(),
            'presets'    => PaymentPreset::all(),
        ];
    }

    private function fail(array $r, string $notFound = 'Data tidak ditemukan.'): Response
    {
        if (!empty($r['notfound'])) {
            return $this->error($notFound, 404);
        }
        return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }
}
