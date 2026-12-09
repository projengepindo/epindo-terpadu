<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\PartReturn;
use App\Models\SuratJalan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DivisionPerformanceController extends Controller
{
    /**
     * Dashboard performa keuangan perusahaan (untung/rugi) per divisi.
     * Hanya dapat diakses oleh Kepala Divisi, Manajemen, dan Super Admin.
     *
     * Pendapatan dihitung dari data transaksi nyata:
     *   (Total qty_dm² Surat Jalan status sent/invoiced − Total qty_dm² Part Return)
     *   × tarif per dm².
     * Biaya dihitung dari realisasi KPI keuangan per departemen (PUR, MNT, ENG, PRD, FIN, dll.).
     */
    public function index(Request $request): View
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

        // Tarif konversi unit fisik ke rupiah (asumsi untuk demo/UAT)
        $tariffs = [
            'per_dm2' => 1000000,      // Rp per dm² pendapatan plating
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

        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->limit(12)->get();

        $divisionPerformance = [];

        foreach ($divisions as $division) {
            $departments = $division->departments()->active()->ordered()->get();

            $deptData = [];
            $divisionRevenue = 0;
            $divisionCost = 0;

            foreach ($departments as $department) {
                // Tentukan user IDs yang relevan untuk departemen ini
                if ($companyWide) {
                    // Super Admin / Management: atribut berdasarkan department dari creator
                    $revenueDm2 = $shipments
                        ->filter(fn ($sj) => $sj->createdBy && $sj->createdBy->department_id === $department->id)
                        ->sum('quantity_dm2');

                    $returnDm2 = $returns
                        ->filter(fn ($pr) => $pr->receivedBy && $pr->receivedBy->department_id === $department->id)
                        ->sum('quantity_dm2');
                } elseif ($user->isDivisionHead()) {
                    // Division Head: semua user di departemen dalam divisi mereka
                    $userIds = $department->users()->pluck('id')->toArray();

                    $revenueDm2 = $shipments
                        ->filter(fn ($sj) => $sj->createdBy && in_array($sj->createdBy->id, $userIds))
                        ->sum('quantity_dm2');

                    $returnDm2 = $returns
                        ->filter(fn ($pr) => $pr->receivedBy && in_array($pr->receivedBy->id, $userIds))
                        ->sum('quantity_dm2');
                } else {
                    // Department Head: hanya user di departemen mereka
                    $userIds = [$user->id];

                    $revenueDm2 = $shipments
                        ->filter(fn ($sj) => $sj->createdBy && in_array($sj->createdBy->id, $userIds))
                        ->sum('quantity_dm2');

                    $returnDm2 = $returns
                        ->filter(fn ($pr) => $pr->receivedBy && in_array($pr->receivedBy->id, $userIds))
                        ->sum('quantity_dm2');
                }

                $netDm2 = max(0, (float) $revenueDm2 - (float) $returnDm2);
                $revenue = $netDm2 * $tariffs['per_dm2'];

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
                    } elseif (str_contains($unit, 'kg') && str_contains($kpi->name, 'Kimia')) {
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
                    'return_dm2' => (float) $returnDm2,
                    'shipment_dm2' => (float) $revenueDm2,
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
            'companyWide' => $companyWide ?? false,
        ]);
    }
}
