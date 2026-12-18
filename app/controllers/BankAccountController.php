<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\BankAccountService;

/** Master Rekening (Super Admin; izin master.manage di setiap rute). Rekening sumber pembayaran: hanya data acuan. */
final class BankAccountController extends Controller
{
    /** POST /api/master/accounts */
    public function store(Request $request): Response
    {
        $r = BankAccountService::save(null, $request->post(), $this->actor());
        return $r['ok'] ? $this->success(BankAccountService::snapshot(), 'Rekening berhasil ditambahkan.', 201) : $this->fail($r);
    }

    /** PUT /api/master/accounts/{id} */
    public function update(Request $request, int $id): Response
    {
        $r = BankAccountService::save($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success(BankAccountService::snapshot(), 'Rekening berhasil diperbarui.') : $this->fail($r);
    }

    /** DELETE /api/master/accounts/{id} */
    public function destroy(Request $request, int $id): Response
    {
        $r = BankAccountService::delete($id, $this->actor());
        return $r['ok'] ? $this->success(BankAccountService::snapshot(), 'Rekening berhasil dihapus.') : $this->fail($r);
    }

    private function fail(array $r): Response
    {
        if (!empty($r['notfound'])) {
            return $this->error('Rekening tidak ditemukan.', 404);
        }
        return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', !empty($r['in_use']) ? 409 : 422, $r['errors'] ?? []);
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }
}
