<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Services\Export\PdfWriter;
use App\Services\Export\XlsxWriter;
use App\Services\MutationService;

/** Mutasi Kas & Bank: pemasukan/pengeluaran + saldo awal (konsep Mutasi Bank di Cashflow). */
final class MutationController extends Controller
{
    /** GET /mutasi */
    public function index(Request $request): Response
    {
        // sesi sengaja tidak ditutup: token CSRF di <head> dibutuhkan tombol Simpan/Batalkan
        return $this->view('mutations/index', ['initial' => MutationService::pageData($request->query())]);
    }

    /** GET /api/mutations/list */
    public function list(Request $request): Response
    {
        Session::close();
        $d = MutationService::listing($request->query());
        return $this->success($d);
    }

    /** GET /api/mutations/{id} */
    public function get(Request $request, int $id): Response
    {
        Session::close();
        $m = MutationService::get($id);
        return $m === null ? $this->error('Mutasi tidak ditemukan.', 404) : $this->success($m);
    }

    /** POST /api/mutations  {direction, account_id, date, amount, category, party, description, ref_no, note, request_key} */
    public function store(Request $request): Response
    {
        $r = MutationService::create($request->post(), $this->actor());
        if (!$r['ok']) {
            return $this->fail($r);
        }
        return $this->success($r['mutation'], !empty($r['duplicate']) ? 'Mutasi sudah tercatat.' : 'Mutasi berhasil dicatat.', !empty($r['duplicate']) ? 200 : 201);
    }

    /** PUT /api/mutations/{id} */
    public function update(Request $request, int $id): Response
    {
        $r = MutationService::update($id, $request->post(), $this->actor());
        return $r['ok'] ? $this->success($r['mutation'], 'Mutasi berhasil diperbarui.') : $this->fail($r);
    }

    /** POST /api/mutations/{id}/void  {reason} */
    public function void(Request $request, int $id): Response
    {
        $r = MutationService::void($id, $request->post()['reason'] ?? '', $this->actor());
        return $r['ok'] ? $this->success(null, 'Mutasi dibatalkan.') : $this->fail($r);
    }

    /** GET /api/mutations/export?format=xlsx|pdf (+ filter) */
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
        AuditLog::record('Mengekspor laporan', 'Laporan', null, 'Mutasi Kas & Bank (' . $format . ') — ' . $res['rows'] . ' baris');
        return new Response($body, 200, [
            'Content-Type'        => $format === 'pdf' ? PdfWriter::MIME : XlsxWriter::MIME,
            'Content-Disposition' => 'attachment; filename="mutasi-kas-bank-' . date('Ymd-His') . '.' . $format . '"',
            'Content-Length'      => (string) strlen($body),
        ]);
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
