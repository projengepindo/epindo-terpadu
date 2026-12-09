<?php

namespace App\Http\Controllers;

use App\Models\LineChecksheetEntry;
use App\Models\LoadingShift;
use App\Services\AuditTrailService;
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
