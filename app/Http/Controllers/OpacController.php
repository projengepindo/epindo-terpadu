<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\ProductionLine;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\OeeCalculatorService;
use App\Services\OpacExportService;
use App\Services\OpacReportService;
use App\Support\OpacPolicyFilter;
use Database\Seeders\OpacSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpacController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly OeeCalculatorService $oeeService,
        private readonly OpacExportService $exportService,
        private readonly OpacReportService $reportService,
    ) {}

    public function index(Request $request): View
    {
        if (OpacPlan::count() === 0 && ! app()->isProduction()) {
            app(OpacSeeder::class)->run();
        }

        $years = OpacPlan::orderByDesc('year')->pluck('year');
        $selectedYear = max(2024, min(2035, (int) $request->query('year', $years->first() ?? 2026)));

        $plan = OpacPlan::with('items')->where('year', $selectedYear)->first()
            ?? OpacPlan::with('items')->orderByDesc('year')->firstOrFail();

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

        if (! $divisionId && ! $departmentId && ! $productionLineId) {
            $user = $request->user();
            if ($user?->department_id) {
                $departmentId = (int) $user->department_id;
            } elseif ($user?->division_id) {
                $divisionId = (int) $user->division_id;
            } else {
                $divisionId = $divisions->firstWhere('code', 'PROD')?->id ?? $divisions->first()?->id;
            }
        }

        if ($departmentId && ! $divisionId) {
            $divisionId = $departments->firstWhere('id', $departmentId)?->division_id;
        }

        $division = $divisionId ? $divisions->firstWhere('id', $divisionId) : null;
        $department = $departmentId ? $departments->firstWhere('id', $departmentId) : null;
        $productionLine = $productionLineId ? $productionLines->firstWhere('id', $productionLineId) : null;

        $scopeLabel = $productionLine
            ? "{$productionLine->name} (".($division?->name ?? 'Divisi Produksi').')'
            : ($department
                ? "{$department->name} ({$division?->name})"
                : ($division ? $division->name : 'Seluruh Perusahaan'));

        $selectedUnitKey = $productionLineId && $departmentId
            ? "line:{$departmentId}:{$productionLineId}"
            : ($departmentId ? "dept:{$departmentId}" : '');

        $report = $this->reportService->build($selectedYear, $divisionId, $departmentId, $productionLineId);
        $oee = $this->oeeService->calculate($selectedYear);

        $director = User::where('role', Role::Management)->first()?->name ?? $plan->diketahui_name;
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
            : ($divHeadUser?->name ?? $plan->dibuat_name ?? 'Kepala Divisi');

        // OPAC Departemen: Dibuat Kepala Departemen, Diperiksa Kepala Divisi, Disetujui MR, Diketahui Presiden Direktur
        // OPAC Divisi: Dibuat Kepala Divisi, Diperiksa Plant Manager, Disetujui MR, Diketahui Presiden Direktur
        if ($department) {
            $deptHeadName = filled($department->head_name)
                ? trim((string) $department->head_name)
                : ($deptHeadUser?->name ?? 'Kepala Departemen');

            $dibuat = ['name' => $deptHeadName, 'title' => 'Kepala Departemen'];
            $diperiksa = ['name' => $divHeadName, 'title' => 'Kepala Divisi'];
        } else {
            $dibuat = ['name' => $divHeadName, 'title' => 'Kepala Divisi'];
            $diperiksa = ['name' => $plan->diperiksa_name ?: 'I KETUT SUASTAWA', 'title' => 'Plant Manager'];
        }

        return view('opac.index', [
            'plan' => $plan,
            'years' => $years->merge([2025, 2026, 2027])->unique()->sortDesc()->values(),
            'selectedYear' => $selectedYear,
            'divisions' => $divisions,
            'departments' => $departments,
            'productionLines' => $productionLines,
            'selectedDivisionId' => $divisionId,
            'selectedDepartmentId' => $departmentId,
            'selectedLineId' => $productionLineId,
            'selectedUnitKey' => $selectedUnitKey,
            'scopeLabel' => $scopeLabel,
            'report' => $report,
            'signatories' => [
                'diketahui' => ['name' => $director, 'title' => 'Presiden Direktur'],
                'disetujui' => ['name' => $mrName, 'title' => 'MR'],
                'diperiksa' => $diperiksa,
                'dibuat' => $dibuat,
            ],
            'oee' => $oee,
            'headerTexts' => OpacPolicyFilter::forScope($plan, $division, $department),
            'canEdit' => $this->canEditOpac($request),
        ]);
    }

    public function saveActuals(Request $request): RedirectResponse
    {
        abort_unless($this->canEditOpac($request), 403, 'Anda tidak memiliki hak akses untuk menginput pencapaian OPAC.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'data_source' => ['nullable', 'in:erp,manual'],
            'division_id' => ['nullable', 'integer', 'exists:divisions,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'production_line_id' => ['nullable', 'integer', 'exists:production_lines,id'],
            'weights' => ['sometimes', 'array'],
            'weights.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'actuals' => ['required', 'array'],
            'actuals.*' => ['array'],
            'actuals.*.*' => ['nullable', 'numeric'],
        ]);

        $year = (int) $validated['year'];
        $userId = $request->user()?->id;
        // Prioritas ERP: sumber default 'erp' kecuali user memilih manual.
        $user = $request->user();
        $visibleDeptIds = $user->visibleDepartmentIds();
        $canManageWeights = (bool) ($user->role?->canManageMaster() ?? false);
        $canAutoApprove = (bool) ($user->role?->canApprove() ?? false);
        $source = ($validated['data_source'] ?? 'erp') === 'manual' ? 'manual' : 'erp';
        $saved = 0;
        $weightsUpdated = 0;

        DB::transaction(function () use ($validated, $year, $user, $userId, $visibleDeptIds, $canManageWeights, $canAutoApprove, $source, &$saved, &$weightsUpdated) {
            if ($canManageWeights) {
                $weightKpis = Kpi::whereIn('id', array_keys($validated['weights'] ?? []))->get()->keyBy('id');
                foreach (($validated['weights'] ?? []) as $kpiId => $wVal) {
                    if ($wVal === null || $wVal === '') {
                        continue;
                    }
                    $kpi = $weightKpis->get((int) $kpiId);
                    if (! $kpi) {
                        continue;
                    }
                    $newW = round((float) $wVal, 2);
                    if ((float) $kpi->weight !== $newW) {
                        $kpi->update(['weight' => $newW]);
                        $weightsUpdated++;
                    }
                }
            }

            $periods = [];
            for ($m = 1; $m <= 12; $m++) {
                $periods[$m] = KpiPeriod::forDate($year, $m);
            }

            $persistCell = function (Kpi $kpi, int $m, float $val, string $src, string $note) use ($periods, $user, $userId, $canAutoApprove, &$saved): void {
                $period = $periods[$m];
                if (! $period->allowsInput()) {
                    return;
                }
                $existing = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $period->id)->first();
                if ($existing && $existing->status === \App\Enums\ActualStatus::Approved && ! $user->isSuperAdmin()) {
                    return;
                }
                KpiActual::updateOrCreate(
                    ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                    [
                        'actual_value' => $val,
                        'source' => $src,
                        'status' => $canAutoApprove ? \App\Enums\ActualStatus::Approved : \App\Enums\ActualStatus::Submitted,
                        'submitted_by' => $userId,
                        'submitted_at' => now(),
                        'reviewed_by' => $canAutoApprove ? $userId : null,
                        'reviewed_at' => $canAutoApprove ? now() : null,
                        'note' => $note,
                    ]
                );
                $saved++;
            };

            if ($source === 'erp') {
                // Tarik nilai ERP untuk seluruh KPI dalam scope terpilih;
                // sel tanpa data ERP diisi dari angka manual yang diketik.
                $report = $this->reportService->build(
                    $year,
                    $validated['division_id'] ?? null,
                    $validated['department_id'] ?? null,
                    $validated['production_line_id'] ?? null,
                );

                foreach ($report['rows'] as $row) {
                    $kpi = $row['kpi'];
                    if ($visibleDeptIds !== null && ! in_array($kpi->department_id, $visibleDeptIds, true)) {
                        continue;
                    }
                    $posted = $validated['actuals'][$kpi->id] ?? [];

                    foreach ($row['months'] as $m => $cell) {
                        $erpVal = $cell['erp_actual'] ?? null;

                        if ($erpVal !== null) {
                            $persistCell($kpi, (int) $m, (float) $erpVal, 'erp', 'Sinkron ERP OPAC');

                            continue;
                        }

                        $raw = $posted[(string) $m] ?? null;
                        if ($raw === null || $raw === '') {
                            continue;
                        }
                        $persistCell($kpi, (int) $m, (float) str_replace(',', '.', (string) $raw), 'manual', 'Input kontrol OPAC');
                    }
                }
            } else {
                $manualKpis = Kpi::whereIn('id', array_keys($validated['actuals'] ?? []))->get()->keyBy('id');
                foreach (($validated['actuals'] ?? []) as $kpiId => $monthsData) {
                    $kpi = $manualKpis->get((int) $kpiId);
                    if (! $kpi) {
                        continue;
                    }
                    if ($visibleDeptIds !== null && ! in_array($kpi->department_id, $visibleDeptIds, true)) {
                        abort(403, 'Anda tidak berhak mengubah realisasi KPI departemen lain.');
                    }
                    foreach ($monthsData as $month => $val) {
                        $m = (int) $month;
                        if ($m < 1 || $m > 12 || $val === null || $val === '') {
                            continue;
                        }
                        $persistCell($kpi, $m, (float) $val, 'manual', 'Input kontrol OPAC');
                    }
                }
            }
        });

        $labelSource = $source === 'erp' ? 'ERP (prioritas)' : 'Manual';
        $this->audit->record("Simpan kontrol OPAC {$year} sumber {$labelSource} ({$saved} sel aktual, {$weightsUpdated} bobot)");

        return back()->with('success', "Data OPAC tahun {$year} tersimpan via {$labelSource} ({$weightsUpdated} bobot, {$saved} sel diperbarui).");
    }

    public function downloadTemplate(Request $request): StreamedResponse
    {
        $year = max(2024, min(2035, (int) $request->query('year', 2026)));
        $divisionId = $request->filled('division_id') ? (int) $request->query('division_id') : null;
        $departmentId = $request->filled('department_id') ? (int) $request->query('department_id') : null;
        $productionLineId = $request->filled('production_line_id') ? (int) $request->query('production_line_id') : null;

        $report = $this->reportService->build($year, $divisionId, $departmentId, $productionLineId);

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_merge(['kode_kpi', 'nama_kpi', 'satuan', 'sumber'], range(1, 12)));
            foreach ($report['rows'] as $row) {
                $k = $row['kpi'];
                $vals = [];
                for ($m = 1; $m <= 12; $m++) {
                    $vals[] = $row['months'][$m]['actual'] ?? '';
                }
                fputcsv($out, array_merge([$k->code, $k->name, $k->unit, $row['source_label']], $vals));
            }
            fclose($out);
        }, "template-opac-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function uploadActuals(Request $request): RedirectResponse
    {
        abort_unless($this->canEditOpac($request), 403, 'Anda tidak memiliki hak akses untuk mengupload data OPAC.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $year = (int) $validated['year'];
        $userId = $request->user()?->id;
        $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines || count($lines) < 2) {
            return back()->with('error', 'File CSV kosong atau tidak memiliki baris data.');
        }

        $delim = str_contains($lines[0], ';') ? ';' : ',';
        $headers = array_map('trim', str_getcsv(array_shift($lines), $delim));
        $monthCols = [];
        foreach ($headers as $idx => $h) {
            $num = (int) preg_replace('/\D+/', '', $h);
            if ($num >= 1 && $num <= 12) {
                $monthCols[$idx] = $num;
            }
        }

        $user = $request->user();
        $visibleDeptIds = $user->visibleDepartmentIds();
        $canAutoApprove = (bool) ($user->role?->canApprove() ?? false);
        $kpisByCode = Kpi::query()
            ->when($visibleDeptIds !== null, fn ($q) => $q->whereIn('department_id', $visibleDeptIds))
            ->get()
            ->keyBy(fn ($k) => strtoupper($k->code));
        $updated = 0;

        DB::transaction(function () use ($lines, $delim, $monthCols, $kpisByCode, $year, $user, $userId, $canAutoApprove, &$updated) {
            $periods = [];
            for ($m = 1; $m <= 12; $m++) {
                $periods[$m] = KpiPeriod::forDate($year, $m);
            }

            foreach ($lines as $line) {
                $cols = str_getcsv($line, $delim);
                $code = strtoupper(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''))));
                $kpi = $kpisByCode->get($code);
                if (! $kpi) {
                    continue;
                }

                foreach ($monthCols as $colIdx => $m) {
                    if (! $periods[$m]->allowsInput()) {
                        continue;
                    }
                    $raw = trim((string) ($cols[$colIdx] ?? ''));
                    if ($raw === '' || ! is_numeric(str_replace(',', '.', $raw))) {
                        continue;
                    }
                    $existing = KpiActual::where('kpi_id', $kpi->id)->where('kpi_period_id', $periods[$m]->id)->first();
                    if ($existing && $existing->status === \App\Enums\ActualStatus::Approved && ! $user->isSuperAdmin()) {
                        continue;
                    }
                    $num = (float) str_replace(',', '.', $raw);
                    KpiActual::updateOrCreate(
                        ['kpi_id' => $kpi->id, 'kpi_period_id' => $periods[$m]->id],
                        [
                            'actual_value' => $num,
                            'source' => 'upload',
                            'status' => $canAutoApprove ? \App\Enums\ActualStatus::Approved : \App\Enums\ActualStatus::Submitted,
                            'submitted_by' => $userId,
                            'submitted_at' => now(),
                            'reviewed_by' => $canAutoApprove ? $userId : null,
                            'reviewed_at' => $canAutoApprove ? now() : null,
                            'note' => 'Upload CSV OPAC',
                        ]
                    );
                    $updated++;
                }
            }
        });

        $this->audit->record("Upload CSV pencapaian OPAC {$year} ({$updated} sel)");

        return back()->with('success', "Upload data OPAC tahun {$year} berhasil ({$updated} sel pencapaian diperbarui).");
    }

    public function updatePlan(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        $user = $request->user();
        $canEditHeader = $user && (
            in_array($user->role, [\App\Enums\Role::SuperAdmin, \App\Enums\Role::Management, \App\Enums\Role::DivisionHead], true)
            || ($user->role !== \App\Enums\Role::Viewer && $user->levelValue() >= 3)
        );
        abort_unless($canEditHeader, 403, 'Hanya Manajemen, Kepala Divisi, atau Admin yang dapat mengubah header/policy OPAC.');

        $validated = $request->validate([
            'revision' => ['required', 'string', 'max:20'],
            'period_label' => ['required', 'string', 'max:120'],
            'division' => ['required', 'string', 'max:100'],
            'page_label' => ['required', 'string', 'max:20'],
            'vision' => ['required', 'string', 'max:255'],
            'diketahui_name' => ['required', 'string', 'max:120'],
            'diketahui_title' => ['required', 'string', 'max:120'],
            'disetujui_name' => ['required', 'string', 'max:120'],
            'disetujui_title' => ['required', 'string', 'max:120'],
            'diperiksa_name' => ['required', 'string', 'max:120'],
            'diperiksa_title' => ['required', 'string', 'max:120'],
            'dibuat_name' => ['required', 'string', 'max:120'],
            'dibuat_title' => ['required', 'string', 'max:120'],
            'policy_text' => ['nullable', 'string'],
            'current_condition_text' => ['nullable', 'string'],
            'challenge_text' => ['nullable', 'string'],
            'planned_hours_per_month' => ['required', 'numeric', 'min:1', 'max:744'],
        ]);

        $opacPlan->update($validated);
        $this->audit->record("Memperbarui Header, Policy & Parameter OEE OPAC {$opacPlan->year} (Rev. {$opacPlan->revision})");

        return back()->with('success', "Header & Policy OPAC {$opacPlan->year} berhasil diperbarui.");
    }

    public function updateItem(Request $request, OpacPlan $opacPlan, OpacItem $opacItem): RedirectResponse
    {
        abort_unless($this->canEditOpac($request), 403, 'Anda tidak memiliki hak akses untuk mengubah data OPAC.');
        abort_unless($opacItem->opac_plan_id === $opacPlan->id, 404);

        $validated = $request->validate([
            'prev_year_achievement' => ['nullable', 'numeric'],
            'target_year_achievement' => ['nullable', 'numeric'],
            'target_year_extra' => ['nullable', 'numeric'],
            'sub_note' => ['nullable', 'string', 'max:1000'],
            'targets' => ['nullable', 'array'],
            'actuals' => ['nullable', 'array'],
        ]);

        $targets = [];
        $actuals = [];
        for ($m = 1; $m <= 12; $m++) {
            $k = (string) $m;
            $tVal = $validated['targets'][$k] ?? null;
            $aVal = $validated['actuals'][$k] ?? null;
            $targets[$k] = ($tVal === null || $tVal === '') ? null : (float) str_replace(',', '.', (string) $tVal);
            $actuals[$k] = ($aVal === null || $aVal === '') ? null : (float) str_replace(',', '.', (string) $aVal);
        }

        $opacItem->update([
            'prev_year_achievement' => $validated['prev_year_achievement'],
            'target_year_achievement' => $validated['target_year_achievement'],
            'target_year_extra' => $validated['target_year_extra'] ?? $opacItem->target_year_extra,
            'sub_note' => $validated['sub_note'] ?? $opacItem->sub_note,
            'monthly_targets' => $targets,
            'monthly_actuals' => $actuals,
        ]);

        $this->audit->record("Update OPAC {$opacPlan->year} — Baris: {$opacItem->theme}");

        return back()->with('success', "Data OPAC '{$opacItem->theme}' berhasil diupdate (OEE Dashboard otomatis tersinkron).");
    }

    public function bulkUpdateActuals(Request $request, OpacPlan $opacPlan): RedirectResponse
    {
        abort_unless($this->canEditOpac($request), 403, 'Anda tidak memiliki hak akses untuk mengubah data OPAC.');

        $validated = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'targets' => ['nullable', 'array'],
            'actuals' => ['nullable', 'array'],
        ]);

        $monthKey = (string) $validated['month'];

        DB::transaction(function () use ($opacPlan, $validated, $monthKey) {
            foreach ($opacPlan->items as $item) {
                $changed = false;
                $tArr = $item->monthly_targets ?? [];
                $aArr = $item->monthly_actuals ?? [];

                if (array_key_exists($item->id, $validated['targets'] ?? [])) {
                    $raw = $validated['targets'][$item->id];
                    $tArr[$monthKey] = ($raw === null || $raw === '') ? null : (float) str_replace(',', '.', (string) $raw);
                    $changed = true;
                }
                if (array_key_exists($item->id, $validated['actuals'] ?? [])) {
                    $raw = $validated['actuals'][$item->id];
                    $aArr[$monthKey] = ($raw === null || $raw === '') ? null : (float) str_replace(',', '.', (string) $raw);
                    $changed = true;
                }

                if ($changed) {
                    $item->update([
                        'monthly_targets' => $tArr,
                        'monthly_actuals' => $aArr,
                    ]);
                }
            }

            $this->audit->record("Update massal OPAC {$opacPlan->year} Bulan ke-{$monthKey}");
        });

        return back()->with('success', "Update OPAC Bulan ke-{$monthKey} berhasil disimpan dan disinkronkan ke OEE Dashboard.");
    }

    public function downloadPdf(OpacPlan $opacPlan): Response
    {
        return $this->exportService->downloadPdf($opacPlan);
    }

    public function exportExcel(OpacPlan $opacPlan): StreamedResponse
    {
        return $this->exportService->downloadExcel($opacPlan);
    }

    private function canEditOpac(Request $request): bool
    {
        $user = $request->user();
        if (! $user || ! $user->is_active || $user->role === \App\Enums\Role::Viewer) {
            return false;
        }

        return ($user->role?->canManageMaster() ?? false)
            || ($user->role?->canApprove() ?? false)
            || $user->levelValue() >= 2;
    }
}
