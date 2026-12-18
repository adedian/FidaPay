<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\DashboardService;
use App\Services\PaymentDashboardService;

final class DashboardController extends Controller
{
    /** Dashboard dinamis: Tabungan OFF = hanya komponen Pembayaran; ON = Pembayaran + Tabungan (komponen lama tidak berubah). */
    public function index(Request $request): Response
    {
        $tabungan = feature_enabled('tabungan');
        $initial  = ['tabungan' => $tabungan, 'pembayaran' => null];
        if (can('payments.view')) {
            $initial['pembayaran'] = PaymentDashboardService::overview($request->query());
        }
        if ($tabungan) {
            $initial += [
                'summary'  => DashboardService::summary(),
                'activity' => DashboardService::activity('week'),
                'classes'  => DashboardService::classBalances($request->query()),
            ];
        }
        return $this->view('dashboard/index', ['initial' => $initial]);
    }

    /** GET /api/dashboard/payments?period=month|year|range|all&month=&year=&from=&to= */
    public function payments(Request $request): Response
    {
        Session::close();
        return $this->success(PaymentDashboardService::overview($request->query()));
    }

    public function summary(Request $request): Response
    {
        Session::close();
        return $this->success(DashboardService::summary());
    }

    /** GET /api/dashboard/classes?jenjang=&period=day|month|year&date=&month=&year= */
    public function classes(Request $request): Response
    {
        Session::close();
        return $this->success(DashboardService::classBalances($request->query()));
    }

    public function activity(Request $request): Response
    {
        Session::close();
        $range = (string) $request->query('range', 'week');
        if (!in_array($range, DashboardService::RANGES, true)) {
            return $this->error('Rentang waktu tidak valid.', 422);
        }
        return $this->success(DashboardService::activity($range));
    }
}
