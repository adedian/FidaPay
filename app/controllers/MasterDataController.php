<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\PaymentPreset;
use App\Models\SyncState;
use App\Services\BankAccountService;
use App\Services\MasterDataService;

/** Master Data — khusus Super Admin (izin master.manage di setiap rute). */
final class MasterDataController extends Controller
{
    /** GET /master-data */
    public function index(Request $request): Response
    {
        return $this->view('master/index', ['initial' => MasterDataService::overview($request->query()) + ['accounts' => BankAccountService::snapshot()]]);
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

    /** PUT /api/master/tariffs  {rows:[{kind, id, amount}], sync_students, dry_run} — Tarif Massal jenis Antar Jemput & Lain-lain */
    public function saveTariffs(Request $request): Response
    {
        $dry = !empty($request->post('dry_run'));
        $r = MasterDataService::saveTariffs(
            $request->post('rows'),
            filter_var($request->post('sync_students', false), FILTER_VALIDATE_BOOLEAN),
            $dry,
            $this->actor()
        );
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        if ($dry) {
            return $this->success($r);
        }
        $msg = $r['changed'] > 0 ? 'Tarif ' . $r['changed'] . ' jenis berhasil disimpan. Berlaku untuk tagihan baru; tagihan lama tidak berubah.' : 'Tidak ada perubahan tarif.';
        return $this->success($this->snapshot() + ['changed' => $r['changed'], 'students' => $r['students']], $msg);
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

    /* ---------- Jenjang ---------- */

    public function storeLevel(Request $request): Response
    {
        $r = MasterDataService::createLevel($request->post(), $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Jenjang berhasil ditambahkan.', 201) : $this->fail($r);
    }

    public function updateLevel(Request $request, int $id): Response
    {
        $r = MasterDataService::updateLevel($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Jenjang berhasil diperbarui.') : $this->fail($r, 'Jenjang tidak ditemukan.');
    }

    public function destroyLevel(Request $request, int $id): Response
    {
        $r = MasterDataService::deleteLevel($id, $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Jenjang berhasil dihapus.') : $this->fail($r, 'Jenjang tidak ditemukan.');
    }

    /* ---------- Kelas ---------- */

    public function saveClass(Request $request): Response
    {
        $r = MasterDataService::saveClass($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        return $this->success(MasterDataService::academicSnapshot(), $r['created'] ? 'Kelas berhasil ditambahkan.' : 'Kelas berhasil diperbarui.', $r['created'] ? 201 : 200);
    }

    public function removeClass(Request $request): Response
    {
        $in = $request->post();
        $r  = MasterDataService::removeClass((string) ($in['jenjang'] ?? ''), (string) ($in['kelas'] ?? ''), $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Kelas berhasil dihapus.') : $this->fail($r, 'Kelas tidak ditemukan.');
    }

    public function destroyClass(Request $request, int $id): Response
    {
        $r = MasterDataService::deleteClass($id, $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Data kelas berhasil dihapus.') : $this->fail($r, 'Kelas tidak ditemukan.');
    }

    /* ---------- Tahun ajaran ---------- */

    public function storeYear(Request $request): Response
    {
        $r = MasterDataService::createYear($request->post(), $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Tahun ajaran berhasil ditambahkan.', 201) : $this->fail($r);
    }

    public function updateYear(Request $request, int $id): Response
    {
        $r = MasterDataService::updateYear($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Tahun ajaran berhasil diperbarui.') : $this->fail($r, 'Tahun ajaran tidak ditemukan.');
    }

    public function activateYear(Request $request, int $id): Response
    {
        $r = MasterDataService::activateYear($id, $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Tahun ajaran aktif diperbarui.') : $this->fail($r, 'Tahun ajaran tidak ditemukan.');
    }

    public function destroyYear(Request $request, int $id): Response
    {
        $r = MasterDataService::deleteYear($id, $this->actor());
        return $r['ok'] ? $this->success(MasterDataService::academicSnapshot(), 'Tahun ajaran berhasil dihapus.') : $this->fail($r, 'Tahun ajaran tidak ditemukan.');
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
        // 409 = data masih dipakai transaksi/riwayat: klien menawarkan "Nonaktifkan" sebagai gantinya
        return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', !empty($r['in_use']) ? 409 : 422, $r['errors'] ?? []);
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }
}
