<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\Student;
use App\Models\SyncState;
use App\Services\InvoiceService;

/** Modul Tagihan: kewajiban pembayaran santri (SPP, Antar Jemput, Lain-lain). Uang yang diterima dicatat di modul Pembayaran. */
final class InvoiceController extends Controller
{
    /** GET /tagihan — daftar tagihan */
    public function index(Request $request): Response
    {
        return $this->view('invoices/index', ['initial' => InvoiceService::listing($request->query()) + $this->flags() + [
            'months'        => bulan_list(),
            'today'         => date('Y-m-d'),
            'categories'    => PaymentCategory::names(false),
            'category_meta' => PaymentCategory::meta(),
            'statuses'      => Invoice::STATUSES,
        ]]);
    }

    /** GET /tagihan/tambah[?student_id=] */
    public function create(Request $request): Response
    {
        $pre = null;
        $sid = (int) $request->query('student_id', 0);
        if ($sid > 0 && ($s = Student::find($sid)) !== null && $s['status'] === 'aktif') {
            $pre = $s;
        }
        return $this->view('invoices/form', ['initial' => $this->formData('create') + ['student' => $pre, 'invoice' => null]]);
    }

    /** GET /tagihan/{id}/ubah */
    public function edit(Request $request, int $id): Response
    {
        $invoice = Invoice::find($id);
        if ($invoice === null) {
            throw new HttpException(404);
        }
        return $this->view('invoices/form', ['initial' => $this->formData('edit') + ['student' => null, 'invoice' => $invoice]]);
    }

    /** GET /tagihan/{id} — detail + riwayat pembayarannya */
    public function show(Request $request, int $id): Response
    {
        $invoice = Invoice::find($id);
        if ($invoice === null) {
            throw new HttpException(404);
        }
        return $this->view('invoices/show', ['initial' => $this->flags() + [
            'rev'           => SyncState::revision(['payments']),
            'invoice'       => $invoice,
            'today'         => date('Y-m-d'),
            'months'        => bulan_list(),
            'category_meta' => PaymentCategory::meta(),
        ]]);
    }

    /** GET /api/invoices/list */
    public function list(Request $request): Response
    {
        Session::close();
        return $this->success(InvoiceService::listing($request->query()));
    }

    /** GET /api/invoices/{id} */
    public function get(Request $request, int $id): Response
    {
        Session::close();
        $invoice = Invoice::find($id);
        return $invoice === null
            ? $this->error('Tagihan tidak ditemukan atau sudah dihapus.', 404)
            : $this->success(['rev' => SyncState::revision(['payments']), 'invoice' => $invoice]);
    }

    /** GET /api/invoices/student/{id} — tarif baku & tagihan santri (nominal otomatis, cek duplikat di form) */
    public function studentSnapshot(Request $request, int $id): Response
    {
        Session::close();
        if (Student::find($id) === null) {
            return $this->error('Santri tidak ditemukan.', 404);
        }
        return $this->success(InvoiceService::studentSnapshot($id));
    }

    /** POST /api/invoices */
    public function store(Request $request): Response
    {
        $r = InvoiceService::create($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['invoice' => $r['invoice']], 'Tagihan berhasil dibuat', 201);
    }

    /** PUT /api/invoices/{id} */
    public function update(Request $request, int $id): Response
    {
        $r = InvoiceService::update($id, $request->post(), $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Tagihan tidak ditemukan atau sudah dihapus.', 404);
        }
        if (!$r['ok']) {
            return $this->error($r['message'] ?? 'Periksa kembali isian Anda.', 422, $r['errors'] ?? []);
        }
        return $this->success(['invoice' => $r['invoice']], 'Tagihan berhasil diperbarui');
    }

    /** DELETE /api/invoices/{id} */
    public function destroy(Request $request, int $id): Response
    {
        $r = InvoiceService::delete($id, $this->actor());
        if (!empty($r['notfound'])) {
            return $this->error('Tagihan tidak ditemukan atau sudah dihapus.', 404);
        }
        return $r['ok'] ? $this->success(null, 'Tagihan berhasil dihapus') : $this->error($r['message'] ?? 'Tagihan tidak dapat dihapus.', 422);
    }

    private function formData(string $mode): array
    {
        return [
            'mode'          => $mode,
            'rev'           => SyncState::revision(['payments']),
            'today'         => date('Y-m-d'),
            'month'         => (int) date('n'),
            'year'          => (int) date('Y'),
            'months'        => bulan_list(),
            'categories'    => PaymentCategory::names(true),
            'category_meta' => PaymentCategory::meta(),
            'can_master'    => can('master.manage'),
        ];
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
