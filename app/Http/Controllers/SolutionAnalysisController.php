<?php

namespace App\Http\Controllers;

use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Services\SolutionAnalysisService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Modul Jadwal Analisa Larutan Harian (FES-PLB-0-002).
 *
 * - Checklist item harian per line & check point
 * - Generate jadwal otomatis dari master frekuensi (O/OO/OOO/OOOO)
 * - Input hasil, verdict otomatis, dan sinkronisasi ERP project_epindo
 * - Cetak form analisa harian
 */
class SolutionAnalysisController extends Controller
{
    public function __construct(private readonly SolutionAnalysisService $service)
    {
    }

    /**
     * Checklist analisa harian untuk tanggal terpilih.
     */
    public function index(Request $request): View
    {
        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : now()->startOfDay();

        $date = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())->startOfDay()
            : $refDate;

        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $lines, true) ? $lineFilter : null;

        $statusFilter = trim($request->string('status')->toString());
        $statusFilter = in_array($statusFilter, ['pending', 'done', 'skipped'], true) ? $statusFilter : null;

        $query = SolutionAnalysisItem::with('schedule')
            ->whereDate('test_date', $date->toDateString())
            ->whereHas('schedule', function ($q) use ($lineFilter) {
                $q->where('is_active', true);
                if ($lineFilter) {
                    $q->where('line_code', $lineFilter);
                }
            });

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        $items = $query->orderBy('solution_analysis_schedule_id')->orderBy('id')->get();

        $stats = [
            'total' => $items->count(),
            'done' => $items->where('status', 'done')->count(),
            'pending' => $items->where('status', 'pending')->count(),
            'skipped' => $items->where('status', 'skipped')->count(),
            'fail' => $items->where('verdict', 'fail')->count(),
            'warning' => $items->where('verdict', 'warning')->count(),
        ];

        return view('solution-analysis.index', [
            'items' => $items,
            'stats' => $stats,
            'lines' => $lines,
            'date' => $date,
            'lineFilter' => $lineFilter,
            'statusFilter' => $statusFilter,
        ]);
    }

    /**
     * Master jadwal analisa (matriks proses x check point) per line.
     */
    public function master(Request $request): View
    {
        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $lines, true) ? $lineFilter : null;

        $schedules = SolutionAnalysisSchedule::query()
            ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
            ->orderBy('line_code')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with(['items' => function ($q) {
                $q->latest('test_date')->latest('id')->limit(1);
            }])
            ->get();

        return view('solution-analysis.master', [
            'schedules' => $schedules->groupBy('line_code'),
            'lines' => $lines,
            'lineFilter' => $lineFilter,
            'total' => $schedules->count(),
        ]);
    }

    /**
     * Detail satu check point beserta riwayat item.
     */
    public function show(SolutionAnalysisSchedule $schedule): View
    {
        $schedule->load(['items' => function ($q) {
            $q->orderByDesc('test_date')->orderBy('id')->limit(120);
        }]);

        return view('solution-analysis.show', [
            'schedule' => $schedule,
        ]);
    }

    /**
     * Generate item harian (satu tanggal atau rentang).
     */
    public function generate(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'date' => 'required|date',
            'to' => 'nullable|date|after_or_equal:date',
        ]);

        $from = Carbon::parse($validated['date']);

        if (! empty($validated['to'])) {
            $count = $this->service->generateRange($from, Carbon::parse($validated['to']));
            $message = "Jadwal analisa {$from->format('d-m-Y')} s.d. ".Carbon::parse($validated['to'])->format('d-m-Y')." dibuat: {$count} item.";
        } else {
            $count = $this->service->generateDaily($from);
            $message = "Jadwal analisa {$from->format('d-m-Y')} dibuat: {$count} item.";
        }

        return back()->with('success', $message);
    }

    /**
     * Sinkronisasi hasil dari tabel ERP project_epindo.
     */
    public function sync(Request $request): RedirectResponse
    {
        $this->ensureCanManage();

        $validated = $request->validate([
            'date' => 'required|date',
        ]);

        $date = Carbon::parse($validated['date']);

        $generated = $this->service->generateDaily($date);
        $result = $this->service->syncAll($date);

        $synced = (int) ($result['lab']['synced'] ?? 0) + (int) ($result['checksheet']['synced'] ?? 0);
        $read = (int) ($result['lab']['read'] ?? 0) + (int) ($result['checksheet']['read'] ?? 0);
        $failed = (int) ($result['lab']['failed'] ?? 0) + (int) ($result['checksheet']['failed'] ?? 0);

        return back()->with(
            'success',
            "Sinkronisasi ERP {$date->format('d-m-Y')}: {$read} baris dibaca, {$synced} item diperbarui, {$failed} sumber gagal. Generate: {$generated} item baru."
        );
    }

    /**
     * Simpan hasil pengukuran satu item.
     */
    public function storeResult(Request $request, SolutionAnalysisItem $item): RedirectResponse
    {
        $this->ensureCanInput();

        $validated = $request->validate([
            'actual_value' => 'required|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);

        $this->service->saveResult($item, $validated, Auth::id());

        return back()->with('success', "Hasil {$item->schedule?->check_point} ({$item->schedule?->line_code}) tersimpan.");
    }

    /**
     * Tandai item tidak diuji.
     */
    public function skip(Request $request, SolutionAnalysisItem $item): RedirectResponse
    {
        $this->ensureCanInput();

        $reason = trim($request->string('reason')->toString()) ?: 'Tidak diuji.';

        $this->service->skip($item, $reason);

        return back()->with('success', 'Item ditandai tidak diuji.');
    }

    /**
     * Form cetak analisa harian (A4).
     */
    public function print(Request $request): View
    {
        $date = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())->startOfDay()
            : now()->startOfDay();

        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $lines, true) ? $lineFilter : null;

        $schedules = SolutionAnalysisSchedule::query()
            ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
            ->where('is_active', true)
            ->with(['items' => fn ($q) => $q->whereDate('test_date', $date->toDateString())->orderBy('id')])
            ->orderBy('line_code')
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (SolutionAnalysisSchedule $schedule) => $schedule->items->isNotEmpty());

        return view('solution-analysis.print', [
            'schedules' => $schedules,
            'date' => $date,
            'lineFilter' => $lineFilter,
        ]);
    }

    private function ensureCanManage(): void
    {
        abort_unless((bool) (Auth::user()?->role?->canManageMaster()), 403);
    }

    private function ensureCanInput(): void
    {
        $role = Auth::user()?->role;

        abort_unless((bool) ($role?->canInput() || $role?->canManageMaster()), 403);
    }
}
