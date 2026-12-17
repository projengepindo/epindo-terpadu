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

        $lines = array_keys(SolutionAnalysisService::REPORT_LINES);
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $lines, true) ? $lineFilter : null;

        $statusFilter = trim($request->string('status')->toString());
        $statusFilter = in_array($statusFilter, ['pending', 'done', 'skipped'], true) ? $statusFilter : null;

        // Hitung ringkasan item per line pada tanggal terpilih (untuk badge tab per line)
        $allDateItems = SolutionAnalysisItem::with('schedule')
            ->whereDate('test_date', $date->toDateString())
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->get();

        $lineCounts = [];
        foreach ($lines as $lc) {
            $lcItems = $allDateItems->filter(fn ($it) => $it->schedule?->line_code === $lc);
            $lineCounts[$lc] = [
                'total' => $lcItems->count(),
                'done' => $lcItems->where('status', 'done')->count(),
                'fail' => $lcItems->where('verdict', 'fail')->count(),
            ];
        }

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
            'lineTitles' => SolutionAnalysisService::REPORT_LINES,
            'lineCounts' => $lineCounts,
            'allDateTotal' => $allDateItems->count(),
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
            ->get();

        return view('solution-analysis.master', [
            'schedules' => $schedules->groupBy('line_code'),
            'lines' => $lines,
            'lineFilter' => $lineFilter,
            'total' => $schedules->count(),
        ]);
    }

    /**
     * Detail satu check point beserta grafik tren & riwayat item sesuai periode terpilih.
     */
    public function show(Request $request, SolutionAnalysisSchedule $schedule): View
    {
        $validPeriods = ['7d', '30d', 'month', '3m', 'year', 'all', 'custom'];
        $period = strtolower(trim($request->string('period', '')->toString()));
        $hasManualRange = $request->filled('from') || $request->filled('to');

        if ($hasManualRange && ($period === '' || $period === 'custom')) {
            $period = 'custom';
        } elseif (! in_array($period, $validPeriods, true)) {
            $period = 'month';
        }

        $simDate = session('sim_date');
        $today = $simDate ? Carbon::parse($simDate)->startOfDay() : now()->startOfDay();

        // Jika default 'month' tapi bulan berjalan belum punya data sementara bulan lain ada, pakai bulan data terakhir.
        if (! $request->filled('period') && ! $hasManualRange) {
            $hasThisMonth = $schedule->items()
                ->whereBetween('test_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
                ->exists();
            if (! $hasThisMonth) {
                $latestDate = $schedule->items()->max('test_date');
                if ($latestDate) {
                    $today = Carbon::parse((string) $latestDate)->startOfDay();
                }
            }
        }

        $fromDate = null;
        $toDate = null;
        $periodLabel = '';

        switch ($period) {
            case '7d':
                $toDate = $today->copy();
                $fromDate = $today->copy()->subDays(6);
                $periodLabel = '7 Hari Terakhir';
                break;
            case '30d':
                $toDate = $today->copy();
                $fromDate = $today->copy()->subDays(29);
                $periodLabel = '30 Hari Terakhir';
                break;
            case '3m':
                $toDate = $today->copy();
                $fromDate = $today->copy()->subMonths(3)->addDay();
                $periodLabel = '3 Bulan Terakhir';
                break;
            case 'year':
                $fromDate = $today->copy()->startOfYear();
                $toDate = $today->copy()->endOfYear();
                $periodLabel = 'Tahun '.$today->year;
                break;
            case 'all':
                $periodLabel = 'Semua Periode';
                break;
            case 'custom':
                $fromDate = $request->filled('from')
                    ? Carbon::parse($request->string('from')->toString())->startOfDay()
                    : $today->copy()->startOfMonth();
                $toDate = $request->filled('to')
                    ? Carbon::parse($request->string('to')->toString())->startOfDay()
                    : $today->copy()->endOfMonth();
                if ($toDate->lt($fromDate)) {
                    [$fromDate, $toDate] = [$toDate, $fromDate];
                }
                $periodLabel = $fromDate->format('d-m-Y').' s.d. '.$toDate->format('d-m-Y');
                break;
            case 'month':
            default:
                $period = 'month';
                $fromDate = $today->copy()->startOfMonth();
                $toDate = $today->copy()->endOfMonth();
                $periodLabel = $fromDate->format('m/Y');
                break;
        }

        $paramFilter = trim($request->string('parameter', '')->toString());

        $baseQuery = $schedule->items()
            ->when($fromDate && $toDate, fn ($q) => $q->whereBetween('test_date', [$fromDate->toDateString(), $toDate->toDateString()]));

        // Daftar parameter yang ada pada check point ini
        $availableParameters = collect($schedule->standard_parameters ?? [])
            ->pluck('chemical')
            ->filter()
            ->merge((clone $baseQuery)->whereNotNull('parameter')->distinct()->pluck('parameter'))
            ->map(fn ($p) => trim((string) $p))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($paramFilter !== '' && ! in_array($paramFilter, $availableParameters, true)) {
            $paramFilter = '';
        }

        $itemsDesc = (clone $baseQuery)
            ->when($paramFilter !== '', fn ($q) => $q->where('parameter', $paramFilter))
            ->orderByDesc('test_date')
            ->orderByDesc('id')
            ->limit(2000)
            ->get();

        $schedule->setRelation('items', $itemsDesc);

        // Data grafik (urut kronologis naik, khusus item yang memiliki nilai actual_value)
        $chartItems = $itemsDesc
            ->filter(fn (SolutionAnalysisItem $it) => $it->actual_value !== null)
            ->sortBy([
                fn (SolutionAnalysisItem $a, SolutionAnalysisItem $b) => strcmp($a->test_date->format('Y-m-d'), $b->test_date->format('Y-m-d')),
                fn (SolutionAnalysisItem $a, SolutionAnalysisItem $b) => $a->id <=> $b->id,
            ])
            ->values();

        // Peta standar min/max per parameter
        $stdMap = [];
        foreach ((array) ($schedule->standard_parameters ?? []) as $sp) {
            $chem = trim((string) ($sp['chemical'] ?? ''));
            if ($chem !== '') {
                $stdMap[strtolower($chem)] = [
                    'min' => isset($sp['min']) && is_numeric($sp['min']) ? (float) $sp['min'] : null,
                    'max' => isset($sp['max']) && is_numeric($sp['max']) && (float) $sp['max'] > 0 ? (float) $sp['max'] : null,
                    'unit' => trim((string) ($sp['unit'] ?? $schedule->unit ?? '')),
                ];
            }
        }

        // Bentuk label sumbu X & dataset per parameter
        $groupedByParam = $chartItems->groupBy(fn (SolutionAnalysisItem $it) => trim((string) ($it->parameter ?: $schedule->check_point)));
        $xKeys = [];
        foreach ($chartItems as $it) {
            $k = $it->test_date->format('Y-m-d').'|'.($it->shift ?: 'Harian');
            $lbl = $it->test_date->format('d/m/y').($it->shift && $it->shift !== 'Harian' ? ' ('.$it->shift.')' : '');
            $xKeys[$k] = $lbl;
        }
        $xKeyList = array_keys($xKeys);
        $xLabels = array_values($xKeys);

        $palette = ['#4e73df', '#0d9488', '#7c3aed', '#ea580c', '#0284c7'];
        $datasets = [];
        $pIdx = 0;
        foreach ($groupedByParam as $pName => $pItems) {
            $byKey = [];
            foreach ($pItems as $it) {
                $k = $it->test_date->format('Y-m-d').'|'.($it->shift ?: 'Harian');
                $byKey[$k] = $it;
            }
            $dataPoints = [];
            $pointColors = [];
            $metaPoints = [];
            foreach ($xKeyList as $k) {
                $it = $byKey[$k] ?? null;
                if ($it) {
                    $dataPoints[] = round((float) $it->actual_value, 4);
                    $pointColors[] = match ($it->verdict) {
                        'pass' => '#059669',
                        'warning' => '#d97706',
                        'fail' => '#e11d48',
                        default => $palette[$pIdx % count($palette)],
                    };
                    $metaPoints[] = [
                        'date' => $it->test_date->format('d-m-Y'),
                        'shift' => $it->shift ?: 'Harian',
                        'verdict' => $it->verdict ? strtoupper($it->verdict) : '-',
                        'notes' => (string) ($it->notes ?? ''),
                    ];
                } else {
                    $dataPoints[] = null;
                    $pointColors[] = $palette[$pIdx % count($palette)];
                    $metaPoints[] = null;
                }
            }
            $stdInfo = $stdMap[strtolower($pName)] ?? [
                'min' => $schedule->min_value !== null ? (float) $schedule->min_value : null,
                'max' => $schedule->max_value !== null && (float) $schedule->max_value > 0 ? (float) $schedule->max_value : null,
                'unit' => (string) ($schedule->unit ?? ''),
            ];
            $datasets[] = [
                'label' => $pName.($stdInfo['unit'] !== '' ? ' ('.$stdInfo['unit'].')' : ''),
                'parameter' => $pName,
                'color' => $palette[$pIdx % count($palette)],
                'data' => $dataPoints,
                'pointColors' => $pointColors,
                'meta' => $metaPoints,
                'stdMin' => $stdInfo['min'],
                'stdMax' => $stdInfo['max'],
                'unit' => $stdInfo['unit'],
            ];
            $pIdx++;
        }

        // Garis batas standar Min / Max (ditampilkan bila 1 seri atau semua seri punya batas sama)
        $refMin = null;
        $refMax = null;
        if (count($datasets) === 1) {
            $refMin = $datasets[0]['stdMin'];
            $refMax = $datasets[0]['stdMax'];
        } elseif ($paramFilter !== '' && isset($stdMap[strtolower($paramFilter)])) {
            $refMin = $stdMap[strtolower($paramFilter)]['min'];
            $refMax = $stdMap[strtolower($paramFilter)]['max'];
        } elseif (count($datasets) === 0) {
            $refMin = $schedule->min_value !== null ? (float) $schedule->min_value : null;
            $refMax = $schedule->max_value !== null && (float) $schedule->max_value > 0 ? (float) $schedule->max_value : null;
        }

        $measuredVals = $chartItems->pluck('actual_value')->map(fn ($v) => (float) $v)->all();
        $measuredCount = count($measuredVals);
        $passCount = $chartItems->where('verdict', 'pass')->count();
        $warnCount = $chartItems->where('verdict', 'warning')->count();
        $failCount = $chartItems->where('verdict', 'fail')->count();

        $chartStats = [
            'measured' => $measuredCount,
            'avg' => $measuredCount > 0 ? round(array_sum($measuredVals) / $measuredCount, 2) : null,
            'min' => $measuredCount > 0 ? round(min($measuredVals), 2) : null,
            'max' => $measuredCount > 0 ? round(max($measuredVals), 2) : null,
            'pass' => $passCount,
            'warning' => $warnCount,
            'fail' => $failCount,
            'compliance_pct' => $measuredCount > 0 ? round((($passCount + $warnCount) / $measuredCount) * 100, 1) : null,
        ];

        return view('solution-analysis.show', [
            'schedule' => $schedule,
            'period' => $period,
            'periodLabel' => $periodLabel,
            'fromDate' => $fromDate?->format('Y-m-d') ?? '',
            'toDate' => $toDate?->format('Y-m-d') ?? '',
            'paramFilter' => $paramFilter,
            'availableParameters' => $availableParameters,
            'chartStats' => $chartStats,
            'chartPayload' => [
                'labels' => $xLabels,
                'datasets' => $datasets,
                'refMin' => $refMin,
                'refMax' => $refMax,
                'unit' => (string) ($schedule->unit ?? ($datasets[0]['unit'] ?? '')),
            ],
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
     * Sinkronisasi massal seluruh hasil analisa laboratorium & checksheet ERP untuk 1 tahun penuh (atau rentang).
     */
    public function syncYear(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $canSync = $user !== null && in_array($user->role, [
            \App\Enums\Role::SuperAdmin,
            \App\Enums\Role::Management,
            \App\Enums\Role::DivisionHead,
        ], true);
        abort_unless($canSync, 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat menyinkronkan data analisa laboratorium.');

        $validated = $request->validate([
            'year' => 'nullable|integer|min:2020|max:2035',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'line' => 'nullable|string|in:PZ6,PZIR,PN1,PBR,PHC,PEN',
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $line = ! empty($validated['line']) ? strtoupper((string) $validated['line']) : null;

        if (! empty($validated['from']) && ! empty($validated['to'])) {
            $from = Carbon::parse($validated['from'])->startOfDay();
            $to = Carbon::parse($validated['to'])->startOfDay();
            $label = $from->format('d-m-Y').' s.d. '.$to->format('d-m-Y');
            $summary = $this->service->syncRange($from, $to, ['line' => $line, 'sync_standards' => true]);
        } else {
            $year = (int) ($validated['year'] ?? now()->year);
            $label = "Tahun {$year}";
            $summary = $this->service->syncYear($year, ['line' => $line, 'sync_standards' => true]);
        }

        if (! ($summary['erp_available'] ?? false)) {
            return back()->withErrors([
                'sync' => (string) ($summary['error'] ?? 'Koneksi database ERP project_epindo tidak tersedia.'),
            ]);
        }

        $lineSummaryParts = [];
        foreach (($summary['by_line'] ?? []) as $lc => $st) {
            $cnt = (int) ($st['lab_synced'] ?? 0) + (int) ($st['checksheet_synced'] ?? 0);
            if ($cnt > 0 || (int) ($st['lab_read'] ?? 0) > 0) {
                $lineSummaryParts[] = "{$lc}: {$cnt}";
            }
        }
        $lineBreakdown = $lineSummaryParts !== [] ? ' ('.implode(', ', $lineSummaryParts).')' : '';

        return back()->with(
            'success',
            sprintf(
                'Sinkronisasi Hasil Analisa Lab %s selesai: %d hari berdata, %d baris lab ERP dibaca, %d item lab tersinkron, %d checksheet tersinkron%s.',
                $label,
                (int) ($summary['dates_processed'] ?? 0),
                (int) ($summary['lab_read'] ?? 0),
                (int) ($summary['lab_synced'] ?? 0),
                (int) ($summary['checksheet_synced'] ?? 0),
                $lineBreakdown
            )
        );
    }

    /**
     * Simpan hasil pengukuran satu item.
     */
    public function storeResult(Request $request, SolutionAnalysisItem $item): RedirectResponse
    {
        $this->ensureCanInput();
        abort_unless(
            $item->canBeEditedBy(Auth::user()),
            403,
            'Dokumen analisa larutan sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengedit.'
        );

        $validated = $request->validate([
            'actual_value' => 'required|numeric',
            'notes' => 'nullable|string|max:1000',
        ]);

        $this->service->saveResult($item, $validated, Auth::id());

        if (\Illuminate\Support\Facades\Schema::hasColumn('solution_analysis_items', 'document_no') && empty($item->document_no)) {
            $ym = $item->test_date ? $item->test_date->format('Ym') : now()->format('Ym');
            $item->update(['document_no' => sprintf('QA-CHM-%s-%04d', $ym, $item->id)]);
        }

        return back()->with('success', "Hasil {$item->schedule?->check_point} ({$item->schedule?->line_code}) tersimpan.");
    }

    /**
     * Tandai item tidak diuji.
     */
    public function skip(Request $request, SolutionAnalysisItem $item): RedirectResponse
    {
        $this->ensureCanInput();
        abort_unless(
            $item->canBeEditedBy(Auth::user()),
            403,
            'Dokumen analisa larutan sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengubah.'
        );

        $reason = trim($request->string('reason')->toString()) ?: 'Tidak diuji.';

        $this->service->skip($item, $reason);

        return back()->with('success', 'Item ditandai tidak diuji.');
    }

    /**
     * Approval & penguncian dokumen hasil analisa larutan.
     */
    public function approve(SolutionAnalysisItem $item): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $user && ($user->role?->canApprove() || $user->isSuperAdmin()),
            403,
            'Anda tidak berhak menyetujui dokumen analisa larutan.'
        );

        $ym = $item->test_date ? $item->test_date->format('Ym') : now()->format('Ym');
        $docNo = $item->document_no ?: sprintf('QA-CHM-%s-%04d', $ym, $item->id);

        $item->update([
            'document_no' => $docNo,
            'approval_status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'is_locked' => true,
        ]);

        \App\Services\AuditLogger::log('approve', $item, "Menyetujui & mengunci dokumen analisa {$docNo}");

        return back()->with('success', "Dokumen analisa {$docNo} disetujui dan terkunci.");
    }

    /**
     * Buka kunci dokumen analisa larutan (KHUSUS Super Admin).
     */
    public function unlock(SolutionAnalysisItem $item): RedirectResponse
    {
        abort_unless((bool) Auth::user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang berhak membuka kunci dokumen.');

        $item->update([
            'approval_status' => 'draft',
            'is_locked' => false,
        ]);

        \App\Services\AuditLogger::log('update', $item, "Membuka kunci dokumen analisa #{$item->id} oleh Super Admin");

        return back()->with('success', "Kunci dokumen analisa #{$item->id} dibuka oleh Super Admin.");
    }

    /**
     * Pindahkan (reschedule) tanggal jadwal analisa chemical — aturan sama seperti Preventive Maintenance.
     */
    public function reschedule(Request $request, SolutionAnalysisItem $item): RedirectResponse
    {
        $user = Auth::user();
        $canManage = $user !== null && in_array($user->role, [\App\Enums\Role::SuperAdmin, \App\Enums\Role::Management, \App\Enums\Role::DivisionHead], true);
        abort_unless($canManage, 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat memindahkan jadwal analisa.');
        abort_unless($item->canBeEditedBy($user), 403, 'Dokumen analisa sudah disetujui dan terkunci.');

        if ($item->status === 'done' && ! $user->isSuperAdmin()) {
            return back()->withErrors(['to_date' => 'Item analisa yang sudah memiliki hasil tidak dapat dipindahkan.']);
        }

        $validated = $request->validate([
            'to_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $toCarbon = Carbon::parse($validated['to_date'])->startOfDay();
        $toIso = $toCarbon->format('Y-m-d');

        if ($toCarbon->isSunday() || ! app(\App\Services\QaScheduleService::class)->isWorkingDay($toCarbon)) {
            return back()->withErrors(['to_date' => "Tanggal {$toCarbon->format('d-m-Y')} bukan hari kerja (Minggu / libur nasional)."]);
        }

        $conflict = SolutionAnalysisItem::query()
            ->where('id', '!=', $item->id)
            ->where('solution_analysis_schedule_id', $item->solution_analysis_schedule_id)
            ->whereDate('test_date', $toIso)
            ->exists();

        if ($conflict) {
            return back()->withErrors(['to_date' => "Sudah ada jadwal analisa yang sama pada tanggal {$toCarbon->format('d-m-Y')}."]);
        }

        $oldDate = $item->test_date?->format('d-m-Y') ?? '-';
        $reason = trim((string) ($validated['reason'] ?? ''));
        $noteSuffix = "Pindah jadwal {$oldDate} → {$toCarbon->format('d-m-Y')}".($reason !== '' ? " ({$reason})" : '');

        $item->update([
            'test_date' => $toIso,
            'notes' => mb_substr(trim(($item->notes ? $item->notes."\n" : '').$noteSuffix), 0, 1000),
        ]);

        \App\Services\AuditLogger::log('update', $item, "Reschedule analisa #{$item->id}: {$noteSuffix}");

        return back()->with('success', "Jadwal analisa #{$item->id} dipindahkan ke {$toCarbon->format('d-m-Y')}.");
    }

    /**
     * Form cetak Report Analisa Harian (FES-PLB-2-008) dipisah per tab per line.
     */
    public function print(Request $request): View
    {
        $date = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())->startOfDay()
            : now()->startOfDay();

        $lines = array_keys(SolutionAnalysisService::REPORT_LINES);
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $lines, true) ? $lineFilter : null;

        $sheets = $this->service->buildDailyReportSheets($date);

        $activeLine = $lineFilter;
        if ($activeLine === null) {
            foreach ($lines as $lc) {
                if (($sheets[$lc]['stats']['total_items'] ?? 0) > 0) {
                    $activeLine = $lc;
                    break;
                }
            }
        }
        if ($activeLine === null) {
            foreach ($lines as $lc) {
                if (($sheets[$lc]['stats']['tank_count'] ?? 0) > 0) {
                    $activeLine = $lc;
                    break;
                }
            }
        }
        $activeLine ??= $lines[0];

        return view('solution-analysis.print', [
            'sheets' => $sheets,
            'lines' => $lines,
            'activeLine' => $activeLine,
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
