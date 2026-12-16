<?php

namespace App\Http\Controllers;

use App\Enums\ActualStatus;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\PartReturn;
use App\Models\SuratJalan;
use App\Services\EaisyFinancialDashboardService;
use App\Services\InvoiceRevenueService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisionPerformanceController extends Controller
{
    public function __construct(
        private readonly EaisyFinancialDashboardService $eaisyService,
    ) {}

    /**
     * Dashboard Performa Keuangan (Biaya Produksi vs Hasil Produksi vs Sales vs Claim vs Balance)
     * — All Lines & Per Line — sesuai EAiSY + alokasi revenue invoice per departemen.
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
        $period = null;

        if ($request->filled('period')) {
            $period = KpiPeriod::find($request->integer('period'));
            if ($period && (! $year || ! $month)) {
                $year = (int) $period->year;
                $month = (int) $period->month;
            }
        }

        $year ??= (int) $now->year;
        $month ??= (int) $now->month;
        $period ??= KpiPeriod::where('year', $year)->where('month', $month)->first();

        $eaisy = $this->eaisyService->build($year, $month, $request->boolean('fresh'));

        // Hitung alokasi revenue invoice ERP per departemen berbasis net dm² (Surat Jalan - Part Return)
        $invoiceDpp = $invoices->dppForMonth($year, $month);
        $invoiceAvailable = $invoiceDpp !== null;
        $divisionPerformance = $this->buildDivisionPerformance($year, $month, $period, $invoiceDpp);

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
            'period' => $period,
            'invoiceAvailable' => $invoiceAvailable,
            'invoiceTotal' => $invoiceDpp ?? 0.0,
            'divisionPerformance' => $divisionPerformance,
        ]);
    }

    /**
     * @return array<int, array{division: Division, departments: array<int, array<string, mixed>>, revenue: float, cost: float, net: float}>
     */
    private function buildDivisionPerformance(int $year, int $month, ?KpiPeriod $period, ?float $invoiceDpp): array
    {
        $divisions = Division::with(['departments' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $sentByDept = SuratJalan::query()
            ->leftJoin('users', 'users.id', '=', 'surat_jalans.created_by')
            ->whereYear('surat_jalans.date', $year)
            ->whereMonth('surat_jalans.date', $month)
            ->selectRaw('users.department_id as dept_id, COALESCE(SUM(surat_jalans.quantity_dm2), 0) as total_dm2')
            ->groupBy('users.department_id')
            ->pluck('total_dm2', 'dept_id')
            ->map(fn ($v) => (float) $v)
            ->all();

        $returnByDept = PartReturn::query()
            ->leftJoin('surat_jalans', 'surat_jalans.id', '=', 'part_returns.surat_jalan_id')
            ->leftJoin('users as sj_users', 'sj_users.id', '=', 'surat_jalans.created_by')
            ->leftJoin('users as ret_users', 'ret_users.id', '=', 'part_returns.received_by')
            ->whereYear('part_returns.return_date', $year)
            ->whereMonth('part_returns.return_date', $month)
            ->selectRaw('COALESCE(sj_users.department_id, ret_users.department_id) as dept_id, COALESCE(SUM(part_returns.quantity_dm2), 0) as total_dm2')
            ->groupByRaw('COALESCE(sj_users.department_id, ret_users.department_id)')
            ->pluck('total_dm2', 'dept_id')
            ->map(fn ($v) => (float) $v)
            ->all();

        $netDm2ByDept = [];
        $totalNetDm2 = 0.0;
        foreach ($divisions as $division) {
            foreach ($division->departments as $dept) {
                $net = max(0.0, ($sentByDept[$dept->id] ?? 0.0) - ($returnByDept[$dept->id] ?? 0.0));
                $netDm2ByDept[$dept->id] = $net;
                $totalNetDm2 += $net;
            }
        }

        $financialKpis = Kpi::query()
            ->where('perspective', 'financial')
            ->where('is_active', true)
            ->get()
            ->groupBy('department_id');

        $actualsByKpi = collect();
        if ($period) {
            $actualsByKpi = KpiActual::query()
                ->where('kpi_period_id', $period->id)
                ->whereIn('status', [ActualStatus::Approved->value, ActualStatus::Submitted->value, ActualStatus::Draft->value])
                ->get()
                ->keyBy('kpi_id');
        }

        $result = [];
        foreach ($divisions as $division) {
            $deptRows = [];
            $divRevenue = 0.0;
            $divCost = 0.0;

            foreach ($division->departments as $dept) {
                $netDm2 = $netDm2ByDept[$dept->id] ?? 0.0;
                $revenue = ($invoiceDpp !== null && $totalNetDm2 > 0.0)
                    ? $invoiceDpp * ($netDm2 / $totalNetDm2)
                    : 0.0;

                $cost = 0.0;
                $costDetails = [];
                foreach ($financialKpis->get($dept->id, collect()) as $kpi) {
                    $actual = $actualsByKpi->get($kpi->id);
                    if (! $actual || $actual->actual_value === null) {
                        continue;
                    }
                    $val = (float) $actual->actual_value;
                    $isMonetary = $this->isMonetaryUnit((string) $kpi->unit);
                    if ($isMonetary) {
                        $cost += $this->toRupiah($val, (string) $kpi->unit);
                    }
                    $costDetails[] = [
                        'kpi' => $kpi,
                        'value' => $val,
                        'unit' => (string) $kpi->unit,
                        'is_monetary' => $isMonetary,
                    ];
                }

                $deptRows[] = [
                    'department' => $dept,
                    'net_dm2' => $netDm2,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'net' => $revenue - $cost,
                    'cost_details' => $costDetails,
                ];
                $divRevenue += $revenue;
                $divCost += $cost;
            }

            $result[] = [
                'division' => $division,
                'departments' => $deptRows,
                'revenue' => $divRevenue,
                'cost' => $divCost,
                'net' => $divRevenue - $divCost,
            ];
        }

        return $result;
    }

    private function isMonetaryUnit(string $unit): bool
    {
        $u = mb_strtolower(trim($unit));
        if ($u === '' || str_contains($u, '/') || str_contains($u, '%')) {
            return false;
        }

        return preg_match('/\b(rp|idr|rupiah|juta|jt|ribu|rb|miliar|milyar)\b/i', $u) === 1;
    }

    private function toRupiah(float $value, string $unit): float
    {
        $u = mb_strtolower(trim($unit));
        if (preg_match('/\b(miliar|milyar)\b/i', $u)) {
            return $value * 1_000_000_000;
        }
        if (preg_match('/\b(juta|jt)\b/i', $u)) {
            return $value * 1_000_000;
        }
        if (preg_match('/\b(ribu|rb)\b/i', $u)) {
            return $value * 1_000;
        }

        return $value;
    }
}
