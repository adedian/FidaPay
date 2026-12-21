<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Mutation;
use App\Models\SyncState;
use App\Services\Export\TableExport;
use PDOException;

/**
 * Daftar transaksi menu Pembayaran + pencatatan Pemasukan Lain / Pengeluaran (voucher BM/BK), dengan saldo awal per kas/rekening.
 * Pembayaran santri (BYR) dicatat oleh ReceiptService dan otomatis masuk daftar ini (tidak pernah dicatat dua kali).
 * Aturan: nominal bulat > 0; tanggal tidak di masa depan; saldo kas/rekening tidak boleh menjadi minus;
 * yang dibatalkan tidak dihapus (jejak audit) dan tidak dihitung ke saldo.
 */
final class MutationService
{
    public const PER_PAGE = 25;
    public const EXPORT_MAX = 5000;

    /** Normalisasi filter dari query string. */
    public static function filters(array $q): array
    {
        $s = static fn (string $k): string => trim((string) ($q[$k] ?? ''));
        $date = static function (string $v): string {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $d && $d->format('Y-m-d') === $v ? $v : '';
        };
        $type = $s('type');
        $status = $s('status');
        $from = $date($s('from'));
        $to = $date($s('to'));
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        // sel = baris terpilih untuk "Cetak Detail": "pay:12,mut:5,adj:3" (maks. 200); bila ada, hanya baris itu yang dipakai
        $sel = [];
        foreach (array_slice(explode(',', $s('sel')), 0, 200) as $tok) {
            if (preg_match('/^(pay|mut|adj):(\d{1,10})$/', trim($tok), $m)) {
                $sel[$m[1]][(int) $m[2]] = (int) $m[2];
            }
        }
        $cat = $s('category');
        return [
            'q'          => mb_substr($s('q'), 0, 100),
            'code'       => mb_substr($s('code'), 0, 40),
            'account'    => max(0, (int) ($q['account'] ?? 0)),
            'student_id' => max(0, (int) ($q['student_id'] ?? 0)),
            'type'       => array_key_exists($type, Mutation::TYPES) ? $type : '',
            'status'     => in_array($status, ['aktif', 'batal'], true) ? $status : 'semua',
            'category'   => preg_match('/^(t|m):.{1,60}$/u', $cat) ? $cat : '',
            'from'       => $from,
            'to'         => $to,
            'sel'        => array_map('array_values', $sel),
            'order'      => ($s('order') === 'asc') ? 'asc' : 'desc',
            'page'       => max(1, (int) ($q['page'] ?? 1)),
            'per_page'   => in_array((int) ($q['per_page'] ?? 0), [10, 25, 50, 100], true) ? (int) $q['per_page'] : self::PER_PAGE,
        ];
    }

    /** Ada pembatas selain tanggal/kas? (ringkasan saldo akhir hanya bermakna tanpa pembatas). */
    private static function scoped(array $f): bool
    {
        return $f['q'] !== '' || $f['code'] !== '' || $f['type'] !== '' || $f['category'] !== '' || $f['to'] !== '' || $f['student_id'] > 0 || $f['status'] !== 'semua';
    }

    /** Data halaman: baris + ringkasan sesuai filter + saldo per kas/rekening. */
    public static function listing(array $query): array
    {
        $f = self::filters($query);
        $res = Mutation::ledger($f, $f['page'], $f['per_page'], $f['order'] === 'asc');
        $pages = max(1, (int) ceil($res['total'] / $f['per_page']));
        if ($f['page'] > $pages) {
            $f['page'] = $pages;
            $res = Mutation::ledger($f, $f['page'], $f['per_page'], $f['order'] === 'asc');
        }
        $opening = Mutation::openingFor($f['account'], $f['from']);
        return [
            'filters' => $f,
            'rows'    => $res['rows'],
            'total'   => $res['total'],
            'pages'   => $pages,
            'summary' => ['opening' => $opening, 'in' => $res['sum_in'], 'out' => $res['sum_out'], 'closing' => $opening + $res['sum_in'] - $res['sum_out'],
                          'scoped' => self::scoped($f)],
            'accounts' => self::accountCards(),
            'rev'      => SyncState::revision(['payments', 'accounts']),
        ];
    }

    /** Kartu saldo per kas/rekening aktif (atau yang punya saldo). */
    public static function accountCards(): array
    {
        $out = [];
        foreach (BankAccount::all() as $b) {
            if (!$b['is_active'] && $b['saldo'] === 0) {
                continue;
            }
            $out[] = ['id' => $b['id'], 'name' => $b['name'], 'type' => $b['type'], 'active' => $b['is_active'], 'opening' => $b['opening'], 'opening_date' => $b['opening_date'], 'saldo' => $b['saldo']];
        }
        return $out;
    }

    /** Data awal halaman. */
    public static function pageData(array $query): array
    {
        $d = self::listing($query);
        $d['ready'] = Mutation::ready();
        $d['today'] = date('Y-m-d');
        $d['banks'] = BankAccount::options();
        $d['active_banks'] = array_map(static fn (array $b): array => ['id' => $b['id'], 'label' => $b['label'], 'type' => $b['type']], BankAccount::active());
        $d['categories'] = ['in' => Mutation::categories('in'), 'out' => Mutation::categories('out'), 'filter' => Mutation::filterCategories()];
        $d['types'] = Mutation::TYPES;
        $d['can_create'] = can('payments.create');
        $d['can_edit'] = can('payments.edit');
        $d['can_void'] = can('payments.delete');
        $d['can_export'] = can('reports.export');
        return $d;
    }

    /** Satu mutasi manual untuk dialog ubah. */
    public static function get(int $id): ?array
    {
        return Mutation::find($id);
    }

    /** Validasi isian form. @return array{0:array,1:array} [data bersih, galat] */
    private static function validate(array $in, bool $isNew): array
    {
        $clean = static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));
        $e = [];
        $dir = $clean($in['direction'] ?? '');
        if ($isNew && !in_array($dir, ['in', 'out'], true)) {
            $e['direction'] = 'Pilih pemasukan atau pengeluaran.';
        }
        $account = (int) ($in['account_id'] ?? 0);
        if ($account <= 0 || BankAccount::find($account) === null) {
            $e['account_id'] = 'Pilih kas/rekening.';
        }
        $raw = preg_replace('/\D+/', '', (string) ($in['amount'] ?? ''));
        $amount = $raw === '' ? 0 : (int) $raw;
        if ($amount <= 0) {
            $e['amount'] = 'Nominal wajib diisi dan harus lebih dari 0.';
        } elseif ($amount > Mutation::MAX_AMOUNT) {
            $e['amount'] = 'Nominal terlalu besar.';
        }
        $date = $clean($in['date'] ?? '');
        $dt = $date === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($date === '') {
            $e['date'] = 'Tanggal wajib diisi.';
        } elseif (!$dt || $dt->format('Y-m-d') !== $date) {
            $e['date'] = 'Tanggal tidak valid.';
        } elseif ($date > date('Y-m-d')) {
            $e['date'] = 'Tanggal tidak boleh di masa depan.';
        }
        $desc = $clean($in['description'] ?? '');
        if ($desc === '') {
            $e['description'] = 'Uraian wajib diisi.';
        } elseif (mb_strlen($desc) > 255) {
            $e['description'] = 'Uraian maksimal 255 karakter.';
        }
        $limits = ['category' => 60, 'party' => 120, 'ref_no' => 60, 'note' => 255];
        $opt = [];
        foreach ($limits as $k => $max) {
            $v = $clean($in[$k] ?? '');
            if (mb_strlen($v) > $max) {
                $e[$k] = 'Maksimal ' . $max . ' karakter.';
            }
            $opt[$k] = $v !== '' ? $v : null;
        }
        $key = $clean($in['request_key'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            $key = '';
        }
        return [[
            'direction' => $dir, 'account_id' => $account, 'amount' => $amount, 'date' => $date, 'description' => $desc,
            'category' => $opt['category'], 'party' => $opt['party'], 'ref_no' => $opt['ref_no'], 'note' => $opt['note'],
            'request_key' => $key !== '' ? $key : null,
        ], $e];
    }

    /** @return array{ok:bool,errors?:array,message?:string,id?:int,mutation?:array,duplicate?:bool} */
    public static function create(array $in, array $actor): array
    {
        [$d, $e] = self::validate($in, true);
        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }
        if ($d['request_key'] !== null && ($dup = Mutation::findByKey($d['request_key'])) !== null) {
            return ['ok' => true, 'id' => $dup['id'], 'mutation' => $dup, 'duplicate' => true];   // klik ganda: kembalikan yang sudah ada
        }
        try {
            $id = Database::transaction(function () use ($d, $actor): int {
                $before = BankAccount::balanceLocked($d['account_id']);
                if ($before === null) {
                    throw new MutationRuleException(['account_id' => 'Kas/rekening tidak ditemukan.']);
                }
                if ($d['direction'] === 'out' && $before - $d['amount'] < 0) {
                    throw new MutationRuleException(['amount' => 'Saldo tidak cukup (saldo saat ini ' . rupiah($before) . ').']);
                }
                $d['code'] = Mutation::nextCode($d['direction'], $d['date']);
                $id = Mutation::insert($d, (int) $actor['id']);
                $acc = BankAccount::find($d['account_id']);
                AuditLog::record(
                    $d['direction'] === 'in' ? 'Mencatat pemasukan lain' : 'Mencatat pengeluaran', 'Pembayaran', $d['code'],
                    $d['code'] . ' · ' . $acc['name'] . ' · ' . rupiah($d['amount']) . ' · ' . $d['description'], $actor
                );
                SyncState::bump('accounts', 'payments');
                return $id;
            });
        } catch (MutationRuleException $e) {
            return ['ok' => false, 'errors' => $e->errors, 'message' => (string) reset($e->errors)];
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && $d['request_key'] !== null && ($dup = Mutation::findByKey($d['request_key'])) !== null) {
                return ['ok' => true, 'id' => $dup['id'], 'mutation' => $dup, 'duplicate' => true];
            }
            throw $e;
        }
        return ['ok' => true, 'id' => $id, 'mutation' => Mutation::find($id)];
    }

    /** Ubah mutasi manual (arah tidak dapat diubah; batalkan lalu catat ulang bila salah arah). */
    public static function update(int $id, array $in, array $actor): array
    {
        [$d, $e] = self::validate($in, false);
        if ($e) {
            return ['ok' => false, 'errors' => $e, 'message' => 'Periksa kembali isian Anda.'];
        }
        try {
            Database::transaction(function () use ($id, $d, $actor): void {
                $old = Mutation::lock($id);
                if ($old === null) {
                    throw new MutationRuleException([], true);
                }
                if ($old['voided_at'] !== null) {
                    throw new MutationRuleException(['description' => 'Transaksi yang sudah dibatalkan tidak dapat diubah.']);
                }
                // kunci kas/rekening lama dan baru (urut id) agar tidak buntu
                foreach (array_unique([(int) $old['account_id'], $d['account_id']]) as $aid) {
                    BankAccount::balanceLocked($aid);
                }
                Mutation::update($id, $d, (int) $actor['id']);
                foreach (array_unique([(int) $old['account_id'], $d['account_id']]) as $aid) {
                    if ((int) BankAccount::balanceLocked($aid) < 0) {
                        throw new MutationRuleException(['amount' => 'Perubahan ini membuat saldo kas/rekening menjadi minus.']);
                    }
                }
                AuditLog::record('Mengubah transaksi kas/bank', 'Pembayaran', (string) $old['voucher_code'],
                    $old['voucher_code'] . ': ' . rupiah((int) $old['amount']) . ' → ' . rupiah($d['amount']) . ' · ' . $d['description'], $actor);
                SyncState::bump('accounts', 'payments');
            });
        } catch (MutationRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => (string) reset($e->errors)];
        }
        return ['ok' => true, 'id' => $id, 'mutation' => Mutation::find($id)];
    }

    public static function void(int $id, mixed $reason, array $actor): array
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'errors' => ['reason' => 'Alasan pembatalan wajib diisi (3–255 karakter).'], 'message' => 'Alasan pembatalan wajib diisi (3–255 karakter).'];
        }
        try {
            Database::transaction(function () use ($id, $reason, $actor): void {
                $m = Mutation::lock($id);
                if ($m === null) {
                    throw new MutationRuleException([], true);
                }
                if ($m['voided_at'] !== null) {
                    throw new MutationRuleException(['reason' => 'Transaksi ini sudah dibatalkan sebelumnya.']);
                }
                BankAccount::balanceLocked((int) $m['account_id']);
                Mutation::void($id, (int) $actor['id'], $reason);
                if ((int) BankAccount::balanceLocked((int) $m['account_id']) < 0) {
                    throw new MutationRuleException(['reason' => 'Pembatalan ini membuat saldo menjadi minus (sebagian dana sudah dipakai).']);
                }
                AuditLog::record('Membatalkan transaksi kas/bank', 'Pembayaran', (string) $m['voucher_code'], $m['voucher_code'] . ' · ' . rupiah((int) $m['amount']) . ' — ' . $reason, $actor);
                SyncState::bump('accounts', 'payments');
            });
        } catch (MutationRuleException $e) {
            return $e->notFound ? ['ok' => false, 'notfound' => true] : ['ok' => false, 'errors' => $e->errors, 'message' => (string) reset($e->errors)];
        }
        return ['ok' => true];
    }

    /** Tabel ekspor (Excel/PDF) sesuai filter, urut lama→baru dengan saldo berjalan. */
    public static function table(array $query, string $by): array
    {
        $f = self::filters($query);
        $f['order'] = 'asc';
        $res = Mutation::ledger($f, 1, 0, true);
        $rows = [];
        $i = 0;
        foreach ($res['rows'] as $r) {
            $rows[] = ['no' => ++$i, 'date' => $r['date'], 'code' => (string) ($r['code'] ?? '—'), 'type' => $r['type_label'], 'account' => (string) $r['account_name'],
                       'description' => $r['description'] . ($r['party'] ? ' — ' . $r['party'] : ''), 'in' => $r['in'], 'out' => $r['out'], 'saldo' => $r['running'] === null ? null : (int) $r['running']];
        }
        $opening = Mutation::openingFor($f['account'], $f['from']);
        $meta = [
            'Saldo awal periode: ' . rupiah($opening) . ' · Pemasukan: ' . rupiah($res['sum_in']) . ' · Pengeluaran: ' . rupiah($res['sum_out']) . ' · Saldo akhir: ' . rupiah($opening + $res['sum_in'] - $res['sum_out']),
            'Diekspor: ' . tanggal_id(date('Y-m-d')) . ' ' . date('H:i') . ' oleh ' . $by,
        ];
        return [
            'rows'  => count($rows),
            'table' => new TableExport(
                'Daftar Transaksi Pembayaran', $meta,
                [
                    ['key' => 'no', 'label' => 'No', 'type' => 'int', 'width' => 6],
                    ['key' => 'date', 'label' => 'Tanggal', 'type' => 'date', 'width' => 12],
                    ['key' => 'code', 'label' => 'Nomor Bukti', 'type' => 'text', 'width' => 20],
                    ['key' => 'type', 'label' => 'Jenis Transaksi', 'type' => 'text', 'width' => 18],
                    ['key' => 'account', 'label' => 'Rekening', 'type' => 'text', 'width' => 18],
                    ['key' => 'description', 'label' => 'Uraian', 'type' => 'text', 'width' => 36],
                    ['key' => 'in', 'label' => 'Pemasukan (Rp)', 'type' => 'money', 'width' => 16],
                    ['key' => 'out', 'label' => 'Pengeluaran (Rp)', 'type' => 'money', 'width' => 16],
                    ['key' => 'saldo', 'label' => 'Saldo (Rp)', 'type' => 'money', 'width' => 16],
                ],
                $rows,
                ['description' => 'TOTAL', 'in' => $res['sum_in'], 'out' => $res['sum_out']],
                'Transaksi'
            ),
        ];
    }
}

final class MutationRuleException extends \RuntimeException
{
    public function __construct(public array $errors, public bool $notFound = false)
    {
        parent::__construct($notFound ? 'Tidak ditemukan.' : (string) (reset($errors) ?: 'Aturan transaksi dilanggar.'));
    }
}
