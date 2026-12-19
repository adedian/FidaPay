<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\PaymentCategory;
use App\Models\AuditLog;
use App\Models\Recap;
use App\Services\Export\PdfWriter;
use App\Services\Export\XlsxWriter;
use App\Services\RecapService;

/** Rekap Tarif Transaksi & Rekap Tagihan Santri (baca-saja): halaman, cetak, dan ekspor. */
final class RecapController extends Controller
{
    /** Query string yang diteruskan ke cetak/ekspor/detail (hanya kunci filter yang dikenal, nilai kosong dibuang). */
    private static function qs(array $f, array $keys): string
    {
        $out = [];
        foreach ($keys as $k) {
            $v = $f[$k] ?? '';
            if ($v !== '' && $v !== 0) {
                $out[$k] = $v;
            }
        }
        return http_build_query($out);
    }

    private const TARIF_KEYS  = ['category', 'jenis', 'status', 'from', 'to', 'month', 'year'];
    private const SANTRI_KEYS = ['q', 'nis', 'category', 'status', 'from', 'to', 'month', 'year'];
    private const INVOICE_KEYS = ['category', 'status', 'from', 'to', 'month', 'year'];

    /** GET /rekap/tarif */
    public function tarif(Request $request): Response
    {
        Session::close();
        $data = RecapService::tarif($request->query());
        $f = $data['filters'];
        return $this->view('recap/tarif', [
            'data'       => $data,
            'categories' => PaymentCategory::names(false),
            'years'      => RecapService::years(),
            'jenis'      => Recap::jenisOptions($f['category']),
            'canExport'  => can('reports.export'),
            'query'      => self::qs($f, self::TARIF_KEYS),
        ]);
    }

    /** GET /print/rekap-tarif */
    public function printTarif(Request $request): Response
    {
        $data = RecapService::tarif($request->query());
        $f = $data['filters'];
        $user = Auth::user();
        return $this->view('print/rekap_tarif', [
            'data'   => $data,
            'filter' => RecapService::filterLabel($f, false),
            'p'      => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'     => (string) $user['name'],
            'back'   => ['/rekap/tarif' . (($q = self::qs($f, self::TARIF_KEYS)) !== '' ? '?' . $q : ''), 'Rekap Tarif Transaksi'],
            'action' => url('/print/rekap-tarif'),
            'hidden' => array_filter($f, static fn ($v, $k) => in_array($k, self::TARIF_KEYS, true) && $v !== '' && $v !== 0, ARRAY_FILTER_USE_BOTH),
            'logRef' => 'rekap-tarif',
        ], 'layouts/print');
    }

    /** GET /rekap/tarif/export?format=xlsx|pdf */
    public function exportTarif(Request $request): Response
    {
        $format = (string) $request->query('format', 'xlsx');
        $res = RecapService::tarifTable($request->query(), (string) Auth::user()['name']);
        return $this->download($res, $format, 'rekap-tarif', 'Rekap Tarif Transaksi', RecapService::filterLabel(RecapService::filters($request->query()), false));
    }

    /** GET /rekap/tagihan */
    public function santri(Request $request): Response
    {
        Session::close();
        $data = RecapService::santri($request->query());
        $f = $data['filters'];
        return $this->view('recap/santri', [
            'data'       => $data,
            'categories' => PaymentCategory::names(false),
            'years'      => RecapService::years(),
            'canExport'  => can('reports.export'),
            'query'      => self::qs($f, self::SANTRI_KEYS),
            'detailQs'   => self::qs($f, self::INVOICE_KEYS),
        ]);
    }

    /** GET /rekap/tagihan/{id} — rincian tagihan satu santri */
    public function santriDetail(Request $request, int $id): Response
    {
        Session::close();
        $d = RecapService::santriDetail($id, $request->query());
        if ($d === null) {
            throw new HttpException(404);
        }
        $f = $d['filters'];
        return $this->view('recap/santri_detail', [
            'd'      => $d,
            'query'  => self::qs($f, self::INVOICE_KEYS),
            'backQs' => self::qs($f, self::INVOICE_KEYS),
        ]);
    }

    /** GET /print/rekap-tagihan — semua santri sesuai filter */
    public function printAll(Request $request): Response
    {
        $data = RecapService::santri($request->query());
        $f = $data['filters'];
        $user = Auth::user();
        return $this->view('print/rekap_tagihan', [
            'mode'   => 'all',
            'data'   => $data,
            'detail' => null,
            'filter' => RecapService::filterLabel($f, true),
            'p'      => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'     => (string) $user['name'],
            'back'   => ['/rekap/tagihan' . (($q = self::qs($f, self::SANTRI_KEYS)) !== '' ? '?' . $q : ''), 'Rekap Tagihan Santri'],
            'action' => url('/print/rekap-tagihan'),
            'hidden' => array_filter($f, static fn ($v, $k) => in_array($k, self::SANTRI_KEYS, true) && $v !== '' && $v !== 0, ARRAY_FILTER_USE_BOTH),
            'logRef' => 'rekap-tagihan',
        ], 'layouts/print');
    }

    /** GET /print/rekap-tagihan/{id} — satu santri */
    public function printStudent(Request $request, int $id): Response
    {
        $d = RecapService::santriDetail($id, $request->query());
        if ($d === null) {
            throw new HttpException(404);
        }
        $f = $d['filters'];
        $user = Auth::user();
        return $this->view('print/rekap_tagihan', [
            'mode'   => 'student',
            'data'   => null,
            'detail' => $d,
            'filter' => RecapService::filterLabel($f, true),
            'p'      => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'     => (string) $user['name'],
            'back'   => ['/rekap/tagihan/' . $id . (($q = self::qs($f, self::INVOICE_KEYS)) !== '' ? '?' . $q : ''), 'Rincian santri'],
            'action' => url('/print/rekap-tagihan/' . $id),
            'hidden' => array_filter($f, static fn ($v, $k) => in_array($k, self::INVOICE_KEYS, true) && $v !== '' && $v !== 0, ARRAY_FILTER_USE_BOTH),
            'logRef' => 'rekap-tagihan:' . $id,
        ], 'layouts/print');
    }

    /** GET /print/kartu-tagihan — satu kartu per santri untuk semua santri hasil filter (satu kartu per halaman) */
    public function printCards(Request $request): Response
    {
        $k = RecapService::kartuAll($request->query());
        $f = $k['filters'];
        $user = Auth::user();
        return $this->view('print/kartu_tagihan', [
            'cards'  => $k['cards'],
            'total'  => $k['total'],
            'capped' => $k['capped'],
            'filter' => RecapService::filterLabel($f, true),
            'p'      => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'     => (string) $user['name'],
            'back'   => ['/rekap/tagihan' . (($q = self::qs($f, self::SANTRI_KEYS)) !== '' ? '?' . $q : ''), 'Rekap Tagihan Santri'],
            'action' => url('/print/kartu-tagihan'),
            'hidden' => array_filter($f, static fn ($v, $k2) => in_array($k2, self::SANTRI_KEYS, true) && $v !== '' && $v !== 0, ARRAY_FILTER_USE_BOTH),
            'logRef' => 'kartu-tagihan',
        ], 'layouts/print');
    }

    /** GET /print/kartu-tagihan/{id} — kartu satu santri */
    public function printCard(Request $request, int $id): Response
    {
        $k = RecapService::kartuOne($id, $request->query());
        if ($k === null) {
            throw new HttpException(404);
        }
        $f = $k['filters'];
        $user = Auth::user();
        return $this->view('print/kartu_tagihan', [
            'cards'  => [$k['card']],
            'total'  => 1,
            'capped' => false,
            'filter' => RecapService::filterLabel($f, true),
            'p'      => ['from' => '', 'to' => '', 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'     => (string) $user['name'],
            'back'   => ['/rekap/tagihan/' . $id . (($q = self::qs($f, self::INVOICE_KEYS)) !== '' ? '?' . $q : ''), 'Rincian santri'],
            'action' => url('/print/kartu-tagihan/' . $id),
            'hidden' => array_filter($f, static fn ($v, $k2) => in_array($k2, self::INVOICE_KEYS, true) && $v !== '' && $v !== 0, ARRAY_FILTER_USE_BOTH),
            'logRef' => 'kartu-tagihan:' . $id,
        ], 'layouts/print');
    }

    /** GET /rekap/tagihan/export?format=xlsx|pdf */
    public function exportSantri(Request $request): Response
    {
        $format = (string) $request->query('format', 'xlsx');
        $res = RecapService::santriTable($request->query(), (string) Auth::user()['name']);
        return $this->download($res, $format, 'rekap-tagihan-santri', 'Rekap Tagihan Santri', RecapService::filterLabel(RecapService::filters($request->query()), true));
    }

    /** @param array{rows:int,table:\App\Services\Export\TableExport} $res */
    private function download(array $res, string $format, string $slug, string $title, string $filterLabel): Response
    {
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            return $this->error('Format ekspor tidak dikenal.', 422);
        }
        if ($res['rows'] > RecapService::EXPORT_MAX_ROWS) {
            return $this->error('Data terlalu banyak (' . number_format($res['rows'], 0, ',', '.') . ' baris). Persempit filter terlebih dahulu.', 422);
        }
        if ($format === 'pdf' && $res['rows'] > PdfWriter::MAX_ROWS) {
            return $this->error('Data terlalu banyak untuk PDF. Persempit filter atau gunakan Excel.', 422);
        }
        $table = $res['table'];
        $body  = $format === 'pdf' ? PdfWriter::render($table, config('app.name', 'FidaPay') . ' — dibuat oleh ' . config('app.author', '')) : XlsxWriter::render($table);
        $mime  = $format === 'pdf' ? PdfWriter::MIME : XlsxWriter::MIME;
        AuditLog::record('Mengekspor laporan', 'Laporan', null, $title . ' (' . $format . ') — ' . $res['rows'] . ' baris — ' . $filterLabel);
        return new Response($body, 200, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'attachment; filename="' . $slug . '-' . date('Ymd-His') . '.' . $format . '"',
            'Content-Length'      => (string) strlen($body),
        ]);
    }
}
