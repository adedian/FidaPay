<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\BankAccount;
use App\Models\PaymentCategory;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\SyncState;
use App\Services\ReceiptService;

/**
 * Modul Pembayaran: mencatat uang yang diterima dari santri untuk mengurangi sisa tagihan (menu Tagihan).
 * Rekening sumber hanya informasi pencatatan; tidak mengubah saldo rekening dan tidak mengirim apa pun ke Cashflow.
 */
final class PaymentController extends Controller
{
    /** GET /pembayaran — riwayat pembayaran */
    public function index(Request $request): Response
    {
        return $this->view('payments/index', ['initial' => ReceiptService::listing($request->query()) + $this->flags() + [
            'today'      => date('Y-m-d'),
            'categories' => PaymentCategory::names(false),
            'category_meta' => PaymentCategory::meta(),
            'banks'      => BankAccount::options(),
            'statuses'   => Receipt::STATUSES,
        ]]);
    }

    /** GET /pembayaran/tambah[?student_id=] */
    public function create(Request $request): Response
    {
        $pre = null;
        $sid = (int) $request->query('student_id', 0);
        if ($sid > 0 && ($s = Student::find($sid)) !== null) {
            $pre = $s;
        }
        return $this->view('payments/form', ['initial' => [
            'rev'           => SyncState::revision(['payments', 'accounts']),
            'today'         => date('Y-m-d'),
            'banks'         => BankAccount::active(),
            'student'       => $pre,
            'preselect'     => (int) $request->query('item', 0),
            'category_meta' => PaymentCategory::meta(),
            'can_master'    => can('master.manage'),
        ]]);
    }

    /** GET /pembayaran/{id} — detail transaksi */
    public function show(Request $request, int $id): Response
    {
        $receipt = Receipt::find($id);
        if ($receipt === null) {
            throw new HttpException(404);
        }
        return $this->view('payments/show', ['initial' => $this->flags() + [
            'rev'           => SyncState::revision(['payments']),
            'receipt'       => $receipt,
            'category_meta' => PaymentCategory::meta(),
        ]]);
    }

    /** GET /api/payments/list */
    public function list(Request $request): Response
    {
        Session::close();
        return $this->success(ReceiptService::listing($request->query()));
    }

    /** GET /api/payments/{id} */
    public function get(Request $request, int $id): Response
    {
        Session::close();
        $receipt = Receipt::find($id);
        return $receipt === null
            ? $this->error('Transaksi tidak ditemukan.', 404)
            : $this->success(['rev' => SyncState::revision(['payments']), 'receipt' => $receipt]);
    }

    /** GET /api/payments/outstanding/{studentId} — tagihan santri yang masih bersisa */
    public function outstanding(Request $request, int $studentId): Response
    {
        Session::close();
        $data = ReceiptService::studentOutstanding($studentId);
        return $data === null ? $this->error('Santri tidak ditemukan.', 404) : $this->success($data);
    }

    /** POST /api/payments  {bank_account_id, student_id, payment_date, notes, request_key, lines:[{item_id, amount}]} */
    public function store(Request $request): Response
    {
        $r = ReceiptService::create($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['receipt' => $r['receipt']], $r['duplicate'] ? 'Pembayaran ini sudah tersimpan sebelumnya.' : 'Pembayaran berhasil disimpan', $r['duplicate'] ? 200 : 201);
    }

    /** POST /api/payments/{id}/void  {reason} */
    public function void(Request $request, int $id): Response
    {
        $r = ReceiptService::void($id, $request->post('reason', ''), $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Transaksi tidak ditemukan.', 404);
        }
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Pembayaran tidak dapat dibatalkan.', 422, $r['errors'] ?? []);
        }
        return $this->success(['receipt' => $r['receipt']], 'Pembayaran dibatalkan. Sisa tagihan dikembalikan.');
    }

    /** DELETE /api/payments/{id}  {reason?} — hapus transaksi (salah input / tidak jadi); sisa tagihan dikembalikan */
    public function destroy(Request $request, int $id): Response
    {
        $r = ReceiptService::delete($id, $request->post('reason', ''), $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Transaksi tidak ditemukan atau sudah dihapus.', 404);
        }
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Transaksi tidak dapat dihapus.', 422, $r['errors'] ?? []);
        }
        return $this->success(['deleted' => $r['deleted']], 'Transaksi ' . $r['deleted']['code'] . ' dihapus. Sisa tagihan sudah dikembalikan.');
    }

    private function actor(): array
    {
        $user = Auth::user();
        return ['id' => (int) $user['id'], 'name' => (string) $user['name']];
    }

    private function flags(): array
    {
        return [
            'can_create' => can('payments.create'),
            'can_void'   => can('payments.delete'),
            'can_delete' => can('payments.delete'),
        ];
    }
}
