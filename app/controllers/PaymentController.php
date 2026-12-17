<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Payment;
use App\Models\PaymentCategory;
use App\Models\Student;
use App\Models\SyncState;
use App\Services\PaymentService;

/** Modul Pembayaran: SPP, Antar Jemput, Lain-lain (banyak komponen per santri, bisa dicicil). */
final class PaymentController extends Controller
{
    /** GET /pembayaran — daftar transaksi */
    public function index(Request $request): Response
    {
        return $this->view('payments/index', ['initial' => PaymentService::listing($request->query()) + $this->flags() + [
            'months'     => bulan_list(),
            'today'      => date('Y-m-d'),
            'categories' => PaymentCategory::names(false),
            'category_meta' => PaymentCategory::meta(),
            'statuses'   => Payment::STATUSES,
        ]]);
    }

    /** GET /pembayaran/tambah[?student_id=] */
    public function create(Request $request): Response
    {
        $pre = null;
        $sid = (int) $request->query('student_id', 0);
        if ($sid > 0 && ($s = Student::find($sid)) !== null && $s['status'] === 'aktif') {
            $pre = $s;
        }
        return $this->view('payments/form', ['initial' => [
            'mode'       => 'create',
            'rev'        => SyncState::revision(['payments']),
            'today'      => date('Y-m-d'),
            'month'      => (int) date('n'),
            'year'       => (int) date('Y'),
            'student'    => $pre,
            'payment'    => null,
            'months'     => bulan_list(),
            'categories' => PaymentCategory::names(true),
            'category_meta' => PaymentCategory::meta(),
        ]]);
    }

    /** GET /pembayaran/{id}/ubah */
    public function edit(Request $request, int $id): Response
    {
        $payment = Payment::find($id);
        if ($payment === null) {
            throw new HttpException(404);
        }
        return $this->view('payments/form', ['initial' => [
            'mode'       => 'edit',
            'rev'        => SyncState::revision(['payments']),
            'today'      => date('Y-m-d'),
            'month'      => (int) date('n'),
            'year'       => (int) date('Y'),
            'student'    => null,
            'payment'    => $payment,
            'months'     => bulan_list(),
            'categories' => PaymentCategory::names(true),
            'category_meta' => PaymentCategory::meta(),
        ]]);
    }

    /** GET /pembayaran/{id} — detail + riwayat pembayaran */
    public function show(Request $request, int $id): Response
    {
        $payment = Payment::find($id);
        if ($payment === null) {
            throw new HttpException(404);
        }
        return $this->view('payments/show', ['initial' => $this->flags() + [
            'rev'     => SyncState::revision(['payments']),
            'payment' => $payment,
            'today'   => date('Y-m-d'),
            'category_meta' => PaymentCategory::meta(),
        ]]);
    }

    /** GET /api/payments/list */
    public function list(Request $request): Response
    {
        Session::close();
        return $this->success(PaymentService::listing($request->query()));
    }

    /** GET /api/payments/{id} */
    public function get(Request $request, int $id): Response
    {
        Session::close();
        $payment = Payment::find($id);
        return $payment === null
            ? $this->error('Transaksi tidak ditemukan atau sudah dihapus.', 404)
            : $this->success(['rev' => SyncState::revision(['payments']), 'payment' => $payment]);
    }

    /** GET /api/payments/student/{id} — komponen & tunggakan santri (cek duplikat di form) */
    public function studentSnapshot(Request $request, int $id): Response
    {
        Session::close();
        if (Student::find($id) === null) {
            return $this->error('Santri tidak ditemukan.', 404);
        }
        return $this->success(PaymentService::studentSnapshot($id));
    }

    /** POST /api/payments */
    public function store(Request $request): Response
    {
        $r = PaymentService::create($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['payment' => $r['payment']], 'Pembayaran berhasil disimpan', 201);
    }

    /** PUT /api/payments/{id} */
    public function update(Request $request, int $id): Response
    {
        $r = PaymentService::update($id, $request->post(), $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Transaksi tidak ditemukan atau sudah dihapus.', 404);
        }
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['payment' => $r['payment']], 'Pembayaran berhasil diperbarui');
    }

    /** DELETE /api/payments/{id} */
    public function destroy(Request $request, int $id): Response
    {
        $r = PaymentService::delete($id, $this->actor());
        return !empty($r['notfound'])
            ? $this->error('Transaksi tidak ditemukan atau sudah dihapus.', 404)
            : $this->success(null, 'Transaksi pembayaran berhasil dihapus');
    }

    /** POST /api/payments/items/{id}/installments  {paid_at, amount, note} */
    public function addInstallment(Request $request, int $id): Response
    {
        $r = PaymentService::addInstallment($id, $request->post(), $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Komponen tidak ditemukan atau sudah dihapus.', 404);
        }
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['payment' => $r['payment']], 'Pembayaran berhasil dicatat', 201);
    }

    /** DELETE /api/payments/installments/{id} */
    public function deleteInstallment(Request $request, int $id): Response
    {
        $r = PaymentService::deleteInstallment($id, $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Catatan pembayaran tidak ditemukan atau sudah dihapus.', 404);
        }
        return $this->success(['payment' => $r['payment']], 'Catatan pembayaran berhasil dihapus');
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
            'can_edit'   => can('payments.edit'),
            'can_delete' => can('payments.delete'),
        ];
    }
}
