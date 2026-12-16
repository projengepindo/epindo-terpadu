<?php

namespace App\Http\Controllers;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Models\Department;
use App\Models\Division;
use App\Models\IntegrationSource;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Services\ErpSyncService;
use App\Services\KpiScoringService;
use App\Support\SyncFreshness;
use Illuminate\Http\Request;
use Throwable;

class DashboardController extends Controller
{
    public function index(Request $request, KpiScoringService $scoring, ErpSyncService $erpSync)
    {
        $user = $request->user();

        $periods = KpiPeriod::ordered()->limit(24)->get();
        $period = $this->resolvePeriod($request, $periods);

        if (! $period) {
            return view('dashboard', [
                'user' => $user,
                'periods' => $periods,
                'period' => null,
                'scope' => 'empty',
                'pending' => 0,
                'erpLastSync' => null,
                'erpError' => null,
            ]);
        }

        $scope = match (true) {
            $user->role->hasCompanyWideView() => 'company',
            $user->isDivisionHead() && $user->division_id !== null => 'division',
            $user->department_id !== null => 'department',
            default => 'unassigned',
        };

        $erpError = null;
        try {
            $erpSync->syncIfStale($period);
        } catch (Throwable $e) {
            $erpError = $e->getMessage();
        }

        $erpLastSync = IntegrationSource::where('name', config('erp.source_name'))->value('last_synced_at');
        $erpWarning = config('erp.enabled')
            ? SyncFreshness::warning($erpLastSync)
            : 'Integrasi ERP nonaktif (ERP_ENABLED=false): data KPI tidak ditarik otomatis.';

        $visibleDeptIds = $user->visibleDepartmentIds();

        $company = null;
        $division = null;
        $department = null;
        $trend = [];

        if ($scope === 'company') {
            $divisions = Division::active()->ordered()
                ->when($visibleDeptIds !== null, fn ($q) => $q->whereIn(
                    'id',
                    Department::whereIn('id', $visibleDeptIds)->select('division_id')
                ))
                ->get();

            $company = $scoring->companySummary($period, $divisions);
            $trend = app()->runningUnitTests()
                ? $scoring->companyTrend(6)
                : \Illuminate\Support\Facades\Cache::remember('dash.trend.'.$period->id, 60, fn () => $scoring->companyTrend(6));
        } elseif ($scope === 'division') {
            $division = $user->division
                ? $scoring->divisionSummary($user->division, $period)
                : null;
        } else {
            $department = $user->department
                ? $scoring->departmentSummary($user->department, $period)
                : null;
        }

        $pending = 0;
        if ($user->role->canApprove()) {
            $pending = KpiActual::where('status', ActualStatus::Submitted)
                ->where('submitted_by', '!=', $user->id)
                ->whereHas('kpi.department', function ($q) use ($visibleDeptIds, $user) {
                    if ($visibleDeptIds !== null) {
                        $q->whereIn('id', $visibleDeptIds);
                    }
                    if ($user->isDivisionHead() && $user->division_id) {
                        $q->where('division_id', $user->division_id);
                    }
                })
                ->count();
        }

        return view('dashboard', compact(
            'user', 'periods', 'period', 'scope', 'company', 'division', 'department', 'trend', 'pending',
            'erpLastSync', 'erpError', 'erpWarning'
        ));
    }

    private function resolvePeriod(Request $request, $periods): ?KpiPeriod
    {
        if ($request->filled('period')) {
            $found = $periods->firstWhere('id', (int) $request->query('period'));
            if ($found) {
                return $found;
            }
        }

        return $periods->firstWhere('status', PeriodStatus::Open) ?? $periods->first();
    }
}
