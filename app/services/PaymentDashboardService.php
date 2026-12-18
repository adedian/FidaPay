<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\PaymentCategory;
use App\Models\SyncState;
use DateTimeImmutable;

/**
 * Dashboard Pembayaran (tanpa Tabungan): semua angka dihitung langsung dari tagihan (payment_items), detail pembayaran
 * aktif (payment_installments) dan transaksi yang tidak dibatalkan (payment_receipts). Tidak ada data contoh.
 *
 * Definisi periode:
 *  - Kartu, status, per kategori, distribusi, dan grafik "Tagihan vs Pembayaran" = TAGIHAN yang tanggalnya jatuh pada periode,
 *    beserta pembayaran yang sudah diterima untuk tagihan itu (Total Tagihan − Diterima = Sisa).
 *  - Grafik "Uang masuk" dan "Riwayat pembayaran terbaru" = uang yang DITERIMA (tanggal pembayaran) pada periode.
 */
final class PaymentDashboardService
{
    public const PERIODS = ['month', 'year', 'range', 'all'];
    private const MONTHS = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    private const MONTHS_SHORT = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Periode dari query: month (bulan+tahun), year, range (dari–sampai), all. Nilai tak valid jatuh ke bulan ini. */
    public static function period(array $q): array
    {
        $today = new DateTimeImmutable('today');
        $mode  = (string) ($q['period'] ?? 'year');
        if (!in_array($mode, self::PERIODS, true)) {
            $mode = 'year';
        }
        $year  = (int) ($q['year'] ?? $today->format('Y'));
        $year  = ($year >= 2000 && $year <= 2100) ? $year : (int) $today->format('Y');
        $month = (int) ($q['month'] ?? $today->format('n'));
        $month = ($month >= 1 && $month <= 12) ? $month : (int) $today->format('n');

        $from = $to = null;
        $label = 'Semua periode';
        if ($mode === 'month') {
            $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
            $from  = $first->format('Y-m-d');
            $to    = $first->modify('last day of this month')->format('Y-m-d');
            $label = self::MONTHS[$month] . ' ' . $year;
        } elseif ($mode === 'year') {
            $from  = "{$year}-01-01";
            $to    = "{$year}-12-31";
            $label = 'Tahun ' . $year;
        } elseif ($mode === 'range') {
            $f = self::date($q['from'] ?? null);
            $t = self::date($q['to'] ?? null);
            if ($f !== null && $t !== null && $f > $t) {
                [$f, $t] = [$t, $f];
            }
            if ($f === null && $t === null) {   // rentang kosong: bulan berjalan
                $mode  = 'month';
                $first = $today->modify('first day of this month');
                $f     = $first->format('Y-m-d');
                $t     = $first->modify('last day of this month')->format('Y-m-d');
                $label = self::MONTHS[(int) $first->format('n')] . ' ' . $first->format('Y');
            } else {
                $label = ($f !== null ? self::fmt($f) : 'Awal') . ' – ' . ($t !== null ? self::fmt($t) : 'Sekarang');
            }
            $from = $f;
            $to   = $t;
        }
        return ['mode' => $mode, 'from' => $from, 'to' => $to, 'month' => $month, 'year' => $year, 'label' => $label];
    }

    public static function overview(array $q): array
    {
        $rev = SyncState::revision(['payments', 'students', 'accounts', 'master']);   // dibaca SEBELUM data
        $per = self::period($q);
        $flt = array_filter(['from' => $per['from'], 'to' => $per['to']], static fn ($v): bool => $v !== null);

        $all = Invoice::paginate($flt, 'date', 'desc', 1, 5);
        $lists = [];
        $counts = [];
        $sisa = [];
        foreach (array_keys(Invoice::STATUSES) as $st) {
            $r = Invoice::paginate($flt + ['status' => $st], 'date', 'desc', 1, 5);
            $lists[$st]  = $r['items'];
            $counts[$st] = $r['summary']['count'];
            $sisa[$st]   = $r['summary']['sisa'];
        }

        $cats = self::categories($flt);
        $paidTotal = array_sum(array_column($cats, 'paid'));

        return [
            'rev'    => $rev,
            'period' => $per,
            'cards'  => [
                'tagihan'     => $all['summary']['due'],
                'diterima'    => $all['summary']['paid'],
                'sisa'        => $all['summary']['sisa'],
                'jumlah_item' => $all['summary']['count'],
                'santri'      => (int) Database::fetchValue("SELECT COUNT(*) FROM students WHERE status = 'aktif'"),
                'belum_bayar' => $counts['belum_bayar'],
                'belum_lunas' => $counts['belum_lunas'],
                'lunas'       => $counts['lunas'],
                'persen'      => $all['summary']['due'] > 0 ? (int) round($all['summary']['paid'] / $all['summary']['due'] * 100) : 0,
            ],
            'sisa_status' => $sisa,
            'invoices'    => $lists,
            'categories'  => $cats,
            'accounts'    => self::accounts($per, $paidTotal),
            'balances'    => self::balances(),
            'monthly'     => self::monthly($per, $flt),
            'recent'      => self::recent(8),
        ];
    }

    /** @return array<int,array> kategori aktif/berdata dengan tagihan, diterima, sisa, % lunas, porsi dari total diterima */
    private static function categories(array $flt): array
    {
        $tot = [];
        foreach (Invoice::totalsByCategory($flt) as $r) {
            $tot[$r['category']] = $r;
        }
        $out = [];
        $sum = array_sum(array_column($tot, 'paid'));
        foreach (PaymentCategory::all() as $code => $c) {
            $r = $tot[$code] ?? null;
            if ($r === null && !$c['is_active']) {
                continue;
            }
            $due  = $r['due'] ?? 0;
            $paid = $r['paid'] ?? 0;
            $out[] = [
                'code' => $code, 'name' => $c['name'], 'type' => $c['type'], 'items' => $r['n'] ?? 0, 'due' => $due, 'paid' => $paid, 'sisa' => $due - $paid,
                'percent' => $due > 0 ? (int) round($paid / $due * 100) : 0,
                'share'   => $sum > 0 ? round($paid / $sum * 100, 1) : 0.0,
            ];
        }
        return $out;
    }

    /** Pembayaran diterima (dari tagihan periode ini) menurut rekening sumber. */
    private static function accounts(array $per, int $paidTotal): array
    {
        [$where, $params] = self::cohortWhere($per);
        $rows = Database::fetchAll(
            "SELECT COALESCE(b.name, 'Tanpa rekening sumber') AS name, SUM(d.amount) AS total, COUNT(DISTINCT r.id) AS trx
               FROM payment_installments d
               JOIN payment_items i ON i.id = d.item_id AND i.deleted_at IS NULL
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
               LEFT JOIN payment_receipts r ON r.id = d.receipt_id
               LEFT JOIN bank_accounts b ON b.id = r.bank_account_id
              WHERE d.deleted_at IS NULL {$where}
              GROUP BY b.id, name ORDER BY total DESC",
            $params
        );
        $sum = 0;
        foreach ($rows as $r) {
            $sum += (int) $r['total'];
        }
        return array_map(static fn (array $r): array => [
            'name' => (string) $r['name'], 'total' => (int) $r['total'], 'trx' => (int) $r['trx'],
            'share' => $sum > 0 ? round((int) $r['total'] / $sum * 100, 1) : 0.0,
        ], $rows);
    }

    /** @return array{0:string,1:array} potongan WHERE tambahan (alias p = payments) menurut tanggal tagihan */
    private static function cohortWhere(array $per): array
    {
        $sql = '';
        $prm = [];
        if ($per['from'] !== null) {
            $sql .= ' AND p.payment_date >= ?';
            $prm[] = $per['from'];
        }
        if ($per['to'] !== null) {
            $sql .= ' AND p.payment_date <= ?';
            $prm[] = $per['to'];
        }
        return [$sql, $prm];
    }

    /**
     * Grafik waktu. Kelompok harian bila periode ≤ 62 hari, selain itu bulanan (periode "semua" = maksimal 24 bulan terakhir).
     * cash = uang diterima (tanggal pembayaran); due/billed = tagihan & terbayar dari tagihan yang tanggalnya di kelompok itu.
     * @return array{unit:string,buckets:array<int,array>,totals:array{cash:int,due:int,paid:int}}
     */
    private static function monthly(array $per, array $flt): array
    {
        $from = $per['from'];
        $to   = $per['to'];
        if ($from === null || $to === null) {
            $edge = Database::fetchOne(
                "SELECT MIN(d.paid_at) AS a, MAX(d.paid_at) AS b FROM payment_installments d WHERE d.deleted_at IS NULL"
            ) ?: [];
            $edge2 = Database::fetchOne("SELECT MIN(payment_date) AS a, MAX(payment_date) AS b FROM payments WHERE deleted_at IS NULL") ?: [];
            $mins = array_filter([$edge['a'] ?? null, $edge2['a'] ?? null]);
            $maxs = array_filter([$edge['b'] ?? null, $edge2['b'] ?? null]);
            $today = date('Y-m-d');
            $from = $from ?? ($mins ? min($mins) : $today);
            $to   = $to ?? ($maxs ? max(max($maxs), $today) : $today);
        }
        $a = new DateTimeImmutable($from);
        $b = new DateTimeImmutable($to);
        $days = (int) $a->diff($b)->days + 1;
        $daily = $days <= 62;

        $cashExpr = $daily ? 'd.paid_at' : "DATE_FORMAT(d.paid_at, '%Y-%m')";
        $cash = [];
        foreach (Database::fetchAll(
            "SELECT {$cashExpr} AS k, SUM(d.amount) AS total
               FROM payment_installments d
               JOIN payment_items i ON i.id = d.item_id AND i.deleted_at IS NULL
               JOIN payments p ON p.id = i.payment_id AND p.deleted_at IS NULL
              WHERE d.deleted_at IS NULL AND d.paid_at BETWEEN ? AND ?
              GROUP BY k",
            [$from, $to]
        ) as $r) {
            $cash[(string) $r['k']] = (int) $r['total'];
        }
        $bill = Invoice::totalsByBucket($flt, $daily ? 'p.payment_date' : "DATE_FORMAT(p.payment_date, '%Y-%m')");

        $buckets = [];
        if ($daily) {
            for ($d = $a; $d <= $b; $d = $d->modify('+1 day')) {
                $k = $d->format('Y-m-d');
                $buckets[] = [
                    'label' => $d->format('j') . ($days > 31 || $d->format('j') === '1' ? ' ' . self::MONTHS_SHORT[(int) $d->format('n')] : ''),
                    'title' => $d->format('j') . ' ' . self::MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y'),
                    'cash' => $cash[$k] ?? 0, 'due' => $bill[$k]['due'] ?? 0, 'paid' => $bill[$k]['paid'] ?? 0,
                ];
            }
        } else {
            $m = $a->modify('first day of this month');
            $end = $b->modify('first day of this month');
            $months = [];
            for ($x = $m; $x <= $end; $x = $x->modify('+1 month')) {
                $months[] = $x;
            }
            if (count($months) > 24) {
                $months = array_slice($months, -24);
            }
            foreach ($months as $x) {
                $k = $x->format('Y-m');
                $buckets[] = [
                    'label' => self::MONTHS_SHORT[(int) $x->format('n')] . (count($months) > 12 || $x->format('n') === '1' ? ' ' . $x->format('y') : ''),
                    'title' => self::MONTHS[(int) $x->format('n')] . ' ' . $x->format('Y'),
                    'cash' => $cash[$k] ?? 0, 'due' => $bill[$k]['due'] ?? 0, 'paid' => $bill[$k]['paid'] ?? 0,
                ];
            }
        }
        return [
            'unit'    => $daily ? 'hari' : 'bulan',
            'buckets' => $buckets,
            'totals'  => [
                'cash' => array_sum(array_column($buckets, 'cash')),
                'due'  => array_sum(array_column($buckets, 'due')),
                'paid' => array_sum(array_column($buckets, 'paid')),
            ],
        ];
    }

    /**
     * Rekening & saldo (seperti Cashflow): saldo = seluruh pembayaran diterima (belum dibatalkan) yang tercatat ke rekening itu.
     * Tidak mengikuti filter periode. Pembayaran lama tanpa rekening dikelompokkan sebagai "Tanpa rekening sumber".
     * @return array{total:int,month:int,trx:int,accounts:array<int,array>}
     */
    public static function balances(): array
    {
        $monthStart = date('Y-m-01');
        // aktivitas pembayaran per kas/rekening; saldo (pembayaran + penyesuaian) dari BankAccount::all()
        $act = [];
        foreach (Database::fetchAll(
            "SELECT bank_account_id AS id, COALESCE(SUM(CASE WHEN receipt_date >= ? THEN total_amount ELSE 0 END), 0) AS bulan_ini,
                    COUNT(*) AS trx, MAX(receipt_date) AS terakhir
               FROM payment_receipts WHERE bank_account_id IS NOT NULL AND voided_at IS NULL GROUP BY bank_account_id",
            [$monthStart]
        ) as $r) {
            $act[(int) $r['id']] = $r;
        }
        $out = [];
        foreach (BankAccount::all() as $b) {
            if (!$b['is_active'] && $b['saldo'] === 0) {
                continue;   // nonaktif tanpa saldo tidak perlu ditampilkan
            }
            $a = $act[$b['id']] ?? ['bulan_ini' => 0, 'trx' => 0, 'terakhir' => null];
            $out[] = [
                'id' => $b['id'], 'name' => $b['name'], 'type' => $b['type'], 'bank' => (string) ($b['bank_name'] ?? ''), 'number' => (string) ($b['account_number'] ?? ''),
                'holder' => (string) ($b['account_holder'] ?? ''), 'active' => $b['is_active'], 'adj' => $b['adj_count'],
                'saldo' => $b['saldo'], 'month' => (int) $a['bulan_ini'], 'trx' => (int) $a['trx'], 'last' => $a['terakhir'],
            ];
        }
        $none = Database::fetchOne(
            "SELECT COALESCE(SUM(total_amount), 0) AS saldo, COALESCE(SUM(CASE WHEN receipt_date >= ? THEN total_amount ELSE 0 END), 0) AS bulan_ini, COUNT(*) AS trx, MAX(receipt_date) AS terakhir
               FROM payment_receipts WHERE bank_account_id IS NULL AND voided_at IS NULL",
            [$monthStart]
        ) ?: [];
        if ((int) ($none['trx'] ?? 0) > 0) {
            $out[] = ['id' => 0, 'name' => 'Tanpa sumber dana', 'type' => 'none', 'bank' => '', 'number' => '', 'holder' => 'Pembayaran lama sebelum kas/rekening dicatat', 'active' => true,
                'saldo' => (int) $none['saldo'], 'month' => (int) $none['bulan_ini'], 'trx' => (int) $none['trx'], 'last' => $none['terakhir']];
        }
        return [
            'total'    => array_sum(array_column($out, 'saldo')),
            'month'    => array_sum(array_column($out, 'month')),
            'trx'      => array_sum(array_column($out, 'trx')),
            'accounts' => $out,
            'can_adjust' => \App\Core\Auth::can('master.manage'),
        ];
    }

    /** Pembayaran terbaru yang berhasil (belum dibatalkan). @return array<int,array> */
    public static function recent(int $limit = 8): array
    {
        $rows = Database::fetchAll(
            "SELECT r.id, r.receipt_code, r.receipt_date, r.total_amount, s.id AS student_id, s.name AS student, b.name AS account,
                    (SELECT GROUP_CONCAT(DISTINCT i.category ORDER BY i.category SEPARATOR ',')
                       FROM payment_installments d JOIN payment_items i ON i.id = d.item_id
                      WHERE d.receipt_id = r.id AND d.deleted_at IS NULL) AS cats
               FROM payment_receipts r
               JOIN students s ON s.id = r.student_id
               LEFT JOIN bank_accounts b ON b.id = r.bank_account_id
              WHERE r.voided_at IS NULL
              ORDER BY r.receipt_date DESC, r.id DESC
              LIMIT " . max(1, min(50, $limit))
        );
        return array_map(static function (array $r): array {
            $names = [];
            foreach (array_filter(explode(',', (string) $r['cats'])) as $code) {
                $names[] = PaymentCategory::name($code);
            }
            return [
                'id' => (int) $r['id'], 'code' => $r['receipt_code'], 'date' => $r['receipt_date'], 'amount' => (int) $r['total_amount'],
                'student_id' => (int) $r['student_id'], 'student' => $r['student'], 'account' => $r['account'], 'categories' => implode(', ', $names),
            ];
        }, $rows);
    }

    private static function date(mixed $v): ?string
    {
        $v = trim((string) $v);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }

    private static function fmt(string $iso): string
    {
        $d = new DateTimeImmutable($iso);
        return $d->format('j') . ' ' . self::MONTHS_SHORT[(int) $d->format('n')] . ' ' . $d->format('Y');
    }
}
