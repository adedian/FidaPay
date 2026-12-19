<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\BankAccount;
use App\Models\PaymentCategory;
use App\Services\BankAccountService;
use App\Services\MasterDataService;

/**
 * "Tambah Cepat": tambah data master dari dalam form transaksi tanpa pindah halaman.
 * Setiap jenis master punya endpoint dan isian sendiri; validasi, duplikat, audit log, dan sinkronisasi memakai
 * layanan Master Data yang sama dengan halaman Master Data (izin master.manage di setiap rute).
 * Respons membawa data terbaru agar dropdown di form diperbarui tanpa memuat ulang halaman.
 */
final class QuickAddController extends Controller
{
    /** POST /api/quick-add/preset — jenis Antar Jemput atau nama pembayaran Lain-lain */
    public function preset(Request $request): Response
    {
        $r = MasterDataService::createPreset($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        PaymentCategory::flush();
        return $this->success(['item' => $r['preset'], 'category_meta' => PaymentCategory::meta()], 'Berhasil ditambahkan ke Master Data.', 201);
    }

    /** POST /api/quick-add/category — kategori / jenis tagihan baru */
    public function category(Request $request): Response
    {
        $r = MasterDataService::createCategory($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        PaymentCategory::flush();
        return $this->success([
            'item'          => $r['category'],
            'category_meta' => PaymentCategory::meta(),
            'categories'    => PaymentCategory::names(true),
        ], 'Kategori berhasil ditambahkan ke Master Data.', 201);
    }

    /** POST /api/quick-add/account — kas atau rekening sumber pembayaran */
    public function account(Request $request): Response
    {
        $r = BankAccountService::save(null, $request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        $item = null;
        foreach (BankAccount::options() as $b) {
            if ((int) $b['id'] === (int) $r['id']) {
                $item = $b;
            }
        }
        return $this->success(['item' => $item, 'banks' => BankAccount::options()], 'Kas/rekening berhasil ditambahkan ke Master Data.', 201);
    }

    private function fail(array $r): Response
    {
        return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }
}
