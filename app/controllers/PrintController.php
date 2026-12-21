<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\Receipt;
use App\Models\Report;
use App\Models\Student;
use App\Services\FeatureService;
use App\Services\PrintService;
use App\Services\ReceiptService;
use App\Services\ReportService;

/** Pratinjau & cetak. Dokumen dicetak oleh browser (window.print) memakai CSS @media print khusus. */
final class PrintController extends Controller
{
    /** Batas baris pratinjau cetak daftar transaksi (sisanya dipotong; persempit filter). */
    private const MUTATION_LIMIT = 600;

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

    /**
     * GET /print/laporan-pembayaran — Laporan Pembayaran enam kolom (No, Tanggal, No Pembayaran, Bayar Melalui, Uraian, Nominal).
     * Mengikuti filter daftar Pembayaran (santri, kas/rekening, kategori, tanggal, pencarian); hanya transaksi berhasil.
     */
    public function paymentsReport(Request $request): Response
    {
        $f = ReceiptService::filtersFromQuery($request->query());
        $f['status'] = 'aktif';
        $lines = Receipt::reportLines($f);
        $over  = count($lines) > Receipt::REPORT_LIMIT;
        if ($over) {
            $lines = array_slice($lines, 0, Receipt::REPORT_LIMIT);
        }
        $student = $f['student_id'] > 0 ? Student::find($f['student_id']) : null;
        $bank    = $f['bank_id'] > 0 ? BankAccount::find($f['bank_id']) : null;
        $user    = Auth::user();

        $hidden = array_filter(['q' => $f['q'], 'bank_id' => $f['bank_id'] ?: '', 'category' => $f['category'], 'student_id' => $f['student_id'] ?: ''], static fn ($v) => $v !== '');
        return $this->view('print/laporan_pembayaran', [
            'f'         => $f,
            'lines'     => $lines,
            'over'      => $over,
            'student'   => $student,
            'bankLabel' => $bank['name'] ?? '',
            'catLabel'  => $f['category'] !== '' ? PaymentCategory::name($f['category']) : '',
            'p'         => ['from' => $f['from'], 'to' => $f['to'], 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'        => (string) $user['name'],
            'back'      => ['/pembayaran' . ($f['student_id'] > 0 ? '?student_id=' . $f['student_id'] : ''), 'Pembayaran'],
            'action'    => url('/print/laporan-pembayaran'),
            'hidden'    => $hidden,
            'logRef'    => 'laporan-pembayaran',
        ], 'layouts/print');
    }

    /**
     * GET /print/transaksi — pratinjau cetak Daftar Transaksi Pembayaran (urut lama → baru, dengan saldo berjalan).
     * Mengikuti filter halaman Pembayaran (rekening, jenis transaksi, kategori, tanggal, nomor bukti, pencarian) atau baris yang dipilih.
     */
    public function mutations(Request $request): Response
    {
        $f = \App\Services\MutationService::filters($request->query());
        $f['order'] = 'asc';
        $res = \App\Models\Mutation::ledger($f, 1, self::MUTATION_LIMIT + 1, true);
        $over = count($res['rows']) > self::MUTATION_LIMIT;
        $rows = array_slice($res['rows'], 0, self::MUTATION_LIMIT);
        $opening = \App\Models\Mutation::openingFor($f['account'], $f['from']);
        $bank = $f['account'] > 0 ? BankAccount::find($f['account']) : null;
        $user = Auth::user();

        $hidden = array_filter(['q' => $f['q'], 'code' => $f['code'], 'account' => $f['account'] ?: '', 'student_id' => $f['student_id'] ?: '', 'type' => $f['type'],
            'status' => $f['status'] !== 'semua' ? $f['status'] : '', 'category' => $f['category'], 'sel' => (string) $request->query('sel', '')], static fn ($v) => $v !== '');
        return $this->view('print/transaksi', [
            'f'         => $f,
            'rows'      => $rows,
            'over'      => $over,
            'sum'       => ['opening' => $opening, 'in' => $res['sum_in'], 'out' => $res['sum_out'], 'closing' => $opening + $res['sum_in'] - $res['sum_out']],
            'bankLabel' => $bank['name'] ?? '',
            'p'         => ['from' => $f['from'], 'to' => $f['to'], 'rows' => 0, 'meta' => !empty($request->query('meta'))],
            'by'        => (string) $user['name'],
            'back'      => ['/pembayaran', 'Pembayaran'],
            'action'    => url('/print/transaksi'),
            'hidden'    => $hidden,
            'logRef'    => 'transaksi',
        ], 'layouts/print');
    }

    /** GET /print/bukti-kas/{id} — Bukti Pemasukan (BM) / Bukti Pengeluaran (BK): satu transaksi kas/bank dari menu Pembayaran. */
    public function voucher(Request $request, int $id): Response
    {
        $m = \App\Models\Mutation::find($id);
        if ($m === null) {
            throw new HttpException(404);
        }
        $user = Auth::user();
        return $this->view('print/bukti_kas', [
            'm'      => $m,
            'account' => BankAccount::find((int) $m['account_id']),
            'meta'   => !empty($request->query('meta')),
            'by'     => (string) $user['name'],
            'back'   => ['/pembayaran', 'Pembayaran'],
            'action' => url('/print/bukti-kas/' . $id),
            'logRef' => 'bukti-kas:' . $id,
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
        if ($ref === 'laporan-pembayaran') {
            if (!can('payments.view')) {
                return $this->error('Anda tidak memiliki akses.', 403);
            }
            AuditLog::record('Mencetak', 'Cetak', null, 'Laporan Pembayaran oleh ' . $user['name']);
            return $this->success(null, 'Tercatat');
        }
        if ($ref === 'transaksi') {
            if (!can('payments.view')) {
                return $this->error('Anda tidak memiliki akses.', 403);
            }
            AuditLog::record('Mencetak', 'Cetak', null, 'Daftar Transaksi Pembayaran oleh ' . $user['name']);
            return $this->success(null, 'Tercatat');
        }
        if (preg_match('/^bukti-kas:(\d+)$/', $ref, $m)) {
            $v = can('payments.view') ? \App\Models\Mutation::find((int) $m[1]) : null;
            if ($v !== null) {
                AuditLog::record('Mencetak', 'Cetak', $v['code'], ($v['direction'] === 'in' ? 'Bukti Pemasukan' : 'Bukti Pengeluaran') . ' — ' . rupiah($v['amount']) . ' oleh ' . $user['name']);
                return $this->success(null, 'Tercatat');
            }
            return $this->error('Referensi cetak tidak dikenal.', 422);
        }
        if ($ref === 'rekap-tarif' || $ref === 'rekap-tagihan' || preg_match('/^rekap-tagihan:(\d+)$/', $ref, $m)) {
            if (!can('payments.view')) {
                return $this->error('Anda tidak memiliki akses.', 403);
            }
            $what = $ref === 'rekap-tarif' ? 'Rekap Tarif Transaksi' : ($ref === 'rekap-tagihan' ? 'Rekap Tagihan Santri (semua)' : 'Rekap Tagihan Santri — ' . (Student::find((int) $m[1])['name'] ?? '#' . $m[1]));
            AuditLog::record('Mencetak', 'Cetak', null, $what . ' oleh ' . $user['name']);
            return $this->success(null, 'Tercatat');
        }
        if ($ref === 'kartu-tagihan' || preg_match('/^kartu-tagihan:(\d+)$/', $ref, $m)) {
            if (!can('payments.view')) {
                return $this->error('Anda tidak memiliki akses.', 403);
            }
            $what = $ref === 'kartu-tagihan' ? 'Kartu Tagihan Santri (semua)' : 'Kartu Tagihan Santri — ' . (Student::find((int) $m[1])['name'] ?? '#' . $m[1]);
            AuditLog::record('Mencetak', 'Cetak', null, $what . ' oleh ' . $user['name']);
            return $this->success(null, 'Tercatat');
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
