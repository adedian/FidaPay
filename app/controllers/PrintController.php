<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Receipt;
use App\Models\Report;
use App\Models\Student;
use App\Services\FeatureService;
use App\Services\PrintService;
use App\Services\ReportService;

/** Pratinjau & cetak. Dokumen dicetak oleh browser (window.print) memakai CSS @media print khusus. */
final class PrintController extends Controller
{
    /** GET /print/rekap/{id} — Rekap Tabungan per Nama (satu santri) */
    public function rekap(Request $request, int $id): Response
    {
        $student = Student::find($id);
        if ($student === null) {
            throw new HttpException(404);
        }
        $p = PrintService::params($request->query());
        $doc = PrintService::rekap($student, $p['from'], $p['to'], $p['rows']);

        return $this->view('print/rekap', [
            'docs'  => [$doc],
            'p'     => $p,
            'mode'  => 'single',
            'back'  => ['/tabungan/santri/' . $id, 'Detail Santri'],
            'action' => url('/print/rekap/' . $id),
            'logRef' => 'santri:' . $id,
            'student' => $student,
        ], 'layouts/print');
    }

    /** GET /print/pembayaran/{id} — Bukti Pembayaran (satu transaksi pembayaran beserta detail tagihan yang dibayar) */
    public function payment(Request $request, int $id): Response
    {
        $receipt = Receipt::find($id);
        if ($receipt === null) {
            throw new HttpException(404);
        }
        $user = Auth::user();
        return $this->view('print/pembayaran', [
            'receipt' => $receipt,
            'meta'    => !empty($request->query('meta')),
            'by'      => (string) $user['name'],
            'back'    => ['/pembayaran/' . $id, 'Detail Pembayaran'],
            'action'  => url('/print/pembayaran/' . $id),
            'logRef'  => 'pembayaran:' . $id,
        ], 'layouts/print');
    }

    /** GET /print/tagihan/{id} — Lembar Tagihan (satu tagihan beserta riwayat pembayarannya) */
    public function invoice(Request $request, int $id): Response
    {
        $invoice = Invoice::find($id);
        if ($invoice === null) {
            throw new HttpException(404);
        }
        $user = Auth::user();
        return $this->view('print/tagihan', [
            'invoice' => $invoice,
            'meta'    => !empty($request->query('meta')),
            'by'      => (string) $user['name'],
            'back'    => ['/tagihan/' . $id, 'Detail Tagihan'],
            'action'  => url('/print/tagihan/' . $id),
            'logRef'  => 'tagihan:' . $id,
        ], 'layouts/print');
    }

    /** GET /print/rekap?jenjang=&kelas=&inactive=1&skip_empty=1 — cetak massal satu kelas */
    public function batch(Request $request): Response
    {
        $jenjang = \App\Models\Level::exists((string) $request->query('jenjang')) ? (string) $request->query('jenjang') : '';
        $kelas   = mb_substr(mb_strtoupper(trim((string) $request->query('kelas', ''))), 0, 20);
        if ($kelas === '' && $jenjang === '') {
            throw new HttpException(422, 'Pilih jenjang atau kelas terlebih dahulu untuk cetak massal.');
        }
        $p = PrintService::params($request->query());
        $inactive  = !empty($request->query('inactive'));
        $skipEmpty = !empty($request->query('skip_empty'));

        $batch = PrintService::batchStudents($jenjang, $kelas, $inactive);
        if ($batch['over']) {
            throw new HttpException(422, 'Terlalu banyak santri (' . $batch['total'] . '). Maksimal ' . PrintService::MAX_BATCH . ' per cetak; pilih kelas yang lebih spesifik.');
        }
        $docs = [];
        foreach ($batch['students'] as $s) {
            $doc = PrintService::rekap($s, $p['from'], $p['to'], $p['rows']);
            if ($skipEmpty && $doc['count'] === 0 && $doc['opening'] === null) {
                continue;
            }
            $docs[] = $doc;
        }

        $query = array_filter(['jenjang' => $jenjang, 'kelas' => $kelas], static fn ($v) => $v !== '');
        return $this->view('print/rekap', [
            'docs'   => $docs,
            'p'      => $p,
            'mode'   => 'batch',
            'back'   => ['/santri' . ($query ? '?' . http_build_query($query) : ''), 'Data Santri'],
            'action' => url('/print/rekap'),
            'logRef' => 'kelas:' . trim($jenjang . ' ' . $kelas),
            'student' => null,
            'hidden' => $query + ($inactive ? ['inactive' => 1] : []) + ($skipEmpty ? ['skip_empty' => 1] : []),
            'inactive' => $inactive, 'skipEmpty' => $skipEmpty,
        ], 'layouts/print');
    }

    /**
     * GET /print/laporan — cetak laporan umum. FORMAT SEMENTARA: menunggu contoh cetakan dari pengguna.
     * Struktur (layout, pratinjau, tombol cetak, log) sudah siap; isi tabel mudah disesuaikan di views/print/laporan.php.
     */
    public function laporan(Request $request): Response
    {
        $f   = ReportService::filters($request->query());
        $sum = Report::summary($f);
        $user = Auth::user();

        return $this->view('print/laporan', [
            'f'       => $f,
            'sum'     => $sum,
            'period'  => ReportService::periodLabel($f, $sum),
            'filter'  => ReportService::filterLabel($f),
            'classes' => Report::byClass($f),
            'rows'    => Report::allStudents($f),
            'by'      => (string) $user['name'],
            'query'   => array_filter(array_intersect_key($request->query(), array_flip(['from', 'to', 'jenjang', 'kelas', 'month', 'year', 'mutation', 'student_id'])), static fn ($v) => $v !== '' && $v !== '0'),
            'logRef'  => 'laporan',
        ], 'layouts/print');
    }

    /** POST /api/print/log — dicatat saat pengguna menekan Cetak (audit). */
    public function log(Request $request): Response
    {
        $ref  = (string) $request->post('ref', '');
        $user = Auth::user();
        $desc = null;

        if (preg_match('/^pembayaran:(\d+)$/', $ref, $m)) {
            $pay = can('payments.view') ? Receipt::find((int) $m[1]) : null;
            if ($pay !== null) {
                AuditLog::record('Mencetak', 'Cetak', $pay['code'], 'Bukti Pembayaran — ' . $pay['student']['name'] . ' oleh ' . $user['name']);
                return $this->success(null, 'Tercatat');
            }
            return $this->error('Referensi cetak tidak dikenal.', 422);
        }
        if (preg_match('/^tagihan:(\d+)$/', $ref, $m)) {
            $inv = can('payments.view') ? Invoice::find((int) $m[1]) : null;
            if ($inv !== null) {
                AuditLog::record('Mencetak', 'Cetak', $inv['code'], 'Tagihan — ' . $inv['student'] . ' oleh ' . $user['name']);
                return $this->success(null, 'Tercatat');
            }
            return $this->error('Referensi cetak tidak dikenal.', 422);
        }
        if (!can('savings.view')) {
            return $this->error('Anda tidak memiliki akses.', 403);
        }
        if ($ref !== 'laporan' && !FeatureService::enabled('tabungan')) { // rekap tabungan = dokumen menu Tabungan
            return $this->error('Menu Tabungan sedang dinonaktifkan oleh Super Admin.', 403);
        }

        if (preg_match('/^santri:(\d+)$/', $ref, $m) && ($s = Student::find((int) $m[1])) !== null) {
            $desc = 'Rekap Tabungan — ' . $s['name'] . ' (' . $s['jenjang'] . ' ' . $s['kelas'] . ')';
        } elseif (preg_match('/^kelas:([A-Za-z0-9 .\-\/]{1,30})$/', $ref, $m)) {
            $desc = 'Rekap Tabungan satu kelas — ' . trim($m[1]);
        } elseif ($ref === 'laporan') {
            $desc = 'Laporan Tabungan';
        }
        if ($desc === null) {
            return $this->error('Referensi cetak tidak dikenal.', 422);
        }
        AuditLog::record('Mencetak', 'Cetak', null, $desc . ' oleh ' . $user['name']);
        return $this->success(null, 'Tercatat');
    }
}
