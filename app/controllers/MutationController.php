<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\MutationService;

/** API pencatatan Pemasukan Lain (BM) & Pengeluaran (BK) pada menu Pembayaran. Daftar & ekspor ada di PaymentController. */
final class MutationController extends Controller
{
    /** GET /api/mutations/{id} */
    public function get(Request $request, int $id): Response
    {
        Session::close();
        $m = MutationService::get($id);
        return $m === null ? $this->error('Transaksi tidak ditemukan.', 404) : $this->success($m);
    }

    /** POST /api/mutations  {direction, account_id, date, amount, category, party, description, ref_no, note, request_key} */
    public function store(Request $request): Response
    {
        $r = MutationService::create($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        return $this->success($r['mutation'], !empty($r['duplicate']) ? 'Transaksi sudah tercatat.' : 'Transaksi berhasil dicatat.', !empty($r['duplicate']) ? 200 : 201);
    }

    /** PUT /api/mutations/{id} */
    public function update(Request $request, int $id): Response
    {
        $r = MutationService::update($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success($r['mutation'], 'Transaksi berhasil diperbarui.') : $this->fail($r);
    }

    /** POST /api/mutations/{id}/void  {reason} */
    public function void(Request $request, int $id): Response
    {
        $r = MutationService::void($id, $request->post()['reason'] ?? '', $this->actor());
        return $r['ok'] ? $this->success(null, 'Transaksi dibatalkan. Saldo diperbarui.') : $this->fail($r);
    }

    private function fail(array $r): Response
    {
        if (!empty($r['notfound'])) {
            throw new HttpException(404);
        }
        return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }
}
