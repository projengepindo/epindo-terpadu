<?php

namespace App\Http\Controllers;

use App\Models\KpiPeriod;
use App\Services\EaisyFinancialDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisionPerformanceController extends Controller
{
    public function __construct(
        private readonly EaisyFinancialDashboardService $eaisyService,
    ) {}

    /**
     * Dashboard Performa Keuangan (Biaya Produksi vs Hasil Produksi vs Sales vs Claim vs Balance)
     * — All Lines & Per Line — sesuai EAiSY, langsung dari `project_epindo`.
     * Hanya dapat diakses oleh Kepala Divisi, Manajemen, dan Super Admin.
     */
    public function index(Request $request, InvoiceRevenueService $invoices): View
    {
        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin() || $user->isManagement() || $user->isDivisionHead(),
            403,
            'Hanya Kepala Divisi, Manajemen, dan Super Admin yang dapat mengakses halaman ini.'
        );

        $now = now('Asia/Jakarta');
        $year = $request->filled('year') ? max(2024, min(2035, (int) $request->query('year'))) : null;
        $month = $request->filled('month') ? max(1, min(12, (int) $request->query('month'))) : null;

        if ($request->filled('period') && (! $year || ! $month)) {
            $period = KpiPeriod::find($request->integer('period'));
            if ($period) {
                $year = (int) $period->year;
                $month = (int) $period->month;
            }
        }

        $year ??= (int) $now->year;
        $month ??= (int) $now->month;

        $eaisy = $this->eaisyService->build($year, $month, $request->boolean('fresh'));

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return view('division-performance.index', [
            'eaisy' => $eaisy,
            'selectedYear' => $year,
            'selectedMonth' => $month,
            'months' => $months,
        ]);
    }
}
