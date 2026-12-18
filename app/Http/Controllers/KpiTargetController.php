<?php

namespace App\Http\Controllers;

use App\Enums\PeriodStatus;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActivity;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\OpacPlan;
use App\Models\ProductionLine;
use App\Models\ProductionLineSupervisor;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\KpiTargetExcelImportService;
use App\Services\OpacReportService;
use App\Services\OpacTargetExcelService;
use App\Support\OpacPolicyFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        $activityCounts = KpiActivity::whereIn('kpi_id', $kpis->pluck('id'))
            ->where('year', $year)
            ->selectRaw('kpi_id, COUNT(*) as cnt')
            ->groupBy('kpi_id')
            ->pluck('cnt', 'kpi_id');

        $rows = $kpis->map(function (Kpi $kpi) use ($periods, $savedTargets, $activityCounts) {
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
                'activities_count' => (int) ($activityCounts->get($kpi->id) ?? 0),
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
        $canEdit = $user && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve'));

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
        $user = $request->user();
        abort_unless(
            $user && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve')),
            403,
            'Anda tidak memiliki izin mengubah target KPI.'
        );

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'division_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'production_line_id' => ['nullable', 'integer'],
            'targets' => ['required', 'array'],
            'targets.*' => ['array'],
            'targets.*.*' => ['nullable', 'numeric'],
            'units' => ['nullable', 'array'],
            'units.*' => ['nullable', 'string', 'max:30'],
            'custom_units' => ['nullable', 'array'],
            'custom_units.*' => ['nullable', 'string', 'max:30'],
        ]);

        $year = (int) $validated['year'];
        $visibleDeptIds = $user->visibleDepartmentIds();
        $kpiIds = array_keys($validated['targets']);
        $kpis = Kpi::whereIn('id', $kpiIds)->get()->keyBy('id');

        if ($visibleDeptIds !== null) {
            foreach ($kpis as $kpi) {
                abort_unless(
                    in_array($kpi->department_id, $visibleDeptIds, true),
                    403,
                    'Anda tidak berhak mengubah target KPI departemen lain.'
                );
            }
        }

        $savedCells = 0;
        $skippedLocked = 0;

        DB::transaction(function () use ($validated, $year, $kpis, $user, &$savedCells, &$skippedLocked) {
            $periods = [];
            for ($m = 1; $m <= 12; $m++) {
                $periods[$m] = KpiPeriod::forDate($year, $m);
            }

            $units = $validated['units'] ?? [];
            $customUnits = $validated['custom_units'] ?? [];

            foreach ($validated['targets'] as $kpiId => $monthsData) {
                $kpi = $kpis->get((int) $kpiId);
                if (! $kpi) {
                    continue;
                }

                $unitChoice = trim((string) ($units[$kpiId] ?? ''));
                $customUnit = trim((string) ($customUnits[$kpiId] ?? ''));
                $finalUnit = $unitChoice === '__custom__' ? $customUnit : $unitChoice;
                if ($finalUnit !== '' && $finalUnit !== $kpi->unit && ($user->hasPermissionTo('master.manage') || $user->canInputFor($kpi->department_id))) {
                    $kpi->update(['unit' => mb_substr($finalUnit, 0, 30)]);
                }

                foreach ($monthsData as $month => $value) {
                    $m = (int) $month;
                    if ($m < 1 || $m > 12 || $value === null || $value === '') {
                        continue;
                    }
                    if ($periods[$m]->status === PeriodStatus::Locked) {
                        $skippedLocked++;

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
                    $savedCells++;
                }
            }
        });

        AuditLogger::log('update', $user, "Memperbarui {$savedCells} target KPI tahun {$year}");

        $msg = "Target KPI 12 bulan tahun {$year} beserta satuan berhasil disimpan ({$savedCells} sel).";
        if ($skippedLocked > 0) {
            $msg .= " {$skippedLocked} sel pada periode terkunci dilewati.";
        }

        return redirect()
            ->route('kpi-target.index', [
                'year' => $year,
                'division_id' => $validated['division_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'production_line_id' => $validated['production_line_id'] ?? null,
            ])
            ->with('success', $msg);
    }

    public function printOpac(Request $request): View
    {
        return view('kpi-targets.print-opac', $this->buildOpacData($request));
    }

    public function exportOpacExcel(Request $request, OpacTargetExcelService $excel): StreamedResponse
    {
        return $excel->download($this->buildOpacData($request));
    }

    public function downloadImportTemplate(Request $request, KpiTargetExcelImportService $importer): StreamedResponse
    {
        $year = max(2024, min(2035, (int) $request->query('year', (int) date('Y'))));
        $divisionId = $request->filled('division_id') ? (int) $request->query('division_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $productionLineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        $kpis = $this->queryKpis($divisionId, $departmentId, $productionLineId);
        $periods = KpiPeriod::where('year', $year)->get()->keyBy('id');
        $targets = KpiTarget::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $periods->keys())
            ->get();

        $targetsByKpiMonth = [];
        foreach ($targets as $t) {
            $m = $periods->get($t->kpi_period_id)?->month;
            if ($m) {
                $targetsByKpiMonth[$t->kpi_id][(int) $m] = (float) $t->target_value;
            }
        }

        return $importer->downloadTemplate($year, $kpis, $targetsByKpiMonth);
    }

    public function importExcel(Request $request, KpiTargetExcelImportService $importer): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve')),
            403,
            'Anda tidak memiliki izin mengimpor target KPI tahunan.'
        );

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
            'dry_run' => ['nullable', 'boolean'],
            'division_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'production_line_id' => ['nullable', 'integer'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx / .xls) terlebih dahulu.',
            'file.mimes' => 'Format file harus Excel (.xlsx atau .xls).',
        ]);

        $year = (int) $validated['year'];
        $dryRun = $request->boolean('dry_run');
        $allowedDeptIds = $user->visibleDepartmentIds();

        $report = $importer->import($request->file('file'), $year, $dryRun, $allowedDeptIds);

        if (! $report['ok']) {
            return back()
                ->with('kpi_target_import_errors', $report['errors'])
                ->withErrors(['file' => 'Pemeriksaan format/data gagal. Tidak ada target yang dimasukkan ke database.']);
        }

        $formatLabel = $report['format'] === 'opac_form' ? 'Form OPAC 5.6-1D' : 'Template Target KPI';

        if (! $dryRun) {
            AuditLogger::log(
                'import',
                null,
                sprintf('Import Excel Target KPI %d (%s): %d KPI, %d sel bulan diperbarui.', $year, $formatLabel, $report['total_kpis'], $report['total_cells'])
            );
        }

        $msg = $dryRun
            ? sprintf('Validasi LOLOS (%s, tahun %d): %d KPI (%d target bulanan) siap diimpor. Belum disimpan ke database.', $formatLabel, $year, $report['total_kpis'], $report['total_cells'])
            : sprintf('Import Target KPI %d berhasil (%s): %d KPI (%d target bulanan) diperbarui.', $year, $formatLabel, $report['total_kpis'], $report['total_cells']);

        return redirect()
            ->route('kpi-target.index', [
                'year' => $year,
                'division_id' => $validated['division_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'production_line_id' => $validated['production_line_id'] ?? null,
            ])
            ->with('success', $msg);
    }

    private function buildOpacData(Request $request): array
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

        $opacReport = app(OpacReportService::class)->build($year, $divisionId, $departmentId, $productionLineId);
        $opacByKpiId = collect($opacReport['rows'])->keyBy(fn ($r) => $r['kpi']->id);

        $printDate = now();
        $ytdCutoffMonth = $year < (int) $printDate->year
            ? 12
            : ($year === (int) $printDate->year ? (int) $printDate->month : 0);

        $rows = $kpis->map(function (Kpi $kpi) use ($currPeriods, $targets, $currActuals, $prevActuals, $isCombinedDivision, $rawWeightTotal, $opacByKpiId, $ytdCutoffMonth) {
            $tByP = ($targets->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $aByP = ($currActuals->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $prevList = $prevActuals->get($kpi->id) ?? collect();
            $opacRow = $opacByKpiId->get($kpi->id);

            $months = [];
            $targetVals = [];
            $ytdActualVals = [];
            for ($m = 1; $m <= 12; $m++) {
                $p = $currPeriods->get($m);
                $tVal = $p ? $tByP->get($p->id)?->target_value : null;
                $aVal = $p ? $aByP->get($p->id)?->actual_value : null;
                $opacTarget = $opacRow['months'][$m]['target'] ?? null;
                $opacActual = $opacRow['months'][$m]['actual'] ?? null;
                $opacFromErp = (bool) ($opacRow['months'][$m]['from_erp'] ?? false);
                $targetNum = $opacTarget !== null
                    ? (float) $opacTarget
                    : ($tVal !== null ? (float) $tVal : ($kpi->default_target !== null ? (float) $kpi->default_target : null));
                $actualNum = ($opacFromErp && $opacActual !== null)
                    ? (float) $opacActual
                    : ($aVal !== null ? (float) $aVal : ($opacActual !== null ? (float) $opacActual : null));

                if ($targetNum !== null) {
                    $targetVals[] = $targetNum;
                }
                if ($m <= $ytdCutoffMonth && $actualNum !== null) {
                    $ytdActualVals[] = $actualNum;
                }

                $months[$m] = [
                    'target' => $targetNum,
                    'actual' => $actualNum,
                    'miss' => $this->isMissed($kpi->polarity->value ?? 'max', $targetNum, $actualNum),
                ];
            }

            $prevAvg = $prevList->isNotEmpty()
                ? (float) $prevList->avg('actual_value')
                : ($opacRow['prev_year_val'] ?? null);
            $currYearTarget = count($targetVals)
                ? array_sum($targetVals) / count($targetVals)
                : ($kpi->default_target !== null ? (float) $kpi->default_target : null);
            $currAvgYtd = count($ytdActualVals)
                ? array_sum($ytdActualVals) / count($ytdActualVals)
                : null;
            $currYearMiss = $this->isMissed($kpi->polarity->value ?? 'max', $currYearTarget, $currAvgYtd);
            $effectiveWeight = $isCombinedDivision
                ? round(((float) $kpi->weight / $rawWeightTotal) * 100, 2)
                : (float) $kpi->weight;

            return [
                'kpi' => $kpi,
                'effective_weight' => $effectiveWeight,
                'prev_year_val' => $prevAvg,
                'curr_year_target' => $currYearTarget,
                'curr_year_val' => $currAvgYtd,
                'curr_year_miss' => $currYearMiss,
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
        $mrName = Division::where('code', 'MSQA')->value('head_name') ?: ($mrUser?->name ?? 'DIAN KURNIATA');
        $divHeadUser = $division
            ? User::where('role', Role::DivisionHead)->where('division_id', $division->id)->first()
            : null;
        $deptHeadUser = $department
            ? User::where('role', Role::DepartmentHead)->where('department_id', $department->id)->first()
            : null;

        $divHeadName = filled($division?->head_name)
            ? trim((string) $division->head_name)
            : ($divHeadUser?->name ?? 'Kepala Divisi');

        if ($department) {
            $deptHeadName = filled($department->head_name)
                ? trim((string) $department->head_name)
                : ($deptHeadUser?->name
                    ?? ($productionLine ? ProductionLineSupervisor::getSupervisor($productionLine->code) : null)
                    ?? 'Kepala Departemen');

            $dibuat = ['name' => $deptHeadName, 'title' => 'Kepala Departemen'];
            $diperiksa = ['name' => $divHeadName, 'title' => 'Kepala Divisi'];
        } else {
            $dibuat = ['name' => $divHeadName, 'title' => 'Kepala Divisi'];
            $diperiksa = ['name' => $opacPlan?->diperiksa_name ?: 'I KETUT SUASTAWA', 'title' => 'Plant Manager'];
        }

        return [
            'year' => $year,
            'printDate' => $printDate,
            'ytdCutoffMonth' => $ytdCutoffMonth,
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
            'headerTexts' => OpacPolicyFilter::forScope($opacPlan, $division, $department),
            'signatories' => [
                'diketahui' => ['name' => $director, 'title' => 'Presiden Direktur'],
                'disetujui' => ['name' => $mrName, 'title' => 'MR'],
                'diperiksa' => $diperiksa,
                'dibuat' => $dibuat,
            ],
        ];
    }

    public function exportExcel(Request $request, $year): RedirectResponse
    {
        return back()->with('info', 'Gunakan tombol Print OPAC untuk mencetak atau menyimpan PDF.');
    }

    public function activitiesIndex(Request $request, Kpi $kpi): JsonResponse
    {
        $year = max(2024, min(2035, (int) $request->query('year', (int) date('Y') + 1)));

        $items = KpiActivity::where('kpi_id', $kpi->id)
            ->where('year', $year)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (KpiActivity $a) => $this->formatActivity($a));

        return response()->json([
            'kpi' => [
                'id' => $kpi->id,
                'code' => $kpi->code,
                'name' => $kpi->name,
            ],
            'year' => $year,
            'activities' => $items,
        ]);
    }

    public function activitiesStore(Request $request, Kpi $kpi): JsonResponse
    {
        $user = $request->user();
        $visibleDeptIds = $user?->visibleDepartmentIds();
        abort_unless(
            $user
                && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve'))
                && ($visibleDeptIds === null || in_array($kpi->department_id, $visibleDeptIds, true)),
            403,
            'Anda tidak memiliki izin menambah detail activity pada departemen ini.'
        );

        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'item_activity' => ['required', 'string', 'max:255'],
            'detail_activity' => ['nullable', 'string', 'max:3000'],
            'target_activity' => ['nullable', 'string', 'max:255'],
            'pic' => ['nullable', 'string', 'max:150'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $activity = KpiActivity::create([
            'kpi_id' => $kpi->id,
            'year' => (int) $data['year'],
            'item_activity' => trim($data['item_activity']),
            'detail_activity' => isset($data['detail_activity']) ? trim((string) $data['detail_activity']) : null,
            'target_activity' => isset($data['target_activity']) ? trim((string) $data['target_activity']) : null,
            'pic' => isset($data['pic']) ? trim((string) $data['pic']) : null,
            'due_date' => $data['due_date'] ?: null,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            'created_by' => $user->id,
        ]);

        $count = KpiActivity::where('kpi_id', $kpi->id)->where('year', (int) $data['year'])->count();

        return response()->json([
            'ok' => true,
            'activity' => $this->formatActivity($activity),
            'count' => $count,
        ], 201);
    }

    public function activitiesUpdate(Request $request, KpiActivity $activity): JsonResponse
    {
        $user = $request->user();
        $visibleDeptIds = $user?->visibleDepartmentIds();
        $kpiDeptId = $activity->kpi?->department_id;
        abort_unless(
            $user
                && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve'))
                && ($visibleDeptIds === null || ($kpiDeptId !== null && in_array($kpiDeptId, $visibleDeptIds, true))),
            403,
            'Anda tidak memiliki izin mengubah detail activity pada departemen ini.'
        );

        $data = $request->validate([
            'item_activity' => ['required', 'string', 'max:255'],
            'detail_activity' => ['nullable', 'string', 'max:3000'],
            'target_activity' => ['nullable', 'string', 'max:255'],
            'pic' => ['nullable', 'string', 'max:150'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $activity->update([
            'item_activity' => trim($data['item_activity']),
            'detail_activity' => isset($data['detail_activity']) ? trim((string) $data['detail_activity']) : null,
            'target_activity' => isset($data['target_activity']) ? trim((string) $data['target_activity']) : null,
            'pic' => isset($data['pic']) ? trim((string) $data['pic']) : null,
            'due_date' => $data['due_date'] ?: null,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
        ]);

        $count = KpiActivity::where('kpi_id', $activity->kpi_id)->where('year', $activity->year)->count();

        return response()->json([
            'ok' => true,
            'activity' => $this->formatActivity($activity->fresh()),
            'count' => $count,
        ]);
    }

    public function activitiesDestroy(Request $request, KpiActivity $activity): JsonResponse
    {
        $user = $request->user();
        $visibleDeptIds = $user?->visibleDepartmentIds();
        $kpiDeptId = $activity->kpi?->department_id;
        abort_unless(
            $user
                && ($user->hasPermissionTo('master.manage') || $user->hasPermissionTo('kpi.input') || $user->hasPermissionTo('kpi.approve'))
                && ($visibleDeptIds === null || ($kpiDeptId !== null && in_array($kpiDeptId, $visibleDeptIds, true))),
            403,
            'Anda tidak memiliki izin menghapus detail activity pada departemen ini.'
        );

        $kpiId = $activity->kpi_id;
        $year = $activity->year;
        $activity->delete();

        $count = KpiActivity::where('kpi_id', $kpiId)->where('year', $year)->count();

        return response()->json([
            'ok' => true,
            'count' => $count,
        ]);
    }

    private function formatActivity(KpiActivity $activity): array
    {
        return [
            'id' => $activity->id,
            'kpi_id' => $activity->kpi_id,
            'year' => $activity->year,
            'item_activity' => $activity->item_activity,
            'detail_activity' => $activity->detail_activity ?? '',
            'target_activity' => $activity->target_activity ?? '',
            'pic' => $activity->pic ?? '',
            'due_date' => $activity->due_date?->format('Y-m-d') ?? '',
            'due_date_label' => $activity->due_date?->format('d M Y') ?? '—',
            'notes' => $activity->notes ?? '',
        ];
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
