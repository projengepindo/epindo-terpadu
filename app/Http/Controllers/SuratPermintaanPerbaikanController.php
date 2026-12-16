<?php

namespace App\Http\Controllers;

use App\Enums\RepairStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\MaintenancePmExecution;
use App\Models\RepairOrder;
use App\Models\RepairOrderPhoto;
use App\Services\AuditTrailService;
use App\Services\ExcelExportService;
use App\Services\ImageStorageService;
use App\Services\IsoPdfService;
use App\Services\OeeCalculatorService;
use App\Services\SlaCalculatorService;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuratPermintaanPerbaikanController extends Controller
{
    public function __construct(
        private readonly SlaCalculatorService $slaService,
        private readonly AuditTrailService $audit,
        private readonly ImageStorageService $imageService,
        private readonly OeeCalculatorService $oeeService,
    ) {}

    public function index(Request $request): View
    {
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $baseQuery = RepairOrder::with(['jobs', 'reschedules', 'photos', 'spareparts', 'workers'])
            ->latest('tanggal_request')
            ->latest('id');

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $baseQuery->whereDate('tanggal_request', '>=', $dateFrom);
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $baseQuery->whereDate('tanggal_request', '<=', $dateTo);
        }

        $allOrders = $baseQuery->get();
        $metrics = $this->slaService->buildDashboardMetrics($allOrders);
        $today = $metrics['today'];

        $search = trim((string) $request->query('q', ''));
        $filterLine = (string) $request->query('line', 'ALL');
        $filterStatus = (string) $request->query('status', 'ALL');
        $filterSla = (string) $request->query('sla', 'ALL');

        $filtered = $metrics['evaluated']->filter(function ($item) use ($search, $filterLine, $filterStatus, $filterSla) {
            /** @var RepairOrder $order */
            $order = $item['order'];
            $sla = $item['sla'];

            if ($filterLine !== 'ALL' && strtoupper($order->dari_line) !== strtoupper($filterLine)) {
                return false;
            }
            if ($filterStatus !== 'ALL' && $order->status->value !== $filterStatus) {
                return false;
            }
            if ($filterSla === 'OVERDUE' && $sla['code'] !== 'OVERDUE') {
                return false;
            }
            if ($filterSla === 'DUE_TODAY' && $sla['code'] !== 'DUE_TODAY') {
                return false;
            }
            if ($filterSla === 'PENDING_RESCHEDULE' && ! $sla['has_pending_reschedule']) {
                return false;
            }
            if ($filterSla === 'RESCHEDULED' && $sla['approved_count'] === 0) {
                return false;
            }
            if ($filterSla === 'ON_TRACK' && ! in_array($sla['code'], ['ON_TRACK', 'APPROACHING'], true)) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', [
                    $order->nomor,
                    $order->dari_line,
                    $order->kepada,
                    $order->nama_alat ?? '',
                    $order->jobs->pluck('jenis_pekerjaan')->implode(' '),
                ]));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $lines = RepairOrder::query()->pluck('dari_line')
            ->merge(['PZIR', 'PZ6', 'PHC', 'PBR', 'PN1', 'PEN'])
            ->map(fn ($l) => strtoupper($l))
            ->unique()
            ->sort()
            ->values();

        $oeeMonth = $request->query('oee_month') ? (int) $request->query('oee_month') : null;
        $ordersForOee = RepairOrder::with(['jobs', 'reschedules'])->get();
        $oee = $this->oeeService->calculate(
            null,
            $oeeMonth,
            $ordersForOee,
            $filterLine,
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null,
            $today
        );

        return view('surat-perintaan-perbaikan.index', [
            'rows' => $filtered,
            'totalCount' => $allOrders->count(),
            'kpi' => $metrics['kpi'],
            'lineSummary' => $this->buildLineCaseSummary($metrics['evaluated']),
            'oee' => $oee,
            'today' => $today,
            'lines' => $lines,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'q' => $search,
                'line' => $filterLine,
                'status' => $filterStatus,
                'sla' => $filterSla,
                'oee_month' => $oee['month'],
            ],
        ]);
    }

    public function oeeDailyAnalytics(Request $request): JsonResponse
    {
        $line = strtoupper(trim((string) $request->query('line', 'ALL')));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $oeeMonth = $request->query('oee_month') ? (int) $request->query('oee_month') : null;

        $today = $this->slaService->referenceDate();
        $orders = RepairOrder::with(['jobs', 'reschedules'])->get();

        $oee = $this->oeeService->calculate(
            null,
            $oeeMonth,
            $orders,
            $line,
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null,
            $today
        );

        return response()->json([
            'ok' => true,
            'oee' => $oee,
        ]);
    }

    public function dashboard(Request $request): View
    {
        $ctx = $this->resolveDashboardContext($request);
        $ctx['kpi6Months'] = $this->buildMaintenanceKpi6Months();

        return view('dashboard.delay', $ctx);
    }

    public function mtbfTable(Request $request): View
    {
        return view('dashboard.mtbf-table', $this->resolveDashboardContext($request));
    }

    public function slaTable(Request $request): View
    {
        return view('dashboard.sla-table', $this->resolveDashboardContext($request));
    }

    /**
     * Bangun konteks bersama untuk Dashboard Maintenance, Tabel MTBF/MTTR, dan Tabel SLA.
     */
    private function resolveDashboardContext(Request $request): array
    {
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $baseQuery = RepairOrder::with(['jobs', 'reschedules'])
            ->latest('tanggal_request')
            ->latest('id');

        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $baseQuery->whereDate('tanggal_request', '>=', $dateFrom);
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $baseQuery->whereDate('tanggal_request', '<=', $dateTo);
        }

        $allOrders = $baseQuery->get();
        $metrics = $this->slaService->buildDashboardMetrics($allOrders);

        $filterLine = (string) $request->query('line', 'ALL');
        $filterStatus = (string) $request->query('sla_status', 'ALL');
        $search = trim((string) $request->query('q', ''));

        $filtered = $metrics['evaluated']->filter(function ($item) use ($filterLine, $filterStatus, $search) {
            /** @var RepairOrder $order */
            $order = $item['order'];
            $sla = $item['sla'];

            if ($filterLine !== 'ALL' && strtoupper($order->dari_line) !== strtoupper($filterLine)) {
                return false;
            }
            if ($filterStatus === 'OVERDUE' && $sla['code'] !== 'OVERDUE') {
                return false;
            }
            if ($filterStatus === 'DUE_TODAY' && $sla['code'] !== 'DUE_TODAY') {
                return false;
            }
            if ($filterStatus === 'IN_RESCHEDULE' && ! ($sla['has_pending_reschedule'] || $sla['approved_count'] > 0)) {
                return false;
            }
            if ($filterStatus === 'ON_TRACK' && ! in_array($sla['code'], ['ON_TRACK', 'APPROACHING'], true)) {
                return false;
            }
            if ($filterStatus === 'COMPLETED' && $sla['code'] !== 'COMPLETED') {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower($order->nomor.' '.($order->nama_alat ?? '').' '.$order->jobs->pluck('jenis_pekerjaan')->implode(' '));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $lines = RepairOrder::query()->pluck('dari_line')
            ->merge(['PZIR', 'PZ6', 'PHC', 'PBR', 'PN1', 'PEN'])
            ->map(fn ($l) => strtoupper($l))
            ->unique()
            ->sort()
            ->values();

        $machineMetrics = $this->buildMachinePerformanceMetrics($dateFrom, $dateTo, $filterLine, $search);

        return [
            'kpi' => $metrics['kpi'],
            'charts' => $metrics['charts'],
            'lineSummary' => $this->buildLineCaseSummary($filtered),
            'rows' => $filtered,
            'today' => $metrics['today'],
            'lines' => $lines,
            'machineMetrics' => $machineMetrics,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'line' => $filterLine,
                'sla_status' => $filterStatus,
                'q' => $search,
            ],
        ];
    }

    /**
     * Pencapaian KPI Departemen Maintenance (MNT) selama 6 periode bulan ke belakang.
     */
    private function buildMaintenanceKpi6Months(): array
    {
        $dept = Department::where('code', 'MNT')->first();
        if (! $dept) {
            return ['department' => null, 'periods' => [], 'kpis' => []];
        }

        $now = now();
        $periods = KpiPeriod::query()
            ->where(function ($q) use ($now) {
                $q->where('year', '<', (int) $now->year)
                    ->orWhere(function ($sub) use ($now) {
                        $sub->where('year', (int) $now->year)->where('month', '<=', (int) $now->month);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->limit(6)
            ->get()
            ->sortBy(fn ($p) => sprintf('%04d-%02d', $p->year, $p->month))
            ->values();

        if ($periods->isEmpty()) {
            return ['department' => $dept, 'periods' => [], 'kpis' => []];
        }

        $kpis = Kpi::where('department_id', $dept->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $periodIds = $periods->pluck('id');
        $kpiIds = $kpis->pluck('id');

        $actuals = KpiActual::whereIn('kpi_id', $kpiIds)
            ->whereIn('kpi_period_id', $periodIds)
            ->get()
            ->keyBy(fn ($a) => $a->kpi_id.'|'.$a->kpi_period_id);

        $targets = KpiTarget::whereIn('kpi_id', $kpiIds)
            ->whereIn('kpi_period_id', $periodIds)
            ->get()
            ->keyBy(fn ($t) => $t->kpi_id.'|'.$t->kpi_period_id);

        $periodSummary = $periods->map(function (KpiPeriod $p) use ($kpis, $actuals) {
            $totalScore = 0.0;
            $filled = 0;
            foreach ($kpis as $k) {
                $act = $actuals->get($k->id.'|'.$p->id);
                if ($act && $act->score !== null) {
                    $totalScore += (float) $act->score;
                    $filled++;
                }
            }

            return [
                'id' => $p->id,
                'label' => $p->label,
                'short' => Carbon::create($p->year, $p->month, 1)->format('M Y'),
                'total_score' => round($totalScore, 1),
                'filled_count' => $filled,
                'kpi_count' => $kpis->count(),
            ];
        })->all();

        $kpiRows = $kpis->map(function (Kpi $k) use ($periods, $actuals, $targets) {
            $cells = [];
            foreach ($periods as $p) {
                $act = $actuals->get($k->id.'|'.$p->id);
                $tgt = $targets->get($k->id.'|'.$p->id);
                $cells[$p->id] = [
                    'actual' => $act?->actual_value !== null ? (float) $act->actual_value : null,
                    'target' => $tgt?->target_value !== null ? (float) $tgt->target_value : ($k->default_target !== null ? (float) $k->default_target : null),
                    'achievement_pct' => $act?->achievement_pct !== null ? (float) $act->achievement_pct : null,
                    'score' => $act?->score !== null ? (float) $act->score : null,
                ];
            }

            return [
                'kpi' => $k,
                'cells' => $cells,
            ];
        })->all();

        return [
            'department' => $dept,
            'periods' => $periodSummary,
            'kpis' => $kpiRows,
        ];
    }

    /**
     * Hitung MTBF & MTTR per mesin dari tabel project_epindo (`mtc_mesin` + `listmesin_mtc`).
     */
    private function buildMachinePerformanceMetrics(string $dateFrom, string $dateTo, string $filterLine, string $search): array
    {
        $empty = [
            'machines' => collect(),
            'worst10' => collect(),
            'summary' => [
                'total_machines' => 0,
                'total_failures' => 0,
                'total_downtime_hours' => 0.0,
                'total_repair_hours' => 0.0,
                'avg_mtbf_hours' => 0.0,
                'avg_mttr_hours' => 0.0,
                'period_days' => 0,
                'period_hours' => 0.0,
            ],
            'error' => null,
        ];

        try {
            $m = MasterReplica::connection();
            $query = $m->table('mtc_mesin as m')
                ->leftJoin('listmesin_mtc as lm', 'lm.id', '=', 'm.id_mesin')
                ->select([
                    'm.id',
                    'm.id_mesin',
                    'm.tgl',
                    'm.tipe',
                    'm.status',
                    'm.tgl_mulai',
                    'm.jam_mulai',
                    'm.tgl_selesai',
                    'm.jam_selesai',
                    'lm.nama_mesin',
                    'lm.type_mesin',
                    'lm.line',
                ])
                ->whereNotNull('m.id_mesin')
                ->where('m.id_mesin', '>', 0);

            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $query->whereDate('m.tgl', '>=', $dateFrom);
            }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $query->whereDate('m.tgl', '<=', $dateTo);
            }

            $rawRows = $query->get();
        } catch (\Throwable $e) {
            \Log::warning('Machine performance query failed: '.$e->getMessage());
            $empty['error'] = 'Tidak dapat terhubung ke database project_epindo.';

            return $empty;
        }

        if ($rawRows->isEmpty()) {
            return $empty;
        }

        // Tentukan rentang periode pengamatan (jam) untuk perhitungan MTBF.
        if ($dateFrom !== '' && $dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $startPeriod = Carbon::parse($dateFrom)->startOfDay();
            $endPeriod = Carbon::parse($dateTo)->startOfDay();
        } else {
            $dates = $rawRows->pluck('tgl')->filter()->map(fn ($d) => substr((string) $d, 0, 10))->sort()->values();
            $startPeriod = Carbon::parse($dates->first() ?: now()->toDateString())->startOfDay();
            $endPeriod = Carbon::parse($dates->last() ?: now()->toDateString())->startOfDay();
        }
        $periodDays = max(1, $startPeriod->diffInDays($endPeriod) + 1);
        $periodHours = $periodDays * 24.0;

        $normalizedFilterLine = strtoupper(trim($filterLine));
        $needle = mb_strtolower(trim($search));

        $machines = $rawRows
            ->groupBy('id_mesin')
            ->map(function (Collection $rows, $idMesin) use ($periodHours) {
                $first = $rows->first();
                $rawLine = strtoupper(trim((string) ($first->line ?? '')));
                $line = $rawLine === 'PHC1' ? 'PHC' : ($rawLine !== '' ? $rawLine : '-');
                $namaMesin = trim((string) ($first->nama_mesin ?? ''));
                if ($namaMesin === '') {
                    $namaMesin = 'Mesin #'.$idMesin;
                }

                $totalFailures = $rows->count();
                $stopLineCount = 0;
                $repairCount = 0;

                $completedDowntimeRepairs = 0;
                $totalDowntimeSeconds = 0;
                $completedRepairOnly = 0;
                $totalRepairOnlySeconds = 0;

                foreach ($rows as $row) {
                    $tipeUpper = strtoupper(trim((string) ($row->tipe ?? '')));
                    $isStop = in_array($tipeUpper, ['STOP', 'STOP LINE'], true);

                    if ($isStop) {
                        $stopLineCount++;
                    } else {
                        $repairCount++;
                    }

                    if (! $row->tgl_mulai || ! $row->jam_mulai || ! $row->tgl_selesai || ! $row->jam_selesai) {
                        continue;
                    }
                    try {
                        $startAt = Carbon::parse(substr((string) $row->tgl_mulai, 0, 10).' '.trim((string) $row->jam_mulai));
                        $endAt = Carbon::parse(substr((string) $row->tgl_selesai, 0, 10).' '.trim((string) $row->jam_selesai));
                        $diff = $startAt->diffInSeconds($endAt, false);
                        if ($diff >= 0) {
                            if ($isStop) {
                                $totalDowntimeSeconds += $diff;
                                $completedDowntimeRepairs++;
                            } else {
                                $totalRepairOnlySeconds += $diff;
                                $completedRepairOnly++;
                            }
                        }
                    } catch (\Throwable) {
                        // Abaikan format tanggal/jam yang tidak valid
                    }
                }

                // Aturan: hanya status STOP / STOP LINE yang dihitung Downtime; selain itu masuk ke Repair
                $totalDowntimeHours = round($totalDowntimeSeconds / 3600, 2);
                $totalRepairHours = round($totalRepairOnlySeconds / 3600, 2);
                $completedRepairs = $completedDowntimeRepairs + $completedRepairOnly;

                $mttrHours = $completedDowntimeRepairs > 0 ? round($totalDowntimeHours / $completedDowntimeRepairs, 2) : 0.0;
                $operatingHours = max(0.0, $periodHours - $totalDowntimeHours);
                $mtbfHours = $stopLineCount > 0 ? round($operatingHours / $stopLineCount, 2) : round($periodHours, 2);
                $availabilityPct = ($mtbfHours + $mttrHours) > 0
                    ? round(($mtbfHours / ($mtbfHours + $mttrHours)) * 100, 1)
                    : 100.0;

                $lastFailure = $rows->pluck('tgl')
                    ->filter()
                    ->map(fn ($d) => substr((string) $d, 0, 10))
                    ->max();

                return [
                    'id_mesin' => (int) $idMesin,
                    'nama_mesin' => $namaMesin,
                    'type_mesin' => trim((string) ($first->type_mesin ?? '')) ?: '-',
                    'line' => $line,
                    'total_failures' => $totalFailures,
                    'stop_line_count' => $stopLineCount,
                    'repair_count' => $repairCount,
                    'completed_repairs' => $completedRepairs,
                    'total_downtime_hours' => $totalDowntimeHours,
                    'total_repair_hours' => $totalRepairHours,
                    'mttr_hours' => $mttrHours,
                    'mtbf_hours' => $mtbfHours,
                    'availability_pct' => $availabilityPct,
                    'last_failure' => $lastFailure,
                ];
            })
            ->filter(function (array $item) use ($normalizedFilterLine, $needle) {
                if ($normalizedFilterLine !== 'ALL' && $normalizedFilterLine !== '' && $item['line'] !== $normalizedFilterLine) {
                    return false;
                }
                if ($needle !== '') {
                    $haystack = mb_strtolower($item['nama_mesin'].' '.$item['type_mesin'].' '.$item['line']);
                    if (! str_contains($haystack, $needle)) {
                        return false;
                    }
                }

                return true;
            })
            ->sort(function (array $a, array $b) {
                if ($a['total_failures'] !== $b['total_failures']) {
                    return $b['total_failures'] <=> $a['total_failures'];
                }

                return $b['total_downtime_hours'] <=> $a['total_downtime_hours'];
            })
            ->values();

        $totalMachines = $machines->count();
        $totalFailures = (int) $machines->sum('total_failures');
        $totalDowntimeHours = round((float) $machines->sum('total_downtime_hours'), 2);
        $totalRepairOnlyHours = round((float) $machines->sum('total_repair_hours'), 2);
        $avgMtbf = $totalMachines > 0 ? round((float) $machines->avg('mtbf_hours'), 2) : 0.0;
        $avgMttr = $totalMachines > 0 ? round((float) $machines->avg('mttr_hours'), 2) : 0.0;

        return [
            'machines' => $machines,
            'worst10' => $machines->take(10)->values(),
            'summary' => [
                'total_machines' => $totalMachines,
                'total_failures' => $totalFailures,
                'total_downtime_hours' => $totalDowntimeHours,
                'total_repair_hours' => $totalRepairOnlyHours,
                'avg_mtbf_hours' => $avgMtbf,
                'avg_mttr_hours' => $avgMttr,
                'period_days' => $periodDays,
                'period_hours' => $periodHours,
            ],
            'error' => null,
        ];
    }

    private function buildLineCaseSummary(Collection $evaluated): array
    {
        return $evaluated
            ->groupBy(fn ($item) => strtoupper($item['order']->dari_line))
            ->sortKeys()
            ->map(function ($items, $line) {
                $belumMulai = $items->filter(fn ($x) => in_array($x['order']->status, [
                    RepairStatus::Draft,
                    RepairStatus::WaitingExaminer,
                    RepairStatus::WaitingReceiver,
                    RepairStatus::Revision,
                ], true))->count();

                $onProgress = $items->filter(fn ($x) => $x['order']->status === RepairStatus::InProgress)->count();
                $finish = $items->filter(fn ($x) => $x['order']->status === RepairStatus::Completed)->count();
                $overdue = $items->filter(fn ($x) => $x['sla']['code'] === 'OVERDUE')->count();
                $reschedule = $items->filter(fn ($x) => $x['sla']['has_pending_reschedule'] || $x['sla']['approved_count'] > 0)->count();

                return [
                    'line' => $line,
                    'belum_mulai' => $belumMulai,
                    'on_progress' => $onProgress,
                    'finish' => $finish,
                    'overdue' => $overdue,
                    'reschedule' => $reschedule,
                    'total' => $items->count(),
                ];
            })
            ->values()
            ->all();
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', RepairOrder::class);

        $user = $request->user();
        $today = $this->slaService->referenceDate();
        $defaultLine = $user->production_line ?: 'PZIR';
        $pmPrefill = null;

        $pmExecutionId = $request->integer('pm_execution_id');
        if ($pmExecutionId > 0 && Schema::hasTable('maintenance_pm_executions')) {
            $pmExecution = MaintenancePmExecution::with(['machine', 'plan'])->find($pmExecutionId);
            if ($pmExecution) {
                $machine = $pmExecution->machine;
                $plan = $pmExecution->plan;
                if ($machine?->line_code) {
                    $defaultLine = strtoupper($machine->line_code);
                }

                $machineLabel = trim(($machine?->code ? "[{$machine->code}] " : '').($machine?->name ?? ''));
                $findingsText = trim((string) ($pmExecution->findings ?? ''));
                $actionText = trim((string) ($pmExecution->action_taken ?? ''));
                $schedStr = $pmExecution->scheduled_date?->format('d-m-Y') ?? '-';

                $detailLines = [
                    "Tindak lanjut temuan Preventive Maintenance ({$plan?->name}, jadwal {$schedStr}).",
                ];
                if ($findingsText !== '') {
                    $detailLines[] = "Temuan PM: {$findingsText}";
                }
                if ($actionText !== '') {
                    $detailLines[] = "Tindakan sementara PM: {$actionText}";
                }

                $pmPrefill = [
                    'source_pm_execution_id' => $pmExecution->id,
                    'maintenance_machine_id' => $pmExecution->maintenance_machine_id,
                    'kepada' => 'Maintenance',
                    'nama_alat' => $machineLabel,
                    'detail' => implode("\n", $detailLines),
                    'jenis_pekerjaan' => $findingsText !== ''
                        ? 'Perbaikan temuan PM: '.Str::limit($findingsText, 180)
                        : 'Perbaikan tindak lanjut PM: '.($plan?->name ?? $machineLabel),
                    'label' => trim("{$machineLabel} · ".($plan?->name ?? 'PM')." ({$schedStr})"),
                ];
            }
        }

        $suggestedNomor = $this->slaService->generateNextNomor($defaultLine, $today);

        return view('surat-perintaan-perbaikan.form', [
            'order' => null,
            'suggestedNomor' => $suggestedNomor,
            'defaultLine' => $defaultLine,
            'today' => $today,
            'pmPrefill' => $pmPrefill,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', RepairOrder::class);

        $user = $request->user();
        $validated = $request->validate([
            'nomor' => ['required', 'string', 'max:60', 'unique:repair_orders,nomor'],
            'tanggal_request' => ['required', 'date'],
            'waktu_request' => ['required', 'string', 'max:10'],
            'kepada' => ['required', 'string', 'max:60'],
            'dari_line' => ['required', 'string', 'max:40'],
            'nama_alat' => ['nullable', 'string', 'max:255'],
            'detail' => ['nullable', 'string'],
            'penyebab' => ['nullable', 'string'],
            'maintenance_machine_id' => ['nullable', 'integer', 'exists:maintenance_machines,id'],
            'source_pm_execution_id' => ['nullable', 'integer', 'exists:maintenance_pm_executions,id'],
            'commitment_date' => ['nullable', 'date', 'after_or_equal:tanggal_request'],
            'sketch_data_url' => ['nullable', 'string'],
            'diminta_signature_data' => ['nullable', 'string'],
            'photo_category' => ['nullable', 'string', 'max:80'],
            'photos.*' => ['nullable', 'image', 'max:5120'],
            'jobs' => ['required', 'array', 'min:1'],
            'jobs.*.jenis_pekerjaan' => ['required', 'string', 'max:500'],
            'jobs.*.unit' => ['required', 'numeric', 'min:0.1'],
            'jobs.*.satuan' => ['required', 'string', 'max:40'],
            'jobs.*.target_date' => ['required', 'date', 'after_or_equal:tanggal_request'],
            'jobs.*.realisasi' => ['nullable', 'numeric', 'min:0'],
        ]);

        $order = DB::transaction(function () use ($validated, $request, $user) {
            $reqDate = $validated['tanggal_request'];
            $canSetCommit = $user->canActAsReceiverSpk();
            $commitDate = ($canSetCommit && ! empty($validated['commitment_date']))
                ? $validated['commitment_date']
                : $reqDate;

            $sketchPath = $this->imageService->storeBase64Image($validated['sketch_data_url'] ?? null, 'sketches');
            $dimintaSigPath = $this->imageService->storeBase64Image($validated['diminta_signature_data'] ?? null, 'signatures');

            $sourcePmExecutionId = $validated['source_pm_execution_id'] ?? null;
            $maintenanceMachineId = $validated['maintenance_machine_id'] ?? null;
            if ($sourcePmExecutionId && ! $maintenanceMachineId && Schema::hasTable('maintenance_pm_executions')) {
                $maintenanceMachineId = MaintenancePmExecution::query()
                    ->whereKey($sourcePmExecutionId)
                    ->value('maintenance_machine_id');
            }

            $createPayload = [
                'nomor' => strtoupper(trim($validated['nomor'])),
                'tanggal_request' => $reqDate,
                'waktu_request' => $validated['waktu_request'],
                'kepada' => $validated['kepada'],
                'dari_line' => strtoupper(trim($validated['dari_line'])),
                'nama_alat' => $validated['nama_alat'] ?? null,
                'detail' => $validated['detail'] ?? null,
                'penyebab' => $validated['penyebab'] ?? null,
                'sketch_path' => $sketchPath,
                'initial_commitment_date' => $commitDate,
                'effective_commitment_date' => $commitDate,
                'commitment_set_by_spk' => $canSetCommit && $commitDate !== $reqDate,
                'requester_id' => $user->id,
                'status' => $dimintaSigPath ? RepairStatus::WaitingExaminer : RepairStatus::Draft,
                'diminta_by' => $dimintaSigPath ? $user->id : null,
                'diminta_name' => $dimintaSigPath ? $user->name : null,
                'diminta_role' => $dimintaSigPath ? $user->role_title : null,
                'diminta_at' => $dimintaSigPath ? now() : null,
                'diminta_signature_path' => $dimintaSigPath,
            ];

            if ($maintenanceMachineId && Schema::hasColumn('repair_orders', 'maintenance_machine_id')) {
                $createPayload['maintenance_machine_id'] = $maintenanceMachineId;
            }
            if ($sourcePmExecutionId && Schema::hasColumn('repair_orders', 'source_pm_execution_id')) {
                $createPayload['source_pm_execution_id'] = $sourcePmExecutionId;
            }

            $order = RepairOrder::create($createPayload);

            foreach (array_values($validated['jobs']) as $idx => $job) {
                $unit = (float) $job['unit'];
                $realisasi = min($unit, max(0, (float) ($job['realisasi'] ?? 0)));
                $order->jobs()->create([
                    'sort_order' => $idx + 1,
                    'jenis_pekerjaan' => trim($job['jenis_pekerjaan']),
                    'unit' => $unit,
                    'satuan' => trim($job['satuan']),
                    'target_date' => $job['target_date'],
                    'realisasi' => $realisasi,
                ]);
            }

            foreach ([1, 2, 3] as $slot) {
                $order->workers()->create(['slot' => $slot, 'signed' => false]);
            }

            if ($request->hasFile('photos')) {
                $cat = $validated['photo_category'] ?? 'Kondisi Awal (Before)';
                foreach ($request->file('photos') as $photo) {
                    $path = $this->imageService->storeUploadedPhoto($photo, 'photos');
                    $order->photos()->create([
                        'category' => $cat,
                        'caption' => $photo->getClientOriginalName(),
                        'file_path' => $path,
                        'uploaded_by' => $user->id,
                    ]);
                }
            }

            $this->audit->record(
                sprintf('Membuat permohonan baru %s (Line %s, Kesanggupan: %s)', $order->nomor, $order->dari_line, Carbon::parse($commitDate)->format('d-m-Y')),
                $order
            );

            return $order;
        });

        return redirect()
            ->route('surat-perintaan-perbaikan.edit', $order)
            ->with('success', "Permohonan {$order->nomor} berhasil dibuat dan disimpan ke database.");
    }

    public function edit(RepairOrder $repairOrder): View
    {
        Gate::authorize('view', $repairOrder);
        $repairOrder->load(['jobs', 'photos', 'reschedules', 'workers', 'spareparts', 'maintenanceMachine', 'sourcePmExecution.plan']);

        return view('surat-perintaan-perbaikan.form', [
            'order' => $repairOrder,
            'suggestedNomor' => $repairOrder->nomor,
            'defaultLine' => $repairOrder->dari_line,
            'today' => $this->slaService->referenceDate(),
            'pmPrefill' => null,
        ]);
    }

    public function update(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('update', $repairOrder);

        $user = $request->user();
        $validated = $request->validate([
            'nomor' => ['required', 'string', 'max:60', Rule::unique('repair_orders', 'nomor')->ignore($repairOrder->id)],
            'tanggal_request' => ['required', 'date'],
            'waktu_request' => ['required', 'string', 'max:10'],
            'kepada' => ['required', 'string', 'max:60'],
            'dari_line' => ['required', 'string', 'max:40'],
            'nama_alat' => ['nullable', 'string', 'max:255'],
            'detail' => ['nullable', 'string'],
            'penyebab' => ['nullable', 'string'],
            'commitment_date' => ['nullable', 'date', 'after_or_equal:tanggal_request'],
            'sketch_data_url' => ['nullable', 'string'],
            'sketch_changed' => ['nullable', 'boolean'],
            'photo_category' => ['nullable', 'string', 'max:80'],
            'photos.*' => ['nullable', 'image', 'max:5120'],
            'jobs' => ['required', 'array', 'min:1'],
            'jobs.*.jenis_pekerjaan' => ['required', 'string', 'max:500'],
            'jobs.*.unit' => ['required', 'numeric', 'min:0.1'],
            'jobs.*.satuan' => ['required', 'string', 'max:40'],
            'jobs.*.target_date' => ['required', 'date', 'after_or_equal:tanggal_request'],
            'jobs.*.realisasi' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($validated, $request, $repairOrder, $user) {
            $updateData = [
                'nomor' => strtoupper(trim($validated['nomor'])),
                'tanggal_request' => $validated['tanggal_request'],
                'waktu_request' => $validated['waktu_request'],
                'kepada' => $validated['kepada'],
                'dari_line' => strtoupper(trim($validated['dari_line'])),
                'nama_alat' => $validated['nama_alat'] ?? null,
                'detail' => $validated['detail'] ?? null,
                'penyebab' => $validated['penyebab'] ?? null,
            ];

            if ($user->canActAsReceiverSpk() && ! empty($validated['commitment_date']) && ! $repairOrder->isCompleted()) {
                if (! $repairOrder->commitment_set_by_spk) {
                    $updateData['initial_commitment_date'] = $validated['commitment_date'];
                }
                $updateData['effective_commitment_date'] = $validated['commitment_date'];
                $updateData['commitment_set_by_spk'] = true;
            }

            if ($request->boolean('sketch_changed') && ! empty($validated['sketch_data_url'])) {
                $newSketch = $this->imageService->storeBase64Image($validated['sketch_data_url'], 'sketches');
                if ($newSketch) {
                    $this->imageService->deleteIfExists($repairOrder->sketch_path);
                    $updateData['sketch_path'] = $newSketch;
                }
            }

            if ($repairOrder->status === RepairStatus::Revision && ($user->isRequester() || $user->isAdminIso())) {
                $updateData['status'] = RepairStatus::WaitingExaminer;
            }

            $repairOrder->update($updateData);

            // Sync jobs cleanly
            $repairOrder->jobs()->delete();
            foreach (array_values($validated['jobs']) as $idx => $job) {
                $unit = (float) $job['unit'];
                $realisasi = min($unit, max(0, (float) ($job['realisasi'] ?? 0)));
                $repairOrder->jobs()->create([
                    'sort_order' => $idx + 1,
                    'jenis_pekerjaan' => trim($job['jenis_pekerjaan']),
                    'unit' => $unit,
                    'satuan' => trim($job['satuan']),
                    'target_date' => $job['target_date'],
                    'realisasi' => $realisasi,
                ]);
            }

            if ($request->hasFile('photos')) {
                $cat = $validated['photo_category'] ?? 'Kondisi Awal (Before)';
                foreach ($request->file('photos') as $photo) {
                    $path = $this->imageService->storeUploadedPhoto($photo, 'photos');
                    $repairOrder->photos()->create([
                        'category' => $cat,
                        'caption' => $photo->getClientOriginalName(),
                        'file_path' => $path,
                        'uploaded_by' => $user->id,
                    ]);
                }
            }

            $this->audit->record("Memperbarui dokumen {$repairOrder->nomor}", $repairOrder);
        });

        return redirect()
            ->route('surat-perintaan-perbaikan.edit', $repairOrder)
            ->with('success', "Dokumen {$repairOrder->nomor} berhasil diperbarui.");
    }

    public function sign(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $validated = $request->validate([
            'slot' => ['required', Rule::in(['diminta', 'diperiksa', 'diterima'])],
            'signature_data' => ['required', 'string'],
        ]);

        $slot = $validated['slot'];
        $user = $request->user();

        $ability = match ($slot) {
            'diminta' => 'signDiminta',
            'diperiksa' => 'signDiperiksa',
            'diterima' => 'signDiterima',
        };
        Gate::authorize($ability, $repairOrder);

        // Enforce sequential ISO 9001 authorization order (unless Admin ISO overrides)
        if (! $user->isAdminIso()) {
            if ($slot === 'diperiksa' && ! $repairOrder->diminta_at) {
                return back()->with('error', 'Kolom "Diminta" (Level 1) harus ditandatangani terlebih dahulu sebelum pemeriksaan Supervisor.');
            }
            if ($slot === 'diterima' && ! $repairOrder->diperiksa_at) {
                return back()->with('error', 'Kolom "Diperiksa" (Level 2) harus disahkan terlebih dahulu sebelum penerimaan SPK.');
            }
        }

        $sigPath = $this->imageService->storeBase64Image($validated['signature_data'], 'signatures');
        if (! $sigPath) {
            return back()->with('error', 'Gambar tanda tangan tidak valid. Harap goreskan tanda tangan terlebih dahulu.');
        }

        $this->imageService->deleteIfExists($repairOrder->{"{$slot}_signature_path"});

        $updates = [
            "{$slot}_by" => $user->id,
            "{$slot}_name" => $user->name,
            "{$slot}_role" => $user->role_title,
            "{$slot}_at" => now(),
            "{$slot}_signature_path" => $sigPath,
        ];

        if ($repairOrder->status !== RepairStatus::Completed) {
            $updates['status'] = match ($slot) {
                'diminta' => RepairStatus::WaitingExaminer,
                'diperiksa' => RepairStatus::WaitingReceiver,
                'diterima' => RepairStatus::InProgress,
            };
        }

        $repairOrder->update($updates);
        $this->audit->record(
            sprintf('Membubuhkan TTD Digital pada kolom "%s" untuk %s', strtoupper($slot), $repairOrder->nomor),
            $repairOrder,
            ['slot' => $slot, 'override' => $user->isAdminIso()]
        );

        return back()->with('success', 'Kolom '.strtoupper($slot)." berhasil disahkan oleh {$user->name}.");
    }

    public function returnRevision(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('signDiperiksa', $repairOrder);

        $validated = $request->validate([
            'revision_note' => ['nullable', 'string', 'max:500'],
        ]);

        $note = trim((string) ($validated['revision_note'] ?? 'Perlu kelengkapan data/analisa kerusakan.'));
        $repairOrder->update([
            'status' => RepairStatus::Revision,
            'revision_note' => $note,
        ]);

        $this->audit->record("Mengembalikan {$repairOrder->nomor} ke status Revisi — Catatan: {$note}", $repairOrder);

        return back()->with('success', "Dokumen {$repairOrder->nomor} dikembalikan ke status Revisi.");
    }

    public function updateCommitment(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('updateCommitmentDate', $repairOrder);

        $validated = $request->validate([
            'commitment_date' => ['required', 'date', 'after_or_equal:'.$repairOrder->tanggal_request->format('Y-m-d')],
        ], [
            'commitment_date.after_or_equal' => 'Kesanggupan Tanggal Perbaikan tidak boleh lebih awal dari Tanggal Request ('.$repairOrder->tanggal_request->format('d-m-Y').').',
        ]);

        $oldDate = $repairOrder->effective_commitment_date->format('d-m-Y');
        $newDate = Carbon::parse($validated['commitment_date']);

        DB::transaction(function () use ($repairOrder, $newDate, $oldDate) {
            $updates = [
                'effective_commitment_date' => $newDate->format('Y-m-d'),
                'commitment_set_by_spk' => true,
            ];
            if (! $repairOrder->commitment_set_by_spk) {
                $updates['initial_commitment_date'] = $newDate->format('Y-m-d');
            }
            $repairOrder->update($updates);
            $repairOrder->jobs()->update(['target_date' => $newDate->format('Y-m-d')]);

            $this->audit->record(
                sprintf('Mengubah Kesanggupan Tanggal Perbaikan %s dari %s menjadi %s', $repairOrder->nomor, $oldDate, $newDate->format('d-m-Y')),
                $repairOrder
            );
        });

        return back()->with('success', "Kesanggupan Tanggal {$repairOrder->nomor} diperbarui ke {$newDate->format('d-m-Y')}.");
    }

    public function deletePhoto(RepairOrder $repairOrder, RepairOrderPhoto $photo): RedirectResponse
    {
        Gate::authorize('update', $repairOrder);
        abort_unless($photo->repair_order_id === $repairOrder->id, 404);

        $this->imageService->deleteIfExists($photo->file_path);
        $photo->delete();
        $this->audit->record("Menghapus foto lampiran pada {$repairOrder->nomor}", $repairOrder);

        return back()->with('success', 'Foto lampiran dihapus.');
    }

    public function destroy(RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('delete', $repairOrder);
        $nomor = $repairOrder->nomor;
        $repairOrder->delete();
        $this->audit->record("Menghapus (soft-delete) dokumen {$nomor}", $repairOrder);

        return redirect()->route('surat-perintaan-perbaikan.index')->with('success', "Dokumen {$nomor} berhasil dihapus.");
    }

    public function printIndex(): RedirectResponse|View
    {
        $first = RepairOrder::latest('tanggal_request')->latest('id')->first();
        if (! $first) {
            return redirect()->route('surat-perintaan-perbaikan.index')->with('error', 'Belum ada dokumen Surat Permintaan Perbaikan untuk dicetak.');
        }

        return redirect()->route('surat-perintaan-perbaikan.print', $first);
    }

    public function printPreview(Request $request, RepairOrder $repairOrder): View
    {
        Gate::authorize('view', $repairOrder);
        $repairOrder->load(['jobs', 'spareparts', 'photos', 'workers', 'reschedules']);
        $allOrders = RepairOrder::orderByDesc('tanggal_request')->orderByDesc('id')->get();
        $sla = $this->slaService->evaluate($repairOrder);
        $includeAppendix = $request->boolean('appendix', true);

        return view('surat-perintaan-perbaikan.print', [
            'order' => $repairOrder,
            'allOrders' => $allOrders,
            'sla' => $sla,
            'includeAppendix' => $includeAppendix,
        ]);
    }

    public function downloadPdf(Request $request, RepairOrder $repairOrder, IsoPdfService $pdfService): Response
    {
        Gate::authorize('view', $repairOrder);
        $includeAppendix = $request->boolean('appendix', true);

        return $pdfService->download($repairOrder, $includeAppendix);
    }

    public function exportExcel(ExcelExportService $excelService): StreamedResponse
    {
        $orders = RepairOrder::with(['jobs', 'spareparts', 'reschedules'])
            ->orderByDesc('tanggal_request')
            ->orderByDesc('id')
            ->get();
        $logs = AuditLog::latest('created_at')->limit(500)->get();

        return $excelService->downloadRegisterWorkbook($orders, $logs);
    }
}
