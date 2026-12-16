<?php

namespace App\Http\Controllers;

use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaProgramLine;
use App\Models\QaTestResult;
use App\Models\QaTestSchedule;
use App\Services\QaScheduleService;
use App\Services\QaVerdictService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Modul Penjadwalan & Eksekusi Uji QA (SST, CASS, Thickness, Kalibrasi).
 *
 * Menyediakan:
 *  - Daftar jadwal uji per line, program, dan status
 *  - Generate jadwal otomatis (SST harian, Thickness harian, CASS bulanan)
 *  - Eksekusi uji dan pencatatan hasil (verdict, rust, mikron)
 */
class QaScheduleController extends Controller
{
    /**
     * @var \App\Services\QaScheduleService
     */
    protected $scheduleService;

    /**
     * @var \App\Services\QaVerdictService
     */
    protected $verdictService;

    public function __construct(QaScheduleService $scheduleService, QaVerdictService $verdictService)
    {
        $this->scheduleService = $scheduleService;
        $this->verdictService = $verdictService;
    }

    /**
     * Daftar jadwal uji QA dengan filter line, program, status, dan rentang tanggal.
     */
    public function index(Request $request): View
    {
        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : now()->startOfDay();

        $from = $request->filled('from')
            ? Carbon::parse($request->string('from')->toString())->startOfDay()
            : $refDate->copy()->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->string('to')->toString())->endOfDay()
            : $refDate->copy()->endOfMonth();

        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $programFilter = trim($request->string('program')->toString());
        $statusFilter = trim($request->string('status')->toString());

        $validLines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        if ($lineFilter !== '' && ! in_array($lineFilter, $validLines, true)) {
            $lineFilter = null;
        } else {
            $lineFilter = $lineFilter !== '' ? $lineFilter : null;
        }

        $validPrograms = ['sst', 'cass', 'thickness', 'kalibrasi_internal', 'kalibrasi_eksternal'];
        $programFilter = $programFilter !== '' && in_array($programFilter, $validPrograms, true)
            ? $programFilter
            : null;

        $validStatuses = ['scheduled', 'done', 'skipped'];
        $statusFilter = $statusFilter !== '' && in_array($statusFilter, $validStatuses, true)
            ? $statusFilter
            : null;

        $query = QaTestSchedule::with(['program', 'colorGroup', 'result'])
            ->whereBetween('test_date', [$from, $to]);

        if ($lineFilter) {
            $query->where('line_code', $lineFilter);
        }
        if ($programFilter) {
            $query->whereHas('program', function ($q) use ($programFilter) {
                $q->where('code', $programFilter);
            });
        }
        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        $schedules = $query->orderBy('test_date')->orderBy('line_code')->get();

        // Statistik ringkasan.
        $stats = [
            'total' => $schedules->count(),
            'scheduled' => $schedules->where('status', 'scheduled')->count(),
            'done' => $schedules->where('status', 'done')->count(),
            'skipped' => $schedules->where('status', 'skipped')->count(),
            'overdue' => $schedules->where('status', 'scheduled')
                ->where('due_date', '<', today())
                ->count(),
        ];

        $programs = QaProgram::where('is_active', true)->ordered()->get();
        $lines = $validLines;

        return view('qa-schedule.index', [
            'schedules' => $schedules,
            'stats' => $stats,
            'programs' => $programs,
            'lines' => $lines,
            'colorGroups' => QaColorGroup::where('is_active', true)->ordered()->get(),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'lineFilter' => $lineFilter,
            'programFilter' => $programFilter,
            'statusFilter' => $statusFilter,
            'refDate' => $refDate,
        ]);
    }

    /**
     * Detail satu jadwal uji beserta hasilnya (jika sudah dieksekusi).
     */
    public function show(QaTestSchedule $schedule): View
    {
        $schedule->load(['program', 'colorGroup', 'result', 'executedBy']);

        return view('qa-schedule.show', [
            'schedule' => $schedule,
            'result' => $schedule->result,
        ]);
    }

    /**
     * Generate jadwal uji untuk tanggal tertentu (SST + Thickness harian,
     * atau CASS bulanan).
     */
    public function generate(Request $request): RedirectResponse
    {
        $date = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())
            : today();

        $generateCass = $request->boolean('cass', false);
        $cassMonth = $request->filled('cass_month')
            ? Carbon::parse($request->string('cass_month')->toString())
            : now();

        if ($generateCass) {
            $count = $this->scheduleService->generateCassMonthly(
                (int) $cassMonth->year,
                (int) $cassMonth->month
            );

            return back()->with('success', "Jadwal CASS {$cassMonth->format('Y-m')} berhasil di-generate: {$count} schedule.");
        }

        $result = $this->scheduleService->generateDailySchedules($date);

        return back()->with('success', "Jadwal harian {$date->format('Y-m-d')} berhasil di-generate: SST {$result['sst']}, Thickness {$result['thickness']}.");
    }

    /**
     * Tandai jadwal uji selesai dieksekusi.
     */
    public function execute(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        $request->validate([
            'executed_at' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $schedule->update([
            'status' => 'done',
            'executed_at' => Carbon::parse($request->string('executed_at')->toString()),
            'executed_by' => Auth::id(),
            'notes' => trim($request->string('notes')->toString()),
        ]);

        return back()->with('success', "Jadwal uji {$schedule->id} ditandai selesai.");
    }

    /**
     * Catat hasil uji (verdict, rust, mikron) untuk jadwal yang sudah dieksekusi.
     * Verdict dihitung otomatis oleh QaVerdictService berdasarkan aturan final.
     */
    public function storeResult(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        $request->validate([
            'white_rust_before' => 'nullable|boolean',
            'red_rust_before' => 'nullable|boolean',
            'actual_hours' => 'nullable|integer|min:0',
            'measured_mikron' => 'nullable|numeric|min:0',
            'min_required_mikron' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $input = [
            'white_rust_before' => $request->boolean('white_rust_before', false),
            'red_rust_before' => $request->boolean('red_rust_before', false),
            'actual_hours' => $request->integer('actual_hours'),
            'measured_mikron' => $request->filled('measured_mikron')
                ? (float) $request->input('measured_mikron')
                : null,
            'min_required_mikron' => $request->filled('min_required_mikron')
                ? (float) $request->input('min_required_mikron')
                : null,
            'notes' => trim($request->string('notes')->toString()),
        ];

        // Hitung verdict otomatis.
        $verdictResult = $this->verdictService->computeAndSave($schedule, $input, true);

        return back()->with('success', "Hasil uji untuk jadwal {$schedule->id} telah dicatat (verdict: " . strtoupper($verdictResult['verdict']) . ").");
    }

    /**
     * Cetak laporan SST dalam format print (mirip form fisik SST Report).
     */
    public function printSst(QaTestSchedule $schedule): View
    {
        $schedule->load(['program', 'colorGroup', 'result', 'executedBy']);

        return view('qa-schedule.print-sst', [
            'schedule' => $schedule,
            'result' => $schedule->result,
        ]);
    }

    /**
     * Lewati (skip) jadwal uji yang tidak akan dieksekusi.
     */
    public function skip(QaTestSchedule $schedule): RedirectResponse
    {
        $schedule->update(['status' => 'skipped']);

        return back()->with('success', "Jadwal uji {$schedule->id} dilewati.");
    }
}
