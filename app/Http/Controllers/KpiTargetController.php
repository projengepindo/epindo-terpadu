<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\OpacPlan;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class KpiTargetController extends Controller
{
    public const PRESET_UNITS = [
        'dm2/MH',
        '%',
        'ppm',
        'Hari kerja',
        'x kejadian',
        'poin',
        'customer',
        'orang',
        'jam',
        'Rp',
        'Rp Juta',
    ];

    private const MONTHS = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public function index(Request $request): View
    {
        $year = max(2024, min(2035, (int) $request->query('year', (int) date('Y') + 1)));

        $divisions = Division::orderBy('name')->get();
        $departments = Department::with('division')->orderBy('division_id')->orderBy('name')->get();
        $productionLines = ProductionLine::orderBy('id')->get();

        $divisionId = $request->filled('division_id') ? (int) $request->query('division_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $productionLineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        if ($request->filled('unit_key')) {
            $key = (string) $request->query('unit_key');
            if (preg_match('/^line:(\d+):(\d+)$/', $key, $m)) {
                $departmentId = (int) $m[1];
                $productionLineId = (int) $m[2];
            } elseif (preg_match('/^dept:(\d+)$/', $key, $m)) {
                $departmentId = (int) $m[1];
                $productionLineId = null;
            } else {
                $departmentId = null;
                $productionLineId = null;
            }
        }

        // Default ke departemen user yang login atau departemen pertama agar tabel langsung terisi
        if (! $divisionId && ! $departmentId) {
            $user = $request->user();
            if ($user?->department_id) {
                $departmentId = (int) $user->department_id;
            } elseif ($user?->division_id) {
                $divisionId = (int) $user->division_id;
            } elseif ($departments->isNotEmpty()) {
                $departmentId = (int) $departments->first()->id;
            }
        }

        if ($departmentId && ! $divisionId) {
            $divisionId = $departments->firstWhere('id', $departmentId)?->division_id;
        }

        $kpis = $this->queryKpis($divisionId, $departmentId, $productionLineId);

        $periods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $periodIds = $periods->pluck('id')->all();

        $savedTargets = KpiTarget::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $periodIds)
            ->get()
            ->groupBy('kpi_id');

        $rows = $kpis->map(function (Kpi $kpi) use ($periods, $savedTargets) {
            $byPeriod = ($savedTargets->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $monthly = [];
            $hasSaved = false;

            for ($m = 1; $m <= 12; $m++) {
                $period = $periods->get($m);
                $val = $period ? $byPeriod->get($period->id)?->target_value : null;
                if ($val !== null) {
                    $hasSaved = true;
                    $monthly[$m] = (float) $val;
                } else {
                    $monthly[$m] = $kpi->default_target !== null ? (float) $kpi->default_target : null;
                }
            }

            return [
                'kpi' => $kpi,
                'monthly' => $monthly,
                'has_saved' => $hasSaved,
            ];
        });

        $unitOptions = collect(self::PRESET_UNITS)
            ->merge(Kpi::whereNotNull('unit')->distinct()->pluck('unit'))
            ->map(fn ($u) => trim((string) $u))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $user = $request->user();
        $canEdit = $user && ($user->role?->canManageMaster() || $user->role?->canInput() || $user->role?->canApprove());

        $selectedUnitKey = $productionLineId && $departmentId
            ? "line:{$departmentId}:{$productionLineId}"
            : ($departmentId ? "dept:{$departmentId}" : '');

        return view('kpi-targets.index', [
            'rows' => $rows,
            'months' => self::MONTHS,
            'divisions' => $divisions,
            'departments' => $departments,
            'productionLines' => $productionLines,
            'selectedYear' => $year,
            'selectedDivisionId' => $divisionId,
            'selectedDepartmentId' => $departmentId,
            'selectedLineId' => $productionLineId,
            'selectedUnitKey' => $selectedUnitKey,
            'unitOptions' => $unitOptions,
            'canEdit' => $canEdit,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'division_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'production_line_id' => ['nullable', 'integer'],
            'targets' => ['required', 'array'],
            'targets.*' => ['array'],
            'targets.*.*' => ['nullable', 'numeric'],
            'units' => ['nullable', 'array'],
            'units.*' => ['nullable', 'string', 'max:40'],
            'custom_units' => ['nullable', 'array'],
            'custom_units.*' => ['nullable', 'string', 'max:40'],
        ]);

        $year = (int) $validated['year'];

        DB::transaction(function () use ($validated, $year) {
            $periods = [];
            for ($m = 1; $m <= 12; $m++) {
                $periods[$m] = KpiPeriod::forDate($year, $m);
            }

            $units = $validated['units'] ?? [];
            $customUnits = $validated['custom_units'] ?? [];

            foreach ($validated['targets'] as $kpiId => $monthsData) {
                $kpi = Kpi::find($kpiId);
                if (! $kpi) {
                    continue;
                }

                $unitChoice = trim((string) ($units[$kpiId] ?? ''));
                $customUnit = trim((string) ($customUnits[$kpiId] ?? ''));
                $finalUnit = $unitChoice === '__custom__' ? $customUnit : $unitChoice;
                if ($finalUnit !== '' && $finalUnit !== $kpi->unit) {
                    $kpi->update(['unit' => $finalUnit]);
                }

                foreach ($monthsData as $month => $value) {
                    $m = (int) $month;
                    if ($m < 1 || $m > 12 || $value === null || $value === '') {
                        continue;
                    }

                    KpiTarget::updateOrCreate(
                        [
                            'kpi_id' => $kpi->id,
                            'kpi_period_id' => $periods[$m]->id,
                        ],
                        [
                            'target_value' => (float) $value,
                        ]
                    );
                }
            }
        });

        return redirect()
            ->route('kpi-target.index', [
                'year' => $year,
                'division_id' => $validated['division_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'production_line_id' => $validated['production_line_id'] ?? null,
            ])
            ->with('success', "Target KPI 12 bulan tahun {$year} beserta satuan berhasil disimpan.");
    }

    public function printOpac(Request $request): View
    {
        $year = max(2024, min(2035, (int) $request->query('year', (int) date('Y'))));
        $divisionId = $request->filled('division_id') ? (int) $request->query('division_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $productionLineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        if ($request->filled('unit_key')) {
            $key = (string) $request->query('unit_key');
            if (preg_match('/^line:(\d+):(\d+)$/', $key, $m)) {
                $departmentId = (int) $m[1];
                $productionLineId = (int) $m[2];
            } elseif (preg_match('/^dept:(\d+)$/', $key, $m)) {
                $departmentId = (int) $m[1];
                $productionLineId = null;
            } else {
                $departmentId = null;
                $productionLineId = null;
            }
        }

        $division = $divisionId ? Division::find($divisionId) : null;
        $department = $departmentId ? Department::with('division')->find($departmentId) : null;
        $productionLine = $productionLineId ? ProductionLine::find($productionLineId) : null;
        if ($department && ! $division) {
            $division = $department->division;
        }

        $kpis = $this->queryKpis($divisionId, $departmentId, $productionLineId);

        $currPeriods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $prevPeriods = KpiPeriod::where('year', $year - 1)->get()->keyBy('month');

        $targets = KpiTarget::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $currPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $currActuals = KpiActual::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $currPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $prevActuals = KpiActual::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $prevPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $rawWeightTotal = (float) $kpis->sum('weight');
        $deptCount = $kpis->pluck('department_id')->unique()->count();
        $isCombinedDivision = $deptCount > 1 && $rawWeightTotal > 0;

        $rows = $kpis->map(function (Kpi $kpi) use ($currPeriods, $targets, $currActuals, $prevActuals, $isCombinedDivision, $rawWeightTotal) {
            $tByP = ($targets->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $aByP = ($currActuals->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $prevList = $prevActuals->get($kpi->id) ?? collect();

            $months = [];
            $actualVals = [];
            for ($m = 1; $m <= 12; $m++) {
                $p = $currPeriods->get($m);
                $tVal = $p ? $tByP->get($p->id)?->target_value : null;
                $aVal = $p ? $aByP->get($p->id)?->actual_value : null;
                $targetNum = $tVal !== null ? (float) $tVal : ($kpi->default_target !== null ? (float) $kpi->default_target : null);
                $actualNum = $aVal !== null ? (float) $aVal : null;
                if ($actualNum !== null) {
                    $actualVals[] = $actualNum;
                }

                $months[$m] = [
                    'target' => $targetNum,
                    'actual' => $actualNum,
                    'miss' => $this->isMissed($kpi->polarity->value ?? 'max', $targetNum, $actualNum),
                ];
            }

            $prevAvg = $prevList->isNotEmpty() ? (float) $prevList->avg('actual_value') : null;
            $currAvg = count($actualVals) ? array_sum($actualVals) / count($actualVals) : null;
            $effectiveWeight = $isCombinedDivision
                ? round(((float) $kpi->weight / $rawWeightTotal) * 100, 2)
                : (float) $kpi->weight;

            return [
                'kpi' => $kpi,
                'effective_weight' => $effectiveWeight,
                'prev_year_val' => $prevAvg,
                'curr_year_val' => $currAvg,
                'months' => $months,
            ];
        });

        $effectiveWeightTotal = round((float) $rows->sum('effective_weight'), 2);

        $opacPlan = OpacPlan::where('year', $year)->first();
        $scopeLabel = $productionLine
            ? "{$productionLine->name} (".($department?->name ?? $division?->name ?? 'Divisi Produksi').')'
            : ($department
                ? "{$department->name} ({$division?->name})"
                : ($division ? $division->name : 'Seluruh Perusahaan'));

        $director = User::where('role', Role::Management)->first()?->name ?? 'Sugiono Djojo Sutikno';
        $mrUser = User::where('email', 'kadiv.msqa@kpi.test')->first();
        $mrName = $mrUser?->name ?? 'Dian Kurniata';
        $divHeadUser = $division
            ? User::where('role', Role::DivisionHead)->where('division_id', $division->id)->first()
            : null;
        $deptHeadUser = $department
            ? User::where('role', Role::DepartmentHead)->where('department_id', $department->id)->first()
            : null;

        if ($deptHeadUser) {
            $dibuat = ['name' => $deptHeadUser->name, 'title' => $deptHeadUser->job_title ?: 'Kepala Departemen'];
            $diperiksa = ['name' => $divHeadUser?->name ?? 'Kepala Divisi', 'title' => $divHeadUser?->job_title ?: 'Kepala Divisi'];
        } else {
            $dibuat = ['name' => $divHeadUser?->name ?? 'Kepala Divisi', 'title' => $divHeadUser?->job_title ?: 'Kepala Divisi'];
            $diperiksa = ['name' => $opacPlan?->diperiksa_name ?? 'I Ketut Suastawa', 'title' => $opacPlan?->diperiksa_title ?? 'Plant Manager'];
        }

        return view('kpi-targets.print-opac', [
            'year' => $year,
            'scopeLabel' => $scopeLabel,
            'department' => $department,
            'division' => $division,
            'productionLine' => $productionLine,
            'rows' => $rows,
            'deptCount' => $deptCount,
            'isCombinedDivision' => $isCombinedDivision,
            'rawWeightTotal' => $rawWeightTotal,
            'effectiveWeightTotal' => $effectiveWeightTotal,
            'months' => self::MONTHS,
            'opacPlan' => $opacPlan,
            'headerTexts' => \App\Support\OpacPolicyFilter::forScope($opacPlan, $division, $department),
            'signatories' => [
                'diketahui' => ['name' => $director, 'title' => 'Presiden Direktur'],
                'disetujui' => ['name' => $mrName, 'title' => 'MR'],
                'diperiksa' => $diperiksa,
                'dibuat' => $dibuat,
            ],
        ]);
    }

    public function exportExcel(Request $request, $year): RedirectResponse
    {
        return back()->with('info', 'Gunakan tombol Print OPAC untuk mencetak atau menyimpan PDF.');
    }

    private function queryKpis(?int $divisionId, ?int $departmentId, ?int $productionLineId = null)
    {
        return Kpi::with(['department.division', 'productionLine'])
            ->when($productionLineId, fn ($q) => $q->where('production_line_id', $productionLineId))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when(! $departmentId && $divisionId, fn ($q) => $q->whereHas('department', fn ($d) => $d->where('division_id', $divisionId)))
            ->active()
            ->orderBy('department_id')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();
    }

    private function isMissed(string $polarity, ?float $target, ?float $actual): bool
    {
        if ($target === null || $actual === null) {
            return false;
        }

        return $polarity === 'min' ? $actual > $target : $actual < $target;
    }
}
