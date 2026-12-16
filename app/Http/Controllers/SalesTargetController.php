<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\SalesTargetMonthly;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesTargetController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $departments = Department::with('division')->active()->ordered()->get();

        // integer() mengembalikan 0 saat parameter tidak ada, sehingga tidak boleh
        // dirangkai dengan ?? — gunakan filled() agar fallback ke departemen user/MKT.
        $departmentId = $request->filled('department')
            ? $request->integer('department')
            : ($user->department_id
                ?? $departments->firstWhere('code', 'MKT')?->id
                ?? $departments->first()?->id);

        $department = $departments->firstWhere('id', $departmentId);

        if (! $department) {
            abort(403, 'Departemen tidak tersedia.');
        }

        $year = $request->integer('year') ?: now()->year;

        $monthly = SalesTargetMonthly::where('department_id', $department->id)
            ->where('year', $year)
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = [
                'number' => $m,
                'name' => CarbonImmutable::create(2000, $m, 1)->locale('id')->translatedFormat('M'),
                'target' => $monthly->get($m)?->target_value,
                'id' => $monthly->get($m)?->id,
            ];
        }

        // Status target KPI MKT-01 per bulan tahun ini (apakah sudah di-generate).
        $kpiTargets = [];
        $mktKpi = $department->kpis()->where('code', 'MKT-01')->first();
        if ($mktKpi) {
            $periods = KpiPeriod::where('year', $year)->orderBy('month')->get()->keyBy('id');
            $targets = $mktKpi->targets()->whereIn('kpi_period_id', $periods->keys())->get();
            foreach ($targets as $target) {
                $period = $periods->get($target->kpi_period_id);
                $month = $period?->month;
                if ($month === null) {
                    continue;
                }
                $kpiTargets[$month] = [
                    'period' => $period?->label ?? (string) $month,
                    'target' => $target->target_value,
                    'status' => $period?->status->value ?? null,
                ];
            }
        }

        $canManage = $user->canInputFor($department->id) || $user->isSuperAdmin();

        return view('sales-target.index', [
            'department' => $department,
            'departments' => $departments,
            'year' => $year,
            'annualTarget' => $department->sales_target_annual,
            'months' => $months,
            'kpiTargets' => $kpiTargets,
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'sales_target_annual' => ['nullable', 'numeric', 'min:0'],
        ]);

        $department = Department::findOrFail($data['department_id']);

        abort_unless($user->canInputFor($department->id) || $user->isSuperAdmin(), 403);

        $old = $department->sales_target_annual;

        $department->update([
            'sales_target_annual' => $data['sales_target_annual'] ?? null,
        ]);

        AuditLogger::log('update', $department, "Mengubah target penjualan tahunan {$department->name} {$data['year']}", [
            'sales_target_annual' => $old,
        ], [
            'sales_target_annual' => $data['sales_target_annual'],
        ]);

        return back()->with('status', "Target penjualan tahunan {$department->name} tahun {$data['year']} disimpan.")
            ->withInput(['department' => $department->id, 'year' => $data['year']]);
    }

    public function update(Request $request, SalesTargetMonthly $target)
    {
        $user = $request->user();

        abort_unless($user->canInputFor($target->department_id) || $user->isSuperAdmin(), 403);

        $data = $request->validate([
            'target_value' => ['required', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $target->target_value;

        $target->update([
            'target_value' => $data['target_value'],
            'note' => $data['note'],
            'updated_by' => $user->id,
        ]);

        AuditLogger::log('update', $target, "Mengubah target penjualan bulanan {$target->department->name} {$target->month}/{$target->year}", [
            'target_value' => $old,
        ], [
            'target_value' => $data['target_value'],
        ]);

        return back()->with('status', "Target penjualan bulan {$target->month}/{$target->year} diperbarui.")
            ->withInput(['department' => $target->department_id, 'year' => $target->year]);
    }

    /**
     * Bagi target tahunan ke 12 bulan dan salin ke target KPI MKT-01 per periode.
     */
    public function distribute(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $department = Department::findOrFail($data['department_id']);

        abort_unless($user->canInputFor($department->id) || $user->isSuperAdmin(), 403);

        $annual = $department->sales_target_annual;

        if (! $annual || $annual <= 0) {
            return back()->withErrors([
                'sales_target_annual' => 'Target penjualan tahunan belum diisi atau nol.',
            ])->withInput(['department' => $department->id, 'year' => $data['year']]);
        }

        $monthly = round($annual / 12, 2);

        DB::transaction(function () use ($department, $data, $monthly, $annual, $user) {
            foreach (range(1, 12) as $month) {
                SalesTargetMonthly::updateOrCreate(
                    ['department_id' => $department->id, 'year' => $data['year'], 'month' => $month],
                    [
                        'target_value' => $monthly,
                        'note' => 'Distribusi target tahunan '.number_format($annual, 0, ',', '.').' dibagi 12 bulan.',
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ],
                );
            }

            // Salin target bulanan ke KPI MKT-01 untuk setiap periode yang tidak terkunci.
            // KPI bersatuan persen memakai target capaian (default 100%), bukan nominal rupiah.
            $mktKpi = $department->kpis()->where('code', 'MKT-01')->first();

            if ($mktKpi) {
                $kpiTargetValue = trim((string) $mktKpi->unit) === '%'
                    ? (float) ($mktKpi->default_target ?? 100)
                    : $monthly;

                foreach (range(1, 12) as $month) {
                    $period = KpiPeriod::forDate($data['year'], $month);
                    if ($period->status === \App\Enums\PeriodStatus::Locked) {
                        continue;
                    }

                    KpiTarget::updateOrCreate(
                        ['kpi_id' => $mktKpi->id, 'kpi_period_id' => $period->id],
                        ['target_value' => $kpiTargetValue],
                    );
                }
            }
        });

        AuditLogger::log('update', $department, "Mendistribusikan target penjualan tahunan {$department->name} {$data['year']} ke 12 bulan (".number_format($monthly, 0, ',', '.').' per bulan)');

        return back()->with('status', 'Target tahunan Rp '.number_format($annual, 0, ',', '.').' dibagi ke 12 bulan ('.number_format($monthly, 0, ',', '.').' per bulan) dan disalin ke target KPI MKT-01.')
            ->withInput(['department' => $department->id, 'year' => $data['year']]);
    }
}
