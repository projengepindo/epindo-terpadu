<?php

namespace App\Http\Controllers;

use App\Models\LineChecksheetEntry;
use App\Models\LoadingShift;
use App\Services\AuditTrailService;
use App\Services\LineChecksheetLiveService;
use App\Services\LineWorkspaceService;
use App\Services\MaterialMonitoringService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LineWorkspaceController extends Controller
{
    public function __construct(
        private readonly LineWorkspaceService $workspaceService,
        private readonly AuditTrailService $audit,
        private readonly MaterialMonitoringService $material,
        private readonly LineChecksheetLiveService $liveChecksheet,
    ) {}

    public function show(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', 11)));
        $module = $request->string('module')->toString() ?: 'overview';

        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;

        // Fetch all shifts for the given line and month (for inspection details)
        $shifts = LoadingShift::where('line', $lineCode)
            ->whereYear('shift_date', $year)
            ->whereMonth('shift_date', $month)
            ->with('items')
            ->get();

        // Pass shifts and line code to service for comprehensive data build
        $workspace = $this->workspaceService->build($lineCode, $year, $month, $module, $refDate, $shifts);

        if ($module === 'monitoring-material') {
            $workspace['material'] = $this->material->build($lineCode, $year, $month, $request->only(['q', 'customer', 'sort', 'dir']), $refDate);
        }

        if ($module === 'checksheet') {
            $workspace['live_checksheet'] = $this->liveChecksheet->fetchForLine($lineCode, $year, $month);
            $weekParam = $request->filled('ph_week') ? (int) $request->input('ph_week') : null;
            $chromateParam = (string) $request->input('chromate', 'blue');
            $workspace['ph_sheet'] = $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $weekParam, $chromateParam);
            $workspace['ph_sheets_all'] = [
                'blue' => $chromateParam === 'blue'
                    ? $workspace['ph_sheet']
                    : $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $weekParam, 'blue'),
                'yellow' => $chromateParam === 'yellow'
                    ? $workspace['ph_sheet']
                    : $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $weekParam, 'yellow'),
                'black' => $chromateParam === 'black'
                    ? $workspace['ph_sheet']
                    : $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $weekParam, 'black'),
                'sealer' => $chromateParam === 'sealer'
                    ? $workspace['ph_sheet']
                    : $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $weekParam, 'sealer'),
            ];
        }

        return view('lines.home', [
            'ws' => $workspace,
        ]);
    }

    public function materialTrace(Request $request, string $line, string $part): JsonResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404);

        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', 11)));

        $trace = $this->material->trace($lineCode, $year, $month, $part);
        abort_if(! $trace, 404, 'Part tidak ditemukan pada line ini.');

        return response()->json($trace);
    }

    public function printChromatePh(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;
        $chromate = strtolower((string) $request->input('chromate', 'blue'));

        $keys = $chromate === 'all'
            ? ['blue', 'yellow', 'black', 'sealer']
            : [in_array($chromate, ['blue', 'yellow', 'black', 'sealer'], true) ? $chromate : 'blue'];

        $sheets = [];
        foreach ($keys as $k) {
            $sheets[] = $this->liveChecksheet->buildChromatePhSheet($lineCode, $year, $month, $week, $k);
        }

        return view('lines.print-chromate-ph', [
            'profile' => $profile,
            'sheets' => $sheets,
            'year' => $year,
            'month' => $month,
            'chromate' => $chromate,
        ]);
    }

    public function printDozingPump(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $sheet = $this->liveChecksheet->buildDozingPumpSheet($lineCode, $year, $month);

        return view('lines.print-dozing-pump', [
            'profile' => $profile,
            'sheet' => $sheet,
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function printOvenChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;
        $ovenParam = strtolower((string) $request->input('oven', 'all'));

        $ovenNumbers = $ovenParam === 'all'
            ? [1, 2, 3, 4, 5]
            : [max(1, min(5, (int) $ovenParam ?: 1))];

        $sheets = [];
        foreach ($ovenNumbers as $n) {
            $sheets[] = $this->liveChecksheet->buildOvenSheet($lineCode, $year, $month, $week, $n);
        }

        return view('lines.print-oven', [
            'profile' => $profile,
            'sheets' => $sheets,
            'year' => $year,
            'month' => $month,
            'oven' => $ovenParam,
        ]);
    }

    public function printPretreatmentTempChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;
        $procParam = strtolower((string) $request->input('proc', 'all'));

        $allowed = ['degreasing', 'anodic1', 'cathodic', 'anodic2'];
        $procKeys = $procParam === 'all'
            ? $allowed
            : [in_array($procParam, $allowed, true) ? $procParam : 'degreasing'];

        $sheets = [];
        foreach ($procKeys as $pk) {
            $sheets[] = $this->liveChecksheet->buildPretreatmentTempSheet($lineCode, $year, $month, $week, $pk);
        }

        return view('lines.print-pretreatment-temp', [
            'profile' => $profile,
            'sheets' => $sheets,
            'year' => $year,
            'month' => $month,
            'proc' => $procParam,
        ]);
    }

    public function printPemagnetanChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;

        $sheet = $this->liveChecksheet->buildPemagnetanSheet($lineCode, $year, $month, $week);

        return view('lines.print-pemagnetan', [
            'profile' => $profile,
            'sheet' => $sheet,
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function printWaterRinseChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;

        $sheet = $this->liveChecksheet->buildWaterRinseSheet($lineCode, $year, $month, $week);

        return view('lines.print-water-rinse', [
            'profile' => $profile,
            'sheet' => $sheet,
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function printFilterChromateChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;
        $filterParam = strtolower((string) $request->input('filter', 'all'));

        $colors = $filterParam === 'all'
            ? ['yellow', 'black']
            : [$filterParam === 'black' ? 'black' : 'yellow'];

        $sheets = [];
        foreach ($colors as $c) {
            $sheets[] = $this->liveChecksheet->buildFilterChromateSheet($lineCode, $year, $month, $week, $c);
        }

        return view('lines.print-filter-chromate', [
            'profile' => $profile,
            'sheets' => $sheets,
            'year' => $year,
            'month' => $month,
            'filter' => $filterParam,
        ]);
    }

    public function printFilterPlatingChecksheet(Request $request, string $line): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));
        $week = $request->filled('week') ? (int) $request->input('week') : null;
        $filterParam = strtolower((string) $request->input('filter', 'all'));

        $filterNums = $filterParam === 'all'
            ? [1, 2, 3]
            : [max(1, min(3, (int) $filterParam ?: 1))];

        $sheets = [];
        foreach ($filterNums as $fn) {
            $sheets[] = $this->liveChecksheet->buildFilterPlatingSheet($lineCode, $year, $month, $week, $fn);
        }

        return view('lines.print-filter-plating', [
            'profile' => $profile,
            'sheets' => $sheets,
            'year' => $year,
            'month' => $month,
            'filter' => $filterParam,
        ]);
    }

    public function labChart(Request $request, string $line): JsonResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404);

        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', 12)));
        $prosesId = (int) $request->input('proses_id', 0);
        $chemical = (string) $request->input('chemical', '');

        return response()->json($this->workspaceService->buildLabChemicalChart($lineCode, $year, $month, $prosesId, $chemical));
    }

    public function storeChecksheet(Request $request, string $line): RedirectResponse
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404);

        $validated = $request->validate([
            'check_date' => ['required', 'date'],
            'shift' => ['required', 'string', 'max:20'],
            'category' => ['required', 'in:Temperature,pH,Ampere,Chemical,Jig'],
            'process_name' => ['required', 'string', 'max:120'],
            'parameter_name' => ['required', 'string', 'max:120'],
            'std_min' => ['nullable', 'numeric'],
            'std_max' => ['nullable', 'numeric'],
            'actual_value' => ['required', 'numeric'],
            'unit' => ['nullable', 'string', 'max:25'],
            'notes' => ['nullable', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $min = isset($validated['std_min']) ? (float) $validated['std_min'] : null;
        $max = isset($validated['std_max']) ? (float) $validated['std_max'] : null;
        $act = (float) $validated['actual_value'];

        $isOos = ($min !== null && $act < $min) || ($max !== null && $act > $max);
        $status = $isOos ? 'OOS' : 'OK';

        $path = null;
        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')->store('checksheets/'.strtolower($lineCode), 'public');
        }

        LineChecksheetEntry::create([
            'line' => $lineCode,
            'check_date' => $validated['check_date'],
            'shift' => $validated['shift'],
            'category' => $validated['category'],
            'process_name' => $validated['process_name'],
            'parameter_name' => $validated['parameter_name'],
            'std_min' => $min,
            'std_max' => $max,
            'actual_value' => $act,
            'unit' => $validated['unit'] ?? '',
            'status' => $status,
            'inspector_name' => Auth::user()?->name ?? 'Operator',
            'attachment_path' => $path,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->record("Input Check Sheet {$validated['category']} ({$validated['parameter_name']} = {$act}, {$status}) pada Line {$lineCode}");

        $slug = LineWorkspaceService::LINE_PROFILES[$lineCode]['slug'];

        return redirect()
            ->route('line.home', [
                'line' => $slug,
                'month' => Carbon::parse($validated['check_date'])->month,
                'year' => Carbon::parse($validated['check_date'])->year,
                'module' => 'checksheet',
            ])
            ->with('success', "Check Sheet {$validated['category']} ({$validated['parameter_name']} = {$act} {$validated['unit']}) untuk Line {$lineCode} berhasil disimpan — Status: {$status}.");
    }
}
