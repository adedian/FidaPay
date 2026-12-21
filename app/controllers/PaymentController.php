<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Mutation;
use App\Models\PaymentCategory;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\SyncState;
use App\Services\Export\PdfWriter;
use App\Services\Export\XlsxWriter;
use App\Services\MutationService;
use App\Services\ReceiptService;

/**
 * Menu Pembayaran: satu daftar transaksi uang masuk & keluar per kas/rekening (konsep Mutasi Bank di Cashflow MRB).
 *  - Tambah Pembayaran: pembayaran tagihan santri (BYR, mengurangi sisa tagihan) atau pemasukan lain (BM).
 *  - Tambah Pengeluaran: uang keluar (BK), saldo tidak boleh minus.
 * Saldo rekening = saldo awal + pembayaran/pemasukan − pengeluaran (± penyesuaian). Tidak ada menu Mutasi terpisah.
 */
final class PaymentController extends Controller
{
    /** GET /pembayaran — daftar transaksi (uang masuk & keluar) */
    public function index(Request $request): Response
    {
        if (!Mutation::ready()) {
            throw new HttpException(503, 'Menu Pembayaran butuh migrasi database 014. Jalankan "php tools/migrate.php" (atau impor database/migrations/014_mutasi_kas_bank.sql), lalu muat ulang halaman.');
        }
        // sesi sengaja tidak ditutup: token CSRF di <head> dibutuhkan tombol Simpan/Batalkan
        return $this->view('payments/index', ['initial' => MutationService::pageData($request->query())]);
    }

    /** GET /mutasi — alamat lama menu Mutasi; kini menjadi halaman Pembayaran (tetap membawa filter) */
    public function legacyMutations(Request $request): Response
    {
        $qs = http_build_query(array_filter($request->query(), static fn ($v) => is_string($v) && $v !== ''));
        return $this->redirect('/pembayaran' . ($qs !== '' ? '?' . $qs : ''));
    }

    /** GET /api/payments/export?format=xlsx|pdf (+ filter) */
    public function export(Request $request): Response
    {
        Session::close();
        $format = (string) $request->query('format', 'xlsx');
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            return $this->error('Format ekspor tidak dikenal.', 422);
        }
        $res = MutationService::table($request->query(), (string) Auth::user()['name']);
        if ($res['rows'] > MutationService::EXPORT_MAX) {
            return $this->error('Data terlalu banyak (' . number_format($res['rows'], 0, ',', '.') . ' baris). Persempit filter terlebih dahulu.', 422);
        }
        if ($format === 'pdf' && $res['rows'] > PdfWriter::MAX_ROWS) {
            return $this->error('Data terlalu banyak untuk PDF. Persempit filter atau gunakan Excel.', 422);
        }
        $body = $format === 'pdf' ? PdfWriter::render($res['table'], config('app.name', 'FidaPay') . ' — dibuat oleh ' . config('app.author', '')) : XlsxWriter::render($res['table']);
        AuditLog::record('Mengekspor laporan', 'Laporan', null, 'Daftar Transaksi Pembayaran (' . $format . ') — ' . $res['rows'] . ' baris');
        return new Response($body, 200, [
            'Content-Type'        => $format === 'pdf' ? PdfWriter::MIME : XlsxWriter::MIME,
            'Content-Disposition' => 'attachment; filename="transaksi-pembayaran-' . date('Ymd-His') . '.' . $format . '"',
            'Content-Length'      => (string) strlen($body),
        ]);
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

    /** GET /pembayaran/pengeluaran/tambah — form Tambah Pengeluaran (uang keluar, nomor BK) */
    public function createExpense(Request $request): Response
    {
        if (!Mutation::ready()) {
            throw new HttpException(503, 'Menu Pembayaran butuh migrasi database 014. Jalankan "php tools/migrate.php" (atau impor database/migrations/014_mutasi_kas_bank.sql), lalu muat ulang halaman.');
        }
        return $this->view('payments/expense', ['initial' => [
            'rev'        => SyncState::revision(['payments', 'accounts']),
            'today'      => date('Y-m-d'),
            'banks'      => array_map(static fn (array $b): array => ['id' => $b['id'], 'label' => $b['label'], 'type' => $b['type'], 'saldo' => (int) $b['saldo']], BankAccount::active()),
            'categories' => Mutation::categories('out'),
            'can_master' => can('master.manage'),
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

    /** GET /api/payments/list — daftar transaksi (uang masuk & keluar) sesuai filter */
    public function list(Request $request): Response
    {
        Session::close();
        return $this->success(MutationService::listing($request->query()));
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
