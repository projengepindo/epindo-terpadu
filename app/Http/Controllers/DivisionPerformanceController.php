<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\PartReturn;
use App\Models\SuratJalan;
use App\Services\InvoiceRevenueService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisionPerformanceController extends Controller
{
    /**
     * Dashboard performa keuangan perusahaan (untung/rugi) per divisi.
     * Hanya dapat diakses oleh Kepala Divisi, Manajemen, dan Super Admin.
     *
     * Pendapatan = total DPP invoice ERP pada bulan periode, dibagi ke departemen
     * menurut porsi qty_dm² bersih (Surat Jalan status sent/invoiced − Part Return).
     * Biaya dihitung dari realisasi KPI keuangan per departemen (PUR, MNT, ENG, PRD, FIN, dll.).
     */
    public function index(Request $request, InvoiceRevenueService $invoices): View
    {
        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin() || $user->isManagement() || $user->isDivisionHead(),
            403,
            'Hanya Kepala Divisi, Manajemen, dan Super Admin yang dapat mengakses halaman ini.'
        );

        // Periode yang dipilih (default: periode dengan data transaksi terbaru)
        $periodId = $request->integer('period');

        if ($periodId) {
            $period = KpiPeriod::find($periodId);
        } else {
            // Cari periode yang memiliki data transaksi dengan creator yang memiliki department
            $latestShipment = SuratJalan::whereIn('status', ['sent', 'invoiced'])
                ->whereHas('createdBy', function ($q) {
                    $q->whereNotNull('department_id');
                })
                ->orderBy('date', 'desc')
                ->first();
            $latestReturn = PartReturn::whereIn('status', ['received', 'inspected', 'reworked', 'credited', 'scrapped'])
                ->whereHas('receivedBy', function ($q) {
                    $q->whereNotNull('department_id');
                })
                ->orderBy('return_date', 'desc')
                ->first();

            $latestDate = null;
            if ($latestShipment && $latestReturn) {
                $latestDate = $latestShipment->date > $latestReturn->return_date ? $latestShipment->date : $latestReturn->return_date;
            } elseif ($latestShipment) {
                $latestDate = $latestShipment->date;
            } elseif ($latestReturn) {
                $latestDate = $latestReturn->return_date;
            }

            if ($latestDate) {
                $period = KpiPeriod::where('year', $latestDate->year)
                    ->where('month', $latestDate->month)
                    ->first() ?? KpiPeriod::resolve();
            } else {
                $period = KpiPeriod::resolve();
            }
        }

        if (! $period) {
            $period = KpiPeriod::resolve();
        }

        // Tarif biaya utilitas (asumsi; belum diganti data ERP). Pendapatan kini memakai invoice ERP.
        $tariffs = [
            'air_m3' => 15000,         // Rp per m³ air
            'listrik_kwh' => 1400,     // Rp per kWh
            'kimia_kg' => 75000,       // Rp per kg kimia
        ];

        // Ambil semua surat jalan dan part return untuk periode ini
        $shipments = SuratJalan::whereIn('status', ['sent', 'invoiced'])
            ->whereYear('date', $period->year)
            ->whereMonth('date', $period->month)
            ->with('createdBy.department.division')
            ->get();

        $returns = PartReturn::whereIn('status', ['received', 'inspected', 'reworked', 'credited', 'scrapped'])
            ->whereYear('return_date', $period->year)
            ->whereMonth('return_date', $period->month)
            ->with('receivedBy.department.division')
            ->get();

        // Tentukan divisi yang visible
        if ($user->isSuperAdmin() || $user->isManagement()) {
            $divisions = Division::active()->ordered()->get();
            $companyWide = true;
        } elseif ($user->isDivisionHead() && $user->division_id) {
            $divisions = Division::active()->ordered()->where('id', $user->division_id)->get();
            $companyWide = false;
        } else {
            $divisions = collect();
            $companyWide = false;
        }

        // Porsi pendapatan memakai qty_dm² bersih seluruh departemen (bukan hanya divisi yang terlihat),
        // sehingga porsi semua departemen menjumlah 100% dari invoice bulan itu.
        $shipmentDm2ByDepartment = $shipments
            ->groupBy(fn ($sj) => $sj->createdBy?->department_id)
            ->map(fn ($rows) => (float) $rows->sum('quantity_dm2'));
        $returnDm2ByDepartment = $returns
            ->groupBy(fn ($pr) => $pr->receivedBy?->department_id)
            ->map(fn ($rows) => (float) $rows->sum('quantity_dm2'));

        $netDm2ByDepartment = [];
        foreach ($shipmentDm2ByDepartment->keys()->merge($returnDm2ByDepartment->keys())->unique() as $departmentId) {
            if (! $departmentId) {
                continue;
            }

            $netDm2ByDepartment[(int) $departmentId] = max(
                0.0,
                (float) ($shipmentDm2ByDepartment[$departmentId] ?? 0.0) - (float) ($returnDm2ByDepartment[$departmentId] ?? 0.0),
            );
        }

        $totalNetDm2 = array_sum($netDm2ByDepartment);
        $invoiceDpp = $invoices->dppForMonth($period->year, $period->month);

        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->limit(12)->get();

        $divisionPerformance = [];

        foreach ($divisions as $division) {
            $departments = $division->departments()->active()->ordered()->get();

            $deptData = [];
            $divisionRevenue = 0;
            $divisionCost = 0;

            foreach ($departments as $department) {
                $shipmentDm2 = (float) ($shipmentDm2ByDepartment[$department->id] ?? 0.0);
                $returnDm2 = (float) ($returnDm2ByDepartment[$department->id] ?? 0.0);
                $netDm2 = $netDm2ByDepartment[$department->id] ?? 0.0;

                // Null berarti replika invoice tidak terbaca; pendapatan ditampilkan 0, bukan tebakan.
                $revenue = $invoiceDpp !== null && $totalNetDm2 > 0
                    ? $invoiceDpp * ($netDm2 / $totalNetDm2)
                    : 0.0;

                // --- Biaya per departemen dari KPI keuangan ---
                $cost = 0;
                $costDetails = [];

                $financialKpis = Kpi::where('department_id', $department->id)
                    ->where('perspective', 'financial')
                    ->active()
                    ->get();

                foreach ($financialKpis as $kpi) {
                    $actual = KpiActual::where('kpi_id', $kpi->id)
                        ->where('kpi_period_id', $period->id)
                        ->first();

                    if (! $actual || $actual->actual_value === null) {
                        continue;
                    }

                    $value = (float) $actual->actual_value;
                    $unit = strtolower($kpi->unit);
                    $costRp = 0;

                    // Konversi ke rupiah berdasarkan satuan
                    if ($unit === 'rp juta' || $unit === 'rp' || $unit === 'rupiah') {
                        $costRp = $value * 1000000;
                    } elseif (str_contains($unit, 'juta')) {
                        $costRp = $value * 1000000;
                    } elseif (str_contains($unit, 'm3') && str_contains($kpi->name, 'Air')) {
                        $costRp = $value * $tariffs['air_m3'];
                    } elseif (str_contains($unit, 'kwh') || str_contains($unit, 'listrik')) {
                        $costRp = $value * $tariffs['listrik_kwh'];
                    } elseif ($unit === 'kg' && str_contains($kpi->name, 'Kimia')) {
                        $costRp = $value * $tariffs['kimia_kg'];
                    } elseif (in_array($unit, ['%', 'ppmm', 'kasus/1jt jam', 'aktivitas', 'studi', 'skor', 'hari', 'kali', 'temuan', 'customer', 'supplier', 'proyek', 'kejadian', 'dm²/man-hour', 'dm/m²', 'kg/m²', 'm³'])) {
                        $costDetails[] = [
                            'kpi_code' => $kpi->code,
                            'kpi_name' => $kpi->name,
                            'value' => $value,
                            'unit' => $kpi->unit,
                            'cost_rp' => 0,
                            'is_monetary' => false,
                        ];

                        continue;
                    } else {
                        $costRp = $value;
                    }

                    if ($costRp > 0) {
                        $cost += $costRp;
                    }

                    $costDetails[] = [
                        'kpi_code' => $kpi->code,
                        'kpi_name' => $kpi->name,
                        'value' => $value,
                        'unit' => $kpi->unit,
                        'cost_rp' => $costRp,
                        'is_monetary' => $costRp > 0,
                    ];
                }

                $deptData[] = [
                    'department' => $department,
                    'revenue' => $revenue,
                    'revenue_dm2' => $netDm2,
                    'return_dm2' => $returnDm2,
                    'shipment_dm2' => $shipmentDm2,
                    'cost' => $cost,
                    'profit' => $revenue - $cost,
                    'cost_details' => $costDetails,
                ];

                $divisionRevenue += $revenue;
                $divisionCost += $cost;
            }

            $divisionPerformance[] = [
                'division' => $division,
                'departments' => $deptData,
                'total_revenue' => $divisionRevenue,
                'total_cost' => $divisionCost,
                'total_profit' => $divisionRevenue - $divisionCost,
                'profit_margin' => $divisionRevenue > 0
                    ? (($divisionRevenue - $divisionCost) / $divisionRevenue) * 100
                    : 0,
            ];
        }

        // Grand total seluruh divisi yang visible
        $grandRevenue = array_sum(array_column($divisionPerformance, 'total_revenue'));
        $grandCost = array_sum(array_column($divisionPerformance, 'total_cost'));
        $grandProfit = $grandRevenue - $grandCost;

        return view('division-performance.index', [
            'period' => $period,
            'periods' => $periods,
            'divisionPerformance' => $divisionPerformance,
            'grandRevenue' => $grandRevenue,
            'grandCost' => $grandCost,
            'grandProfit' => $grandProfit,
            'grandMargin' => $grandRevenue > 0 ? ($grandProfit / $grandRevenue) * 100 : 0,
            'tariffs' => $tariffs,
            'invoiceAvailable' => $invoiceDpp !== null,
            'invoiceDpp' => $invoiceDpp ?? 0.0,
            'companyWide' => $companyWide ?? false,
        ]);
    }
}
