<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Department;
use App\Models\MeetingAudit;
use App\Models\QaColorGroup;
use App\Models\QaProgram;
use App\Models\QaTestResult;
use App\Models\QaTestSchedule;
use App\Models\SolutionAnalysisItem;
use App\Models\SolutionAnalysisSchedule;
use App\Services\AuditLogger;
use App\Services\MeetingNotificationService;
use App\Services\QaScheduleService;
use App\Services\QaVerdictService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Pusat Pengendalian Mutu Divisi QA (Standar Industri Jepang — JIS / ISO 9001).
 *
 * Menggabungkan secara terpadu dan dipisahkan per bulan:
 *  - Pengujian & Analisa Larutan: SST, Thickness, CASS Test, Analisa Chemical
 *  - Audit & Meeting: Audit (Schedule / Progress / Hasil), Meeting Internal & Eksternal
 *  - Penguncian dokumen pasca-approval (hanya Super Admin yang dapat mengedit/membuka kunci)
 */
class QaScheduleController extends Controller
{
    protected QaScheduleService $scheduleService;

    protected QaVerdictService $verdictService;

    public function __construct(QaScheduleService $scheduleService, QaVerdictService $verdictService)
    {
        $this->scheduleService = $scheduleService;
        $this->verdictService = $verdictService;
    }

    /**
     * Hub Terpadu Divisi QA per Bulan.
     */
    public function index(Request $request): View
    {
        $simDate = session('system_sim_date') ?: session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : now()->startOfDay();

        $year = max(2024, min(2035, (int) $request->input('year', (int) $refDate->year)));
        $month = max(1, min(12, (int) $request->input('month', (int) $refDate->month)));

        $from = $request->filled('from')
            ? Carbon::parse($request->string('from')->toString())->startOfDay()
            : Carbon::create($year, $month, 1)->startOfMonth();
        $to = $request->filled('to')
            ? Carbon::parse($request->string('to')->toString())->endOfDay()
            : Carbon::create($year, $month, 1)->endOfMonth();

        // Jika from/to dipilih manual, selaraskan bulan/tahun tampilan.
        if ($request->filled('from') && ! $request->filled('month')) {
            $year = (int) $from->year;
            $month = (int) $from->month;
        }

        $validTabs = ['sst', 'thickness', 'cass', 'analisa', 'kalibrasi', 'audit', 'meeting'];
        $tab = strtolower(trim($request->string('tab', '')->toString()));
        if (! in_array($tab, $validTabs, true)) {
            $progParam = strtolower(trim($request->string('program')->toString()));
            $tab = in_array($progParam, ['sst', 'thickness', 'cass'], true) ? $progParam : 'sst';
        }

        $defaultSubByTab = [
            'sst' => 'schedule',
            'thickness' => 'schedule',
            'cass' => 'schedule',
            'analisa' => 'schedule',
            'kalibrasi' => 'external',
            'audit' => 'schedule',
            'meeting' => 'internal',
        ];
        $sub = strtolower(trim($request->string('sub', $defaultSubByTab[$tab])->toString()));

        $validLines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        $lineFilter = strtoupper(trim($request->string('line')->toString()));
        $lineFilter = in_array($lineFilter, $validLines, true) ? $lineFilter : null;

        $validStatuses = ['scheduled', 'in_progress', 'done', 'skipped'];
        $statusFilter = trim($request->string('status')->toString());
        $statusFilter = in_array($statusFilter, $validStatuses, true) ? $statusFilter : null;

        // 1) Data Pengujian Lab (SST / Thickness / CASS) pada bulan terpilih (lazy per tab)
        $programCode = in_array($tab, ['sst', 'thickness', 'cass'], true) ? $tab : null;
        $allTabSchedules = collect();
        $schedules = collect();

        if ($programCode !== null) {
            $qaBaseQuery = QaTestSchedule::with(['program', 'colorGroup', 'result', 'executedBy', 'approvedBy'])
                ->whereBetween('test_date', [$from, $to])
                ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
                ->whereHas('program', fn ($p) => $p->where('code', $programCode));

            $allTabSchedules = $qaBaseQuery->orderBy('test_date')->orderBy('line_code')->get();

            $schedules = $allTabSchedules;
            if ($statusFilter) {
                $schedules = $schedules->where('status', $statusFilter)->values();
            } else {
                $schedules = match ($sub) {
                    'in_progress' => $schedules->where('status', 'in_progress')->values(),
                    'results' => $schedules->where('status', 'done')->values(),
                    default => $schedules->values(),
                };
            }
        }

        // 2) Data Analisa Chemical (SolutionAnalysisItem) pada bulan terpilih (lazy hanya saat tab analisa)
        $analisaAll = collect();
        $analisaItems = collect();
        if ($tab === 'analisa' && Schema::hasTable('solution_analysis_items')) {
            $analisaAll = SolutionAnalysisItem::with(['schedule', 'executedBy', 'approvedBy'])
                ->whereBetween('test_date', [$from->toDateString(), $to->toDateString()])
                ->whereHas('schedule', function ($q) use ($lineFilter) {
                    $q->where('is_active', true);
                    if ($lineFilter) {
                        $q->where('line_code', $lineFilter);
                    }
                })
                ->orderBy('test_date')
                ->orderBy('solution_analysis_schedule_id')
                ->get();

            $analisaItems = match ($sub) {
                'input' => $analisaAll->where('status', 'pending')->values(),
                'results' => $analisaAll->where('status', 'done')->values(),
                default => $analisaAll->values(),
            };
        }

        // 3) Data Audit & Meeting (MeetingAudit) pada bulan terpilih (lazy per tab)
        $auditTypes = ['iso_9001', 'iso_14001', 'audit_customer'];
        $auditsAll = collect();
        $audits = collect();
        $meetingsAll = collect();
        $meetings = collect();

        if ($tab === 'audit' && Schema::hasTable('meetings_audits')) {
            $auditsAll = MeetingAudit::with(['actionItems', 'creator', 'checkedBy', 'approvedBy'])
                ->whereIn('type', $auditTypes)
                ->whereBetween('meeting_date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('meeting_date')
                ->orderByDesc('id')
                ->get();

            $audits = match ($sub) {
                'in_progress' => $auditsAll->where('status', 'in_progress')->values(),
                'results' => $auditsAll->filter(fn ($a) => $a->status === 'closed' || $a->isApprovedLocked())->values(),
                default => $auditsAll->values(),
            };
        } elseif ($tab === 'meeting' && Schema::hasTable('meetings_audits')) {
            $meetingsAll = MeetingAudit::with(['actionItems', 'creator', 'checkedBy', 'approvedBy'])
                ->whereIn('type', ['meeting', 'meeting_customer'])
                ->whereBetween('meeting_date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('meeting_date')
                ->orderByDesc('id')
                ->get();

            $meetings = $sub === 'external'
                ? $meetingsAll->where('type', 'meeting_customer')->values()
                : $meetingsAll->where('type', 'meeting')->values();
        }

        // 4) Rekap 12 Bulan (arsip bulanan) untuk tab aktif
        $monthCounts = array_fill(1, 12, 0);
        $yearStart = Carbon::create($year, 1, 1)->startOfYear();
        $yearEnd = Carbon::create($year, 12, 31)->endOfYear();

        if ($programCode !== null) {
            QaTestSchedule::query()
                ->whereBetween('test_date', [$yearStart, $yearEnd])
                ->whereHas('program', fn ($p) => $p->where('code', $programCode))
                ->get(['test_date'])
                ->each(function ($row) use (&$monthCounts) {
                    $m = (int) $row->test_date->month;
                    $monthCounts[$m] = ($monthCounts[$m] ?? 0) + 1;
                });
        } elseif ($tab === 'analisa' && Schema::hasTable('solution_analysis_items')) {
            SolutionAnalysisItem::query()
                ->whereBetween('test_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
                ->get(['test_date'])
                ->each(function ($row) use (&$monthCounts) {
                    $m = (int) $row->test_date->month;
                    $monthCounts[$m] = ($monthCounts[$m] ?? 0) + 1;
                });
        } elseif ($tab === 'audit' && Schema::hasTable('meetings_audits')) {
            MeetingAudit::query()
                ->whereIn('type', $auditTypes)
                ->whereBetween('meeting_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
                ->get(['meeting_date'])
                ->each(function ($row) use (&$monthCounts) {
                    $m = (int) $row->meeting_date->month;
                    $monthCounts[$m] = ($monthCounts[$m] ?? 0) + 1;
                });
        } elseif ($tab === 'meeting' && Schema::hasTable('meetings_audits')) {
            MeetingAudit::query()
                ->whereIn('type', ['meeting', 'meeting_customer'])
                ->whereBetween('meeting_date', [$yearStart->toDateString(), $yearEnd->toDateString()])
                ->get(['meeting_date'])
                ->each(function ($row) use (&$monthCounts) {
                    $m = (int) $row->meeting_date->month;
                    $monthCounts[$m] = ($monthCounts[$m] ?? 0) + 1;
                });
        }

        // Statistik ringkas tab aktif
        $stats = [
            'total' => $allTabSchedules->count(),
            'scheduled' => $allTabSchedules->where('status', 'scheduled')->count(),
            'in_progress' => $allTabSchedules->where('status', 'in_progress')->count(),
            'done' => $allTabSchedules->where('status', 'done')->count(),
            'approved' => $allTabSchedules->filter(fn ($s) => $s->isApprovedLocked())->count(),
            'skipped' => $allTabSchedules->where('status', 'skipped')->count(),
            'overdue' => $allTabSchedules->whereIn('status', ['scheduled', 'in_progress'])
                ->filter(fn ($s) => $s->due_date && $s->due_date->lt(today()))
                ->count(),
        ];

        $analisaStats = [
            'total' => $analisaAll->count(),
            'pending' => $analisaAll->where('status', 'pending')->count(),
            'done' => $analisaAll->where('status', 'done')->count(),
            'approved' => $analisaAll->filter(fn ($i) => $i->isApprovedLocked())->count(),
            'fail' => $analisaAll->where('verdict', 'fail')->count(),
        ];

        $auditStats = [
            'total' => $auditsAll->count(),
            'scheduled' => $auditsAll->where('status', 'scheduled')->count(),
            'in_progress' => $auditsAll->where('status', 'in_progress')->count(),
            'closed' => $auditsAll->where('status', 'closed')->count(),
            'approved' => $auditsAll->filter(fn ($a) => $a->isApprovedLocked())->count(),
        ];

        $meetingStats = [
            'total' => $meetingsAll->count(),
            'internal' => $meetingsAll->where('type', 'meeting')->count(),
            'external' => $meetingsAll->where('type', 'meeting_customer')->count(),
            'approved' => $meetingsAll->filter(fn ($m) => $m->isApprovedLocked())->count(),
        ];

        $user = Auth::user();
        $meetingNotifService = app(MeetingNotificationService::class);
        $meetingNotifService->syncUpcomingOneHourNotifications();
        $upcomingOneHour = $meetingNotifService->upcomingWithinOneHour();
        $isAuditOrMeetingTab = in_array($tab, ['audit', 'meeting'], true);
        $qaDepartments = $isAuditOrMeetingTab ? Department::with('division')->active()->ordered()->get() : collect();
        $activeEmployeesByDept = $isAuditOrMeetingTab ? $meetingNotifService->activeEmployeesByDepartment($qaDepartments) : [];

        // Bangun matriks rangkuman 1 bulan (Baris = Line / Grup Warna, Kolom = Tanggal 1..N ke kanan)
        $daysInMonth = [];
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $daysCount = (int) $monthStart->daysInMonth;
        $dowShort = [0 => 'Mg', 1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb'];
        for ($d = 1; $d <= $daysCount; $d++) {
            $dt = Carbon::create($year, $month, $d);
            $offReason = $this->scheduleService->nonWorkingReason($dt);
            $holidayLabel = $this->scheduleService->holidayLabel($dt);
            $isOff = $offReason !== null;
            $daysInMonth[$d] = [
                'day' => $d,
                'iso' => $dt->format('Y-m-d'),
                'day_code' => $dt->format('D'),
                'dow' => $dowShort[$dt->dayOfWeek] ?? '',
                'is_sunday' => $dt->isSunday() || $dt->isSaturday() || $isOff,
                'is_off' => $isOff,
                'is_holiday' => $holidayLabel !== null,
                'off_reason' => $offReason,
                'holiday_label' => $holidayLabel,
                'is_today' => $dt->isSameDay($refDate),
            ];
        }

        $matrixRows = [];
        if ($programCode !== null) {
            $defaultLinesForTab = match ($programCode) {
                'sst' => QaScheduleService::SST_LINES,
                'cass' => QaScheduleService::CASS_LINES,
                default => QaScheduleService::THICKNESS_LINES,
            };
            $extraLines = $allTabSchedules->pluck('line_code')->unique()->all();
            $targetLines = array_values(array_unique(array_merge($defaultLinesForTab, $extraLines)));
            if ($lineFilter) {
                $targetLines = array_values(array_filter($targetLines, fn ($lc) => $lc === $lineFilter));
            }

            if ($programCode === 'sst') {
                $activeColorGroups = QaColorGroup::whereIn('line_code', $targetLines)
                    ->where('is_active', true)
                    ->ordered()
                    ->get()
                    ->groupBy('line_code');

                foreach ($targetLines as $lc) {
                    $lineSchedules = $allTabSchedules->where('line_code', $lc);
                    $groups = $activeColorGroups->get($lc, collect());

                    if ($groups->isNotEmpty()) {
                        foreach ($groups as $cg) {
                            $grpSchedules = $lineSchedules->where('qa_color_group_id', $cg->id);
                            $cells = [];
                            foreach ($grpSchedules as $sc) {
                                $dayNum = (int) $sc->test_date->day;
                                $cells[$dayNum][] = $sc;
                            }
                            $matrixRows[] = [
                                'line_code' => $lc,
                                'sub_label' => $cg->group_name,
                                'cells' => $cells,
                                'total' => $grpSchedules->count(),
                                'done' => $grpSchedules->where('status', 'done')->count(),
                                'in_progress' => $grpSchedules->where('status', 'in_progress')->count(),
                            ];
                        }
                        // Baris tambahan jika ada jadwal SST tanpa grup warna
                        $ungrouped = $lineSchedules->whereNull('qa_color_group_id');
                        if ($ungrouped->isNotEmpty()) {
                            $cells = [];
                            foreach ($ungrouped as $sc) {
                                $cells[(int) $sc->test_date->day][] = $sc;
                            }
                            $matrixRows[] = [
                                'line_code' => $lc,
                                'sub_label' => 'Umum',
                                'cells' => $cells,
                                'total' => $ungrouped->count(),
                                'done' => $ungrouped->where('status', 'done')->count(),
                                'in_progress' => $ungrouped->where('status', 'in_progress')->count(),
                            ];
                        }
                    } else {
                        $cells = [];
                        foreach ($lineSchedules as $sc) {
                            $cells[(int) $sc->test_date->day][] = $sc;
                        }
                        $matrixRows[] = [
                            'line_code' => $lc,
                            'sub_label' => null,
                            'cells' => $cells,
                            'total' => $lineSchedules->count(),
                            'done' => $lineSchedules->where('status', 'done')->count(),
                            'in_progress' => $lineSchedules->where('status', 'in_progress')->count(),
                        ];
                    }
                }
            } else {
                foreach ($targetLines as $lc) {
                    $lineSchedules = $allTabSchedules->where('line_code', $lc);
                    $cells = [];
                    foreach ($lineSchedules as $sc) {
                        $cells[(int) $sc->test_date->day][] = $sc;
                    }
                    $matrixRows[] = [
                        'line_code' => $lc,
                        'sub_label' => null,
                        'cells' => $cells,
                        'total' => $lineSchedules->count(),
                        'done' => $lineSchedules->where('status', 'done')->count(),
                        'in_progress' => $lineSchedules->where('status', 'in_progress')->count(),
                    ];
                }
            }
        }

        $analisaMatrixGroups = [];
        if ($tab === 'analisa' && Schema::hasTable('solution_analysis_schedules')) {
            $masterAnalisa = SolutionAnalysisSchedule::query()
                ->where('is_active', true)
                ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $itemsBySchedDay = [];
            foreach ($analisaAll as $it) {
                $sid = (int) $it->solution_analysis_schedule_id;
                $dayNum = (int) $it->test_date->day;
                $itemsBySchedDay[$sid][$dayNum][] = $it;
            }

            foreach ($masterAnalisa as $sched) {
                $sid = (int) $sched->id;
                $schedDays = is_array($sched->schedule_days) ? $sched->schedule_days : [];
                $cells = [];
                $rowTotal = 0;
                $rowDone = 0;
                $plannedTotal = 0;

                foreach ($daysInMonth as $dNum => $dInfo) {
                    $dayCode = $dInfo['day_code'];
                    $ruleMark = (! $dInfo['is_off'] && ! empty($schedDays[$dayCode])) ? (string) $schedDays[$dayCode] : null;
                    $dayItems = collect($itemsBySchedDay[$sid][$dNum] ?? []);

                    if ($dayItems->isNotEmpty()) {
                        $totalDay = $dayItems->count();
                        $doneDay = $dayItems->where('status', 'done')->count();
                        $skippedDay = $dayItems->where('status', 'skipped')->count();
                        $hasFail = $dayItems->contains(fn ($i) => $i->verdict === 'fail');
                        $hasWarning = $dayItems->contains(fn ($i) => $i->verdict === 'warning');
                        $mark = ($ruleMark !== null && $ruleMark !== '') ? $ruleMark : str_repeat('O', max(1, min(4, $totalDay)));

                        if ($hasFail) {
                            $state = 'fail';
                            $statusTxt = 'NG (FAIL)';
                        } elseif ($doneDay === $totalDay && ! $hasWarning) {
                            $state = 'pass';
                            $statusTxt = 'OK (PASS)';
                        } elseif ($hasWarning || ($doneDay > 0 && $doneDay < $totalDay)) {
                            $state = 'warning';
                            $statusTxt = $hasWarning ? 'WARNING' : "SEBAGIAN ({$doneDay}/{$totalDay})";
                        } elseif ($skippedDay === $totalDay) {
                            $state = 'skipped';
                            $statusTxt = 'SKIP';
                        } else {
                            $state = 'scheduled';
                            $statusTxt = 'TERJADWAL';
                        }

                        $valSummary = $dayItems
                            ->filter(fn ($i) => $i->actual_value !== null)
                            ->map(fn ($i) => ($i->parameter ? $i->parameter.': ' : '').$i->actual_value)
                            ->implode(', ');

                        $cells[$dNum] = [
                            'state' => $state,
                            'mark' => $mark,
                            'generated' => true,
                            'date_iso' => $dInfo['iso'],
                            'tip' => "{$sched->line_code} · {$sched->process_name} — {$sched->check_point} ({$dInfo['iso']}) · {$mark} · {$statusTxt}".($valSummary !== '' ? " [{$valSummary}]" : ''),
                        ];
                        $rowTotal += $totalDay;
                        $rowDone += $doneDay;
                    } elseif ($ruleMark !== null && $ruleMark !== '') {
                        $cnt = max(1, substr_count($ruleMark, 'O'));
                        $plannedTotal += $cnt;
                        $cells[$dNum] = [
                            'state' => 'planned',
                            'mark' => $ruleMark,
                            'generated' => false,
                            'date_iso' => $dInfo['iso'],
                            'tip' => "{$sched->line_code} · {$sched->process_name} — {$sched->check_point} ({$dInfo['iso']}) · Aturan {$ruleMark} (belum di-generate)",
                        ];
                    }
                }

                $lc = $sched->line_code;
                if (! isset($analisaMatrixGroups[$lc])) {
                    $analisaMatrixGroups[$lc] = [
                        'line_code' => $lc,
                        'process_group' => $sched->process_group ?: "Line {$lc}",
                        'rows' => [],
                    ];
                }

                $stdText = ($sched->min_value !== null || $sched->max_value !== null)
                    ? trim(($sched->min_value ?? '-').'–'.($sched->max_value ?? '-').' '.($sched->unit ?? ''))
                    : '—';

                $analisaMatrixGroups[$lc]['rows'][] = [
                    'schedule_id' => $sid,
                    'line_code' => $lc,
                    'process_name' => $sched->process_name,
                    'check_point' => $sched->check_point,
                    'frequency_label' => $sched->frequencyLabel(),
                    'std_text' => $stdText,
                    'notes' => $sched->notes,
                    'cells' => $cells,
                    'total' => $rowTotal,
                    'done' => $rowDone,
                    'planned_total' => $plannedTotal,
                ];
            }
        }

        // 6) Data Kalibrasi Eksternal (FES-PQA-0-002) & Verifikasi Internal Alat Ukur
        $calibrationMatrix = ['year' => $year, 'type' => 'calibration', 'rows' => [], 'budget' => ['total_estimated' => 0, 'total_actual' => 0, 'by_month' => []]];
        $verificationMatrix = ['year' => $year, 'type' => 'verification', 'rows' => [], 'budget' => ['total_estimated' => 0, 'total_actual' => 0, 'by_month' => []]];
        $instruments = collect();
        $referenceInstruments = collect();
        $instrumentCategories = collect();
        $calibrationVendors = collect();
        $activeCalibrationEmployees = collect();
        $calibrationRecords = collect();
        $verificationRecords = collect();
        $instrumentNonconformities = collect();
        $calibrationStats = [
            'total' => 0, 'external' => 0, 'verification' => 0, 'reference' => 0,
            'valid' => 0, 'due_soon' => 0, 'overdue' => 0, 'quarantine' => 0,
            'budget_estimated' => 0.0, 'budget_actual' => 0.0, 'open_nc' => 0, 'need_review' => 0,
        ];

        if ($tab === 'kalibrasi' && Schema::hasTable('measuring_instruments')) {
            $calService = app(\App\Services\InstrumentCalibrationService::class);
            $locFilter = $request->filled('location') ? strtoupper(trim((string) $request->input('location'))) : null;

            $instruments = \App\Models\MeasuringInstrument::with(['category', 'latestCalibration'])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $activeInstruments = $instruments->where('is_active', true);
            $referenceInstruments = $activeInstruments->filter(fn ($i) => $i->is_reference_standard && $i->status === 'active')->values();
            $instrumentCategories = \App\Models\InstrumentCategory::where('is_active', true)->orderBy('name')->get();
            $calibrationVendors = \App\Models\CalibrationVendor::where('is_active', true)->orderBy('name')->get();
            $activeCalibrationEmployees = $calService->activeEmployees();
            $calibrationMatrix = $calService->buildAnnualMatrix($year, 'calibration', $locFilter);
            $verificationMatrix = $calService->buildAnnualMatrix($year, 'verification', $locFilter);
            $calibrationRecords = \App\Models\CalibrationRecord::with(['instrument', 'vendor', 'approvedBy'])
                ->whereYear('calibration_date', $year)
                ->orderByDesc('calibration_date')
                ->orderByDesc('id')
                ->limit(200)
                ->get();
            $verificationRecords = \App\Models\VerificationRecord::with(['instrument', 'referenceInstrument', 'referenceCalibration', 'verifiedBy', 'approvedBy'])
                ->whereYear('verification_date', $year)
                ->orderByDesc('verification_date')
                ->orderByDesc('id')
                ->limit(200)
                ->get();
            $instrumentNonconformities = \App\Models\InstrumentNonconformity::with(['instrument', 'calibrationRecord', 'verificationRecord'])
                ->orderByDesc('found_date')
                ->orderByDesc('id')
                ->limit(100)
                ->get();

            $calibrationStats = [
                'total' => $activeInstruments->count(),
                'external' => $activeInstruments->filter(fn ($i) => $i->needsExternalCalibration())->count(),
                'verification' => $activeInstruments->filter(fn ($i) => $i->needsInternalVerification())->count(),
                'reference' => $referenceInstruments->count(),
                'valid' => $activeInstruments->filter(fn ($i) => $i->healthColor($refDate) === 'green')->count(),
                'due_soon' => $activeInstruments->filter(fn ($i) => $i->healthColor($refDate) === 'yellow')->count(),
                'overdue' => $activeInstruments->filter(fn ($i) => $i->healthColor($refDate) === 'red')->count(),
                'quarantine' => $activeInstruments->where('status', 'quarantine')->count(),
                'budget_estimated' => (float) ($calibrationMatrix['budget']['total_estimated'] ?? 0),
                'budget_actual' => (float) ($calibrationMatrix['budget']['total_actual'] ?? 0),
                'open_nc' => \App\Models\InstrumentNonconformity::where('status', '!=', 'closed')->count(),
                'need_review' => \App\Models\VerificationRecord::where('impact_status', 'need_review')->count(),
            ];
        }

        // 7) Data Master Tools (Tambah / Kurangi Item untuk SST, Thickness, dan Analisa Larutan — lazy per tab)
        $allColorGroups = $tab === 'sst'
            ? QaColorGroup::orderBy('line_code')->orderBy('sort_order')->orderBy('group_name')->get()
            : collect();
        $thicknessLineStatus = [];
        if ($tab === 'thickness') {
            $thicknessProgram = QaProgram::where('code', 'thickness')->first();
            $thicknessConfiguredLines = $thicknessProgram ? $thicknessProgram->programLines()->pluck('is_active', 'line_code')->all() : [];
            foreach ($validLines as $lc) {
                $thicknessLineStatus[$lc] = $thicknessConfiguredLines !== []
                    ? (bool) ($thicknessConfiguredLines[$lc] ?? false)
                    : true;
            }
        }
        $allAnalisaMasterSchedules = ($tab === 'analisa' && Schema::hasTable('solution_analysis_schedules'))
            ? SolutionAnalysisSchedule::query()
                ->when($lineFilter, fn ($q) => $q->where('line_code', $lineFilter))
                ->orderBy('line_code')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            : collect();

        return view('qa-schedule.index', [
            'tab' => $tab,
            'sub' => $sub,
            'year' => $year,
            'month' => $month,
            'monthCounts' => $monthCounts,
            'daysInMonth' => $daysInMonth,
            'matrixRows' => $matrixRows,
            'analisaMatrixGroups' => array_values($analisaMatrixGroups),
            'schedules' => $schedules,
            'stats' => $stats,
            'analisaItems' => $analisaItems,
            'analisaStats' => $analisaStats,
            'calibrationMatrix' => $calibrationMatrix,
            'verificationMatrix' => $verificationMatrix,
            'instruments' => $instruments,
            'referenceInstruments' => $referenceInstruments,
            'instrumentCategories' => $instrumentCategories,
            'calibrationVendors' => $calibrationVendors,
            'activeCalibrationEmployees' => $activeCalibrationEmployees,
            'calibrationRecords' => $calibrationRecords,
            'verificationRecords' => $verificationRecords,
            'instrumentNonconformities' => $instrumentNonconformities,
            'calibrationStats' => $calibrationStats,
            'allColorGroups' => $allColorGroups,
            'thicknessLineStatus' => $thicknessLineStatus,
            'allAnalisaMasterSchedules' => $allAnalisaMasterSchedules,
            'audits' => $audits,
            'auditStats' => $auditStats,
            'meetings' => $meetings,
            'meetingStats' => $meetingStats,
            'upcomingOneHour' => $upcomingOneHour,
            'qaDepartments' => $qaDepartments,
            'activeEmployeesByDept' => $activeEmployeesByDept,
            'programs' => QaProgram::where('is_active', true)->ordered()->get(),
            'lines' => $validLines,
            'colorGroups' => QaColorGroup::where('is_active', true)->ordered()->get(),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'lineFilter' => $lineFilter,
            'programFilter' => $programCode,
            'statusFilter' => $statusFilter,
            'refDate' => $refDate,
            'canManageQaSchedule' => $this->canManageQaSchedule(),
            'canApproveQa' => (bool) ($user && ($user->role?->canApprove() || $user->isSuperAdmin())),
            'canCreateAuditMeeting' => (bool) ($user && $user->is_active && $user->role !== Role::Viewer),
            'canActAsMr' => $this->canActAsMr($user),
            'isSuperAdmin' => (bool) ($user?->isSuperAdmin()),
        ]);
    }

    /**
     * Detail satu jadwal uji beserta hasilnya.
     */
    public function show(QaTestSchedule $schedule): View
    {
        $schedule->load(['program', 'colorGroup', 'result', 'executedBy', 'approvedBy']);
        $programCode = $schedule->program?->code ?? '';

        return view('qa-schedule.show', [
            'schedule' => $schedule,
            'result' => $schedule->result,
            'sstForm' => $programCode === 'sst' ? $this->buildSstReportData($schedule) : [],
            'cassForm' => $programCode === 'cass' ? $this->buildCassReportData($schedule) : [],
            'thicknessForm' => $programCode === 'thickness' ? $this->buildThicknessReportData($schedule) : [],
            'availableParts' => $this->scheduleService->getPartsForLineAndColor(
                $schedule->line_code,
                $schedule->colorGroup?->group_name
            ),
            'canEdit' => $schedule->canBeEditedBy(Auth::user()),
            'canManageQaSchedule' => $this->canManageQaSchedule(),
            'canApproveQa' => (bool) (Auth::user()?->role?->canApprove() || Auth::user()?->isSuperAdmin()),
            'isSuperAdmin' => (bool) (Auth::user()?->isSuperAdmin()),
        ]);
    }

    /**
     * Generate jadwal harian (SST + Thickness) atau CASS bulanan.
     */
    public function generate(Request $request): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat generate jadwal QA.');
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

        $offReason = $this->scheduleService->nonWorkingReason($date);
        if ($offReason !== null) {
            return back()->with('success', "Tanggal {$date->format('d-m-Y')} adalah {$offReason} — jadwal SST & Thickness OFF (0 jadwal dibuat).");
        }

        $result = $this->scheduleService->generateDailySchedules($date);

        return back()->with('success', "Jadwal harian {$date->format('Y-m-d')} berhasil di-generate: SST {$result['sst']}, Thickness {$result['thickness']}.");
    }

    /**
     * Generate seluruh jadwal QA 1 bulan penuh (SST + Thickness + CASS + Analisa Chemical).
     */
    public function generateMonth(Request $request): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat generate master schedule QA bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $res = $this->scheduleService->generateMonthlyAll($year, $month);

        AuditLogger::log('create', Auth::user(), "Generate jadwal QA bulanan {$year}-".str_pad((string) $month, 2, '0', STR_PAD_LEFT));

        return back()->with(
            'success',
            sprintf(
                'Jadwal bulan %02d/%d berhasil di-generate — SST: %d, Thickness: %d, CASS: %d, Analisa Chemical: %d.',
                $month,
                $year,
                $res['sst'],
                $res['thickness'],
                $res['cass'],
                $res['analisa']
            )
        );
    }

    /**
     * Hapus Master Schedule QA pada bulan tertentu agar dapat di-generate ulang.
     * Dokumen yang sudah Approved & Terkunci selalu dilindungi.
     */
    public function destroyMonth(Request $request): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat menghapus master schedule QA bulanan.');

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'scope' => ['required', 'in:sst,thickness,cass,analisa,all'],
            'include_in_progress' => ['nullable', 'boolean'],
        ]);

        $year = (int) $validated['year'];
        $month = (int) $validated['month'];
        $scope = (string) $validated['scope'];
        $includeInProgress = $request->boolean('include_in_progress', false);

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $deletedQa = 0;
        $deletedAnalisa = 0;
        $preservedCount = 0;

        // 1) Hapus jadwal SST / Thickness / CASS sesuai scope
        if (in_array($scope, ['sst', 'thickness', 'cass', 'all'], true)) {
            $qaQuery = QaTestSchedule::query()
                ->with('result')
                ->whereBetween('test_date', [$start, $end]);

            if ($scope !== 'all') {
                $qaQuery->whereHas('program', fn ($p) => $p->where('code', $scope));
            }

            $allQa = $qaQuery->get();
            $deletableIds = [];

            foreach ($allQa as $sc) {
                if ($sc->isApprovedLocked()) {
                    $preservedCount++;
                    continue;
                }
                if (! $includeInProgress && (in_array($sc->status, ['in_progress', 'done'], true) || $sc->result !== null)) {
                    $preservedCount++;
                    continue;
                }
                $deletableIds[] = $sc->id;
            }

            if ($deletableIds !== []) {
                QaTestResult::whereIn('qa_test_schedule_id', $deletableIds)->delete();
                $deletedQa = QaTestSchedule::whereIn('id', $deletableIds)->delete();
            }
        }

        // 2) Hapus jadwal Analisa Chemical jika scope analisa atau all
        if (in_array($scope, ['analisa', 'all'], true) && Schema::hasTable('solution_analysis_items')) {
            $allAnalisa = SolutionAnalysisItem::query()
                ->whereBetween('test_date', [$start->toDateString(), $end->toDateString()])
                ->get();

            $deletableAnalisaIds = [];
            foreach ($allAnalisa as $it) {
                if ($it->isApprovedLocked()) {
                    $preservedCount++;
                    continue;
                }
                if (! $includeInProgress && ($it->status === 'done' || $it->actual_value !== null)) {
                    $preservedCount++;
                    continue;
                }
                $deletableAnalisaIds[] = $it->id;
            }

            if ($deletableAnalisaIds !== []) {
                $deletedAnalisa = SolutionAnalysisItem::whereIn('id', $deletableAnalisaIds)->delete();
            }
        }

        $totalDeleted = $deletedQa + $deletedAnalisa;
        $scopeLabel = match ($scope) {
            'sst' => 'SST',
            'thickness' => 'Thickness',
            'cass' => 'CASS Test',
            'analisa' => 'Analisa Chemical',
            default => 'Semua Program QA',
        };
        $periodLabel = sprintf('%02d/%d', $month, $year);

        AuditLogger::log(
            'delete',
            Auth::user(),
            "Hapus Master Schedule QA {$scopeLabel} bulan {$periodLabel} ({$totalDeleted} dihapus, {$preservedCount} dipertahankan)"
        );

        $msg = "Master Schedule {$scopeLabel} bulan {$periodLabel} dihapus: {$totalDeleted} jadwal dihapus";
        if ($preservedCount > 0) {
            $msg .= " ({$preservedCount} jadwal yang sudah berjalan/terkunci tetap dipertahankan)";
        }
        $msg .= '. Anda sekarang dapat membuat Master Schedule baru.';

        return back()->with('success', $msg);
    }

    /**
     * Ganti part yang diuji pada jadwal QA dari daftar part aktif sistem sesuai line & grup warna.
     */
    public function updatePart(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless(
            $schedule->canBeEditedBy(Auth::user()),
            403,
            'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengganti part.'
        );

        $validated = $request->validate([
            'part_id' => ['required', 'string', 'max:60'],
            'part_name' => ['required', 'string', 'max:160'],
            'part_no' => ['nullable', 'string', 'max:80'],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'plating_spec' => ['nullable', 'string', 'max:200'],
            'mikron' => ['nullable', 'numeric', 'min:0'],
        ]);

        $partId = trim((string) $validated['part_id']);
        $partName = trim((string) $validated['part_name']);

        $schedule->update([
            'part_id' => $partId,
            'part_name' => $partName,
        ]);

        // Ambil info terbaru dari ERP (jika aktif) atau dari payload pilihan sistem
        $erpPart = $this->lookupErpPart($schedule->fresh());
        $resolvedCustomer = trim((string) ($erpPart->cus_name ?? $erpPart->cus_code ?? ($validated['customer_name'] ?? '')));
        $resolvedPartNo = trim((string) ($erpPart->partno ?? $erpPart->part_code ?? ($validated['part_no'] ?? $partId)));
        $resolvedSpec = trim((string) ($erpPart->spec_baru ?? $erpPart->spec ?? $erpPart->plattingtype ?? ($validated['plating_spec'] ?? '')));
        if ($resolvedSpec !== '' && ! empty($erpPart?->color1) && strtolower((string) $erpPart->color1) !== 'null' && ! str_contains(strtolower($resolvedSpec), strtolower((string) $erpPart->color1))) {
            $resolvedSpec .= ' / '.trim((string) $erpPart->color1);
        }
        $resolvedMikron = isset($erpPart->mikron) && (float) $erpPart->mikron > 0
            ? (float) $erpPart->mikron
            : (isset($validated['mikron']) && (float) $validated['mikron'] > 0 ? (float) $validated['mikron'] : null);

        // Bila sudah ada draft/in-progress result, sinkronkan identitas part di report_data juga
        if ($schedule->result && Schema::hasColumn('qa_test_results', 'report_data')) {
            $reportData = is_array($schedule->result->report_data) ? $schedule->result->report_data : [];
            $reportData['part_name'] = $partName;
            $reportData['part_no'] = $resolvedPartNo;
            if ($resolvedCustomer !== '') {
                $reportData['customer_name'] = $resolvedCustomer;
            }
            if ($resolvedSpec !== '') {
                $reportData['plating_spec'] = $resolvedSpec;
            }
            if ($resolvedMikron !== null) {
                $progCode = $schedule->program?->code ?? 'sst';
                $reportData['min_required_mikron'] = $resolvedMikron;
                $reportData['thickness_standard'] = match ($progCode) {
                    'cass' => "Ni / Cr ≥ {$resolvedMikron} µm",
                    'thickness' => "Min ≥ {$resolvedMikron} µm",
                    default => "Zn ≥ {$resolvedMikron} µm",
                };
            }
            $schedule->result->update([
                'report_data' => $reportData,
                'min_required_mikron' => $resolvedMikron ?? $schedule->result->min_required_mikron,
            ]);
        }

        AuditLogger::log('update', $schedule, "Ganti part jadwal QA #{$schedule->id} menjadi {$partName} (Part ID: {$partId})");

        return back()->with('success', "Part jadwal #{$schedule->id} berhasil diganti ke {$partName} (ID: {$partId}). Spesifikasi form telah diselaraskan.");
    }

    /**
     * Mulai proses pengujian (masuk tahap In Progress SST / In Progress CASS).
     */
    public function start(QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless(
            $schedule->canBeEditedBy(Auth::user()),
            403,
            'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengubah.'
        );

        $update = ['status' => 'in_progress'];
        if (Schema::hasColumn('qa_test_schedules', 'started_at')) {
            $update['started_at'] = now();
        }
        if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
            $update['document_no'] = $this->buildDocumentNo($schedule);
        }

        $schedule->update($update);

        return back()->with('success', "Pengujian #{$schedule->id} ({$schedule->line_code}) dimulai (In Progress).");
    }

    /**
     * Tandai jadwal uji selesai dieksekusi.
     */
    public function execute(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless(
            $schedule->canBeEditedBy(Auth::user()),
            403,
            'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengubah.'
        );

        $request->validate([
            'executed_at' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $update = [
            'status' => 'done',
            'executed_at' => $request->filled('executed_at')
                ? Carbon::parse($request->string('executed_at')->toString())
                : now(),
            'executed_by' => Auth::id(),
            'notes' => $request->filled('notes') ? trim($request->string('notes')->toString()) : $schedule->notes,
        ];
        if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
            $update['document_no'] = $this->buildDocumentNo($schedule);
        }

        $schedule->update($update);

        return back()->with('success', "Jadwal uji #{$schedule->id} ditandai selesai.");
    }

    /**
     * Catat hasil uji (verdict, rust, mikron) untuk jadwal yang sudah dieksekusi.
     */
    public function storeResult(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless(
            $schedule->canBeEditedBy(Auth::user()),
            403,
            'Dokumen hasil uji sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengedit.'
        );

        $request->validate([
            'white_rust_before' => 'nullable|boolean',
            'red_rust_before' => 'nullable|boolean',
            'actual_hours' => 'nullable|integer|min:0',
            'measured_mikron' => 'nullable|numeric|min:0',
            'min_required_mikron' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'final_judgement' => 'nullable|in:OK,NG',
            'illustration_72h_photo' => 'nullable|image|max:5120',
            'illustration_240h_photo' => 'nullable|image|max:5120',
        ]);

        // Mode Form Lengkap SST Report (FES-PQA-0-010)
        if ($request->boolean('is_sst_report_form')) {
            $existing = $schedule->result;
            $prevData = is_array($existing?->report_data) ? $existing->report_data : [];

            $thicknessVals = array_values(array_map(
                fn ($v) => trim((string) $v),
                (array) $request->input('thickness_values', ['', '', ''])
            ));
            $numericThickness = array_values(array_filter(
                array_map(fn ($v) => is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : null, $thicknessVals),
                fn ($v) => $v !== null
            ));
            $avgMikron = $numericThickness !== [] ? round(array_sum($numericThickness) / count($numericThickness), 2) : null;

            $sampleJudgements = (array) $request->input('sample_judgements', []);
            $thicknessJudgement = strtoupper(trim((string) $request->input('thickness_judgement', '')));
            $finalJudgement = strtoupper(trim((string) $request->input('final_judgement', '')));
            $hasFinalJudgement = in_array($finalJudgement, ['OK', 'NG'], true);
            $verdict = $hasFinalJudgement ? ($finalJudgement === 'NG' ? 'fail' : 'pass') : null;
            $monitoring = (array) $request->input('monitoring', []);
            $whiteRustBefore = false;
            $redRustBefore = false;
            foreach ($monitoring as $rowVals) {
                if (! is_array($rowVals)) {
                    continue;
                }
                foreach ($rowVals as $hr => $code) {
                    $c = strtoupper(trim((string) $code));
                    if ($c === 'W' && (int) $hr <= 72) {
                        $whiteRustBefore = true;
                    }
                    if ($c === 'R' && (int) $hr <= 240) {
                        $redRustBefore = true;
                    }
                }
            }

            $reportData = array_merge($prevData, [
                'test_no' => trim((string) $request->input('test_no', '')),
                'customer_name' => trim((string) $request->input('customer_name', '')),
                'part_name' => trim((string) $request->input('part_name', '')),
                'part_no' => trim((string) $request->input('part_no', '')),
                'plating_spec' => trim((string) $request->input('plating_spec', '')),
                'plating_date' => trim((string) $request->input('plating_date', '')),
                'testing_cycle' => trim((string) $request->input('testing_cycle', '240 Hrs')),
                'date_time_in' => trim((string) $request->input('date_time_in', '')),
                'date_time_out' => trim((string) $request->input('date_time_out', '')),
                'spec_values' => (array) $request->input('spec_values', []),
                'monitoring' => $monitoring,
                'sample_judgements' => $sampleJudgements,
                'sst_standard_text' => trim((string) $request->input('sst_standard_text', 'Standart 72 Hrs No White Rust, 240 Hrs No Red Rust')),
                'thickness_values' => $thicknessVals,
                'thickness_standard' => trim((string) $request->input('thickness_standard', 'Zn ≥ 8 µm')),
                'thickness_judgement' => $thicknessJudgement,
                'final_judgement' => $finalJudgement,
                'comment' => trim((string) $request->input('notes', '')),
            ]);

            $path72 = $existing?->illustration_72h_path;
            if ($request->hasFile('illustration_72h_photo')) {
                if ($path72 && Storage::disk('public')->exists($path72)) {
                    Storage::disk('public')->delete($path72);
                }
                $path72 = $request->file('illustration_72h_photo')->store('qa-sst-illustrations', 'public');
            }

            $path240 = $existing?->illustration_240h_path;
            if ($request->hasFile('illustration_240h_photo')) {
                if ($path240 && Storage::disk('public')->exists($path240)) {
                    Storage::disk('public')->delete($path240);
                }
                $path240 = $request->file('illustration_240h_photo')->store('qa-sst-illustrations', 'public');
            }

            $resultPayload = [
                'verdict' => $verdict,
                'white_rust_before' => $whiteRustBefore,
                'red_rust_before' => $redRustBefore,
                'actual_hours' => 240,
                'measured_mikron' => $avgMikron,
                'min_required_mikron' => $request->filled('min_required_mikron') ? (float) $request->input('min_required_mikron') : null,
                'notes' => $reportData['comment'] ?: null,
            ];
            if (Schema::hasColumn('qa_test_results', 'report_data')) {
                $resultPayload['report_data'] = $reportData;
            }
            if (Schema::hasColumn('qa_test_results', 'illustration_72h_path')) {
                $resultPayload['illustration_72h_path'] = $path72;
            }
            if (Schema::hasColumn('qa_test_results', 'illustration_240h_path')) {
                $resultPayload['illustration_240h_path'] = $path240;
            }

            QaTestResult::updateOrCreate(
                ['qa_test_schedule_id' => $schedule->id],
                $resultPayload
            );

            $schedUpdates = [
                'status' => $hasFinalJudgement ? 'done' : 'in_progress',
                'started_at' => $schedule->started_at ?? now(),
            ];
            if ($hasFinalJudgement) {
                $schedUpdates['executed_at'] = $schedule->executed_at ?? now();
                $schedUpdates['executed_by'] = Auth::id();
            }
            if ($reportData['part_name'] !== '') {
                $schedUpdates['part_name'] = mb_substr($reportData['part_name'], 0, 160);
            }
            $selectedPartId = trim((string) $request->input('selected_part_id', ''));
            if ($selectedPartId !== '') {
                $schedUpdates['part_id'] = mb_substr($selectedPartId, 0, 60);
            } elseif ($reportData['part_no'] !== '') {
                $schedUpdates['part_id'] = mb_substr($reportData['part_no'], 0, 60);
            }
            if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
                $schedUpdates['document_no'] = $reportData['test_no'] !== '' ? mb_substr($reportData['test_no'], 0, 50) : $this->buildDocumentNo($schedule);
            }
            $schedule->update($schedUpdates);

            if ($hasFinalJudgement) {
                AuditLogger::log('update', $schedule, "Simpan hasil SST Report #{$schedule->id} — Final Judgement: {$finalJudgement}");

                return back()->with('success', "Hasil SST Report #{$schedule->id} tersimpan (Final Judgement: {$finalJudgement}). Tanda bulat di Master Schedule diperbarui.");
            }

            AuditLogger::log('update', $schedule, "Simpan progres SST Report #{$schedule->id} (In Progress — belum ada Final Judgement)");

            return back()->with('success', "Data SST Report #{$schedule->id} tersimpan dan masuk status IN PROGRESS (belum ada Final Judgement).");
        }

        // Mode Form Lengkap CASS Test Report (FES-PQA-0-011)
        if ($request->boolean('is_cass_report_form')) {
            $existing = $schedule->result;
            $prevData = is_array($existing?->report_data) ? $existing->report_data : [];

            $thicknessVals = array_values(array_map(
                fn ($v) => trim((string) $v),
                (array) $request->input('thickness_values', ['', '', ''])
            ));
            $numericThickness = array_values(array_filter(
                array_map(fn ($v) => is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : null, $thicknessVals),
                fn ($v) => $v !== null
            ));
            $avgMikron = $numericThickness !== [] ? round(array_sum($numericThickness) / count($numericThickness), 2) : null;

            $sampleJudgements = (array) $request->input('sample_judgements', []);
            $thicknessJudgement = strtoupper(trim((string) $request->input('thickness_judgement', '')));
            $finalJudgement = strtoupper(trim((string) $request->input('final_judgement', '')));
            $hasFinalJudgement = in_array($finalJudgement, ['OK', 'NG'], true);
            $verdict = $hasFinalJudgement ? ($finalJudgement === 'NG' ? 'fail' : 'pass') : null;
            $monitoring = (array) $request->input('monitoring', []);
            $whiteRustBefore = false;
            $redRustBefore = false;
            $maxMonitoredHr = 0;
            foreach ($monitoring as $rowVals) {
                if (! is_array($rowVals)) {
                    continue;
                }
                foreach ($rowVals as $hr => $code) {
                    $c = strtoupper(trim((string) $code));
                    if ($c !== '') {
                        $maxMonitoredHr = max($maxMonitoredHr, (int) $hr);
                    }
                    if ($c === 'W' || $c === 'B') {
                        $whiteRustBefore = true;
                    }
                    if ($c === 'R') {
                        $redRustBefore = true;
                    }
                }
            }

            $testingCycle = trim((string) $request->input('testing_cycle', '16 Hrs'));
            $cycleHours = preg_match('/(\d+)/', $testingCycle, $m) ? (int) $m[1] : 16;
            $actualHours = $maxMonitoredHr > 0 ? $maxMonitoredHr : $cycleHours;

            $reportData = array_merge($prevData, [
                'form_type' => 'cass',
                'test_no' => trim((string) $request->input('test_no', '')),
                'customer_name' => trim((string) $request->input('customer_name', '')),
                'part_name' => trim((string) $request->input('part_name', '')),
                'part_no' => trim((string) $request->input('part_no', '')),
                'plating_spec' => trim((string) $request->input('plating_spec', '')),
                'plating_date' => trim((string) $request->input('plating_date', '')),
                'testing_cycle' => $testingCycle !== '' ? $testingCycle : '16 Hrs',
                'date_time_in' => trim((string) $request->input('date_time_in', '')),
                'date_time_out' => trim((string) $request->input('date_time_out', '')),
                'spec_values' => (array) $request->input('spec_values', []),
                'monitoring' => $monitoring,
                'sample_judgements' => $sampleJudgements,
                'cass_standard_text' => trim((string) $request->input('cass_standard_text', 'Standart CASS 16 Hrs No Blister, No Rust (Rating ≥ 9.5 JIS H 8502)')),
                'thickness_values' => $thicknessVals,
                'thickness_standard' => trim((string) $request->input('thickness_standard', 'Ni / Cr ≥ 15 µm')),
                'thickness_judgement' => $thicknessJudgement,
                'final_judgement' => $finalJudgement,
                'comment' => trim((string) $request->input('notes', '')),
            ]);

            $pathBefore = $existing?->illustration_72h_path;
            if ($request->hasFile('illustration_72h_photo')) {
                if ($pathBefore && Storage::disk('public')->exists($pathBefore)) {
                    Storage::disk('public')->delete($pathBefore);
                }
                $pathBefore = $request->file('illustration_72h_photo')->store('qa-cass-illustrations', 'public');
            }

            $pathAfter = $existing?->illustration_240h_path;
            if ($request->hasFile('illustration_240h_photo')) {
                if ($pathAfter && Storage::disk('public')->exists($pathAfter)) {
                    Storage::disk('public')->delete($pathAfter);
                }
                $pathAfter = $request->file('illustration_240h_photo')->store('qa-cass-illustrations', 'public');
            }

            $resultPayload = [
                'verdict' => $verdict,
                'white_rust_before' => $whiteRustBefore,
                'red_rust_before' => $redRustBefore,
                'actual_hours' => $actualHours,
                'measured_mikron' => $avgMikron,
                'min_required_mikron' => $request->filled('min_required_mikron') ? (float) $request->input('min_required_mikron') : null,
                'notes' => $reportData['comment'] ?: null,
            ];
            if (Schema::hasColumn('qa_test_results', 'report_data')) {
                $resultPayload['report_data'] = $reportData;
            }
            if (Schema::hasColumn('qa_test_results', 'illustration_72h_path')) {
                $resultPayload['illustration_72h_path'] = $pathBefore;
            }
            if (Schema::hasColumn('qa_test_results', 'illustration_240h_path')) {
                $resultPayload['illustration_240h_path'] = $pathAfter;
            }

            QaTestResult::updateOrCreate(
                ['qa_test_schedule_id' => $schedule->id],
                $resultPayload
            );

            $schedUpdates = [
                'status' => $hasFinalJudgement ? 'done' : 'in_progress',
                'started_at' => $schedule->started_at ?? now(),
            ];
            if ($hasFinalJudgement) {
                $schedUpdates['executed_at'] = $schedule->executed_at ?? now();
                $schedUpdates['executed_by'] = Auth::id();
            }
            if ($reportData['part_name'] !== '') {
                $schedUpdates['part_name'] = mb_substr($reportData['part_name'], 0, 160);
            }
            $selectedPartId = trim((string) $request->input('selected_part_id', ''));
            if ($selectedPartId !== '') {
                $schedUpdates['part_id'] = mb_substr($selectedPartId, 0, 60);
            } elseif ($reportData['part_no'] !== '') {
                $schedUpdates['part_id'] = mb_substr($reportData['part_no'], 0, 60);
            }
            if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
                $schedUpdates['document_no'] = $reportData['test_no'] !== '' ? mb_substr($reportData['test_no'], 0, 50) : $this->buildDocumentNo($schedule);
            }
            $schedule->update($schedUpdates);

            if ($hasFinalJudgement) {
                AuditLogger::log('update', $schedule, "Simpan hasil CASS Report #{$schedule->id} — Final Judgement: {$finalJudgement}");

                return back()->with('success', "Hasil CASS Report #{$schedule->id} tersimpan (Final Judgement: {$finalJudgement}). Tanda bulat di Master Schedule diperbarui.");
            }

            AuditLogger::log('update', $schedule, "Simpan progres CASS Report #{$schedule->id} (In Progress — belum ada Final Judgement)");

            return back()->with('success', "Data CASS Report #{$schedule->id} tersimpan dan masuk status IN PROGRESS (belum ada Final Judgement).");
        }

        // Mode Form Lengkap Thickness Test Report (FES-PQA-0-012)
        if ($request->boolean('is_thickness_report_form')) {
            $existing = $schedule->result;
            $prevData = is_array($existing?->report_data) ? $existing->report_data : [];

            $rawSamples = (array) $request->input('samples', []);
            $samples = [];
            $allReadings = [];
            for ($i = 1; $i <= 5; $i++) {
                $row = is_array($rawSamples[$i] ?? null) ? $rawSamples[$i] : [];
                $p1 = trim((string) ($row['p1'] ?? ''));
                $p2 = trim((string) ($row['p2'] ?? ''));
                $p3 = trim((string) ($row['p3'] ?? ''));
                $rowNums = [];
                foreach ([$p1, $p2, $p3] as $valStr) {
                    $norm = str_replace(',', '.', $valStr);
                    if ($norm !== '' && is_numeric($norm)) {
                        $f = (float) $norm;
                        $rowNums[] = $f;
                        $allReadings[] = $f;
                    }
                }
                $samples[$i] = [
                    'location' => trim((string) ($row['location'] ?? '')),
                    'p1' => $p1,
                    'p2' => $p2,
                    'p3' => $p3,
                    'min' => $rowNums !== [] ? round(min($rowNums), 2) : null,
                    'avg' => $rowNums !== [] ? round(array_sum($rowNums) / count($rowNums), 2) : null,
                    'max' => $rowNums !== [] ? round(max($rowNums), 2) : null,
                    'judgement' => strtoupper(trim((string) ($row['judgement'] ?? ''))),
                ];
            }

            $minMikron = $allReadings !== [] ? round(min($allReadings), 2) : null;
            $avgMikron = $allReadings !== [] ? round(array_sum($allReadings) / count($allReadings), 2) : null;
            $maxMikron = $allReadings !== [] ? round(max($allReadings), 2) : null;

            $finalJudgement = strtoupper(trim((string) $request->input('final_judgement', '')));
            $hasFinalJudgement = in_array($finalJudgement, ['OK', 'NG'], true);
            $verdict = $hasFinalJudgement ? ($finalJudgement === 'NG' ? 'fail' : 'pass') : null;

            $minRequired = $request->filled('min_required_mikron')
                ? (float) str_replace(',', '.', (string) $request->input('min_required_mikron'))
                : null;

            $reportData = array_merge($prevData, [
                'form_type' => 'thickness',
                'test_no' => trim((string) $request->input('test_no', '')),
                'customer_name' => trim((string) $request->input('customer_name', '')),
                'part_name' => trim((string) $request->input('part_name', '')),
                'part_no' => trim((string) $request->input('part_no', '')),
                'plating_spec' => trim((string) $request->input('plating_spec', '')),
                'plating_date' => trim((string) $request->input('plating_date', '')),
                'shift' => trim((string) $request->input('shift', 'Shift 1 (Awal Shift)')),
                'instrument_name' => trim((string) $request->input('instrument_name', 'XRF / Coating Thickness Gauge')),
                'testing_time' => trim((string) $request->input('testing_time', '')),
                'thickness_standard' => trim((string) $request->input('thickness_standard', $minRequired !== null ? "Min ≥ {$minRequired} µm" : 'Min ≥ 8 µm')),
                'min_required_mikron' => $minRequired,
                'samples' => $samples,
                'summary_min' => $minMikron,
                'summary_avg' => $avgMikron,
                'summary_max' => $maxMikron,
                'final_judgement' => $finalJudgement,
                'comment' => trim((string) $request->input('notes', '')),
            ]);

            $pathPoint = $existing?->illustration_72h_path;
            if ($request->hasFile('illustration_72h_photo')) {
                if ($pathPoint && Storage::disk('public')->exists($pathPoint)) {
                    Storage::disk('public')->delete($pathPoint);
                }
                $pathPoint = $request->file('illustration_72h_photo')->store('qa-thickness-illustrations', 'public');
            }

            $resultPayload = [
                'verdict' => $verdict,
                'white_rust_before' => false,
                'red_rust_before' => false,
                'actual_hours' => null,
                'measured_mikron' => $minMikron,
                'min_required_mikron' => $minRequired,
                'notes' => $reportData['comment'] ?: null,
            ];
            if (Schema::hasColumn('qa_test_results', 'report_data')) {
                $resultPayload['report_data'] = $reportData;
            }
            if (Schema::hasColumn('qa_test_results', 'illustration_72h_path')) {
                $resultPayload['illustration_72h_path'] = $pathPoint;
            }

            QaTestResult::updateOrCreate(
                ['qa_test_schedule_id' => $schedule->id],
                $resultPayload
            );

            $schedUpdates = [
                'status' => $hasFinalJudgement ? 'done' : 'in_progress',
                'started_at' => $schedule->started_at ?? now(),
            ];
            if ($hasFinalJudgement) {
                $schedUpdates['executed_at'] = $schedule->executed_at ?? now();
                $schedUpdates['executed_by'] = Auth::id();
            }
            if ($reportData['part_name'] !== '') {
                $schedUpdates['part_name'] = mb_substr($reportData['part_name'], 0, 160);
            }
            $selectedPartId = trim((string) $request->input('selected_part_id', ''));
            if ($selectedPartId !== '') {
                $schedUpdates['part_id'] = mb_substr($selectedPartId, 0, 60);
            } elseif ($reportData['part_no'] !== '') {
                $schedUpdates['part_id'] = mb_substr($reportData['part_no'], 0, 60);
            }
            if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
                $schedUpdates['document_no'] = $reportData['test_no'] !== '' ? mb_substr($reportData['test_no'], 0, 50) : $this->buildDocumentNo($schedule);
            }
            $schedule->update($schedUpdates);

            if ($hasFinalJudgement) {
                AuditLogger::log('update', $schedule, "Simpan hasil Thickness Report #{$schedule->id} — Final Judgement: {$finalJudgement}");

                return back()->with('success', "Hasil Thickness Report #{$schedule->id} tersimpan (Final Judgement: {$finalJudgement}). Tanda bulat di Master Schedule diperbarui.");
            }

            AuditLogger::log('update', $schedule, "Simpan progres Thickness Report #{$schedule->id} (In Progress — belum ada Final Judgement)");

            return back()->with('success', "Data Thickness Report #{$schedule->id} tersimpan dan masuk status IN PROGRESS (belum ada Final Judgement).");
        }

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

        $verdictResult = $this->verdictService->computeAndSave($schedule, $input, true);

        if (Schema::hasColumn('qa_test_schedules', 'document_no') && empty($schedule->document_no)) {
            $schedule->update(['document_no' => $this->buildDocumentNo($schedule)]);
        }

        return back()->with('success', "Hasil uji untuk jadwal #{$schedule->id} telah dicatat (verdict: ".strtoupper($verdictResult['verdict']).').');
    }

    /**
     * Approval & Penguncian Dokumen Hasil Pengujian QA.
     */
    public function approve(QaTestSchedule $schedule): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $user && ($user->role?->canApprove() || $user->isSuperAdmin()),
            403,
            'Hanya Supervisor / Kepala Departemen / Manajemen / Super Admin yang berhak melakukan approval.'
        );

        $update = [
            'approval_status' => 'approved',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'is_locked' => true,
        ];
        if (empty($schedule->document_no)) {
            $update['document_no'] = $this->buildDocumentNo($schedule);
        }

        $schedule->update($update);
        AuditLogger::log('approve', $schedule, "Menyetujui & mengunci dokumen uji QA {$schedule->document_no}");

        return back()->with('success', "Dokumen {$schedule->document_no} telah disetujui dan terkunci.");
    }

    /**
     * Buka kunci dokumen QA yang sudah approved (KHUSUS Super Admin).
     */
    public function unlock(QaTestSchedule $schedule): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user && $user->isSuperAdmin(), 403, 'Hanya Super Admin yang berhak membuka kunci dokumen yang sudah disetujui.');

        $schedule->update([
            'approval_status' => 'draft',
            'is_locked' => false,
        ]);

        AuditLogger::log('update', $schedule, "Membuka kunci dokumen uji QA #{$schedule->id} oleh Super Admin");

        return back()->with('success', "Kunci dokumen #{$schedule->id} dibuka oleh Super Admin.");
    }

    /**
     * Cetak laporan pengujian QA (SST / CASS / Thickness) dalam format print standar JIS / Excel.
     */
    public function printSst(QaTestSchedule $schedule): View
    {
        $schedule->load(['program', 'colorGroup', 'result', 'executedBy', 'approvedBy']);
        $programCode = $schedule->program?->code ?? 'sst';

        return view('qa-schedule.print-sst', [
            'schedule' => $schedule,
            'result' => $schedule->result,
            'sstForm' => $programCode === 'sst' ? $this->buildSstReportData($schedule) : [],
            'cassForm' => $programCode === 'cass' ? $this->buildCassReportData($schedule) : [],
            'thicknessForm' => $programCode === 'thickness' ? $this->buildThicknessReportData($schedule) : [],
        ]);
    }

    /**
     * Lewati (skip) jadwal uji yang tidak akan dieksekusi.
     */
    public function skip(QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless(
            $schedule->canBeEditedBy(Auth::user()),
            403,
            'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengubah.'
        );

        $schedule->update(['status' => 'skipped']);

        return back()->with('success', "Jadwal uji #{$schedule->id} dilewati.");
    }

    /**
     * Edit detail jadwal QA (tanggal uji, due date, line, part, catatan) — aturan sama seperti Preventive Maintenance.
     */
    public function updateSchedule(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat mengedit jadwal QA.');
        abort_unless($schedule->canBeEditedBy(Auth::user()), 403, 'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat mengedit.');

        $validated = $request->validate([
            'test_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:test_date'],
            'line_code' => ['required', 'in:PZ6,PZIR,PN1,PBR,PHC,PEN'],
            'part_id' => ['nullable', 'string', 'max:60'],
            'part_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $newDate = Carbon::parse($validated['test_date'])->startOfDay();
        $oldDateIso = $schedule->test_date?->format('Y-m-d');
        $newDateIso = $newDate->format('Y-m-d');
        $hasExecution = $schedule->status === 'done' || $schedule->result !== null;

        if ($hasExecution && $newDateIso !== $oldDateIso && ! Auth::user()?->isSuperAdmin()) {
            return back()->withErrors(['test_date' => 'Jadwal ini sudah memiliki realisasi/hasil uji sehingga tanggal tidak dapat diubah.']);
        }

        if ($newDateIso !== $oldDateIso) {
            if (! $this->scheduleService->isWorkingDay($newDate)) {
                return back()->withErrors(['test_date' => "Tanggal {$newDate->format('d-m-Y')} adalah hari Sabtu, Minggu, atau libur nasional/HRD. Pilih hari kerja Senin–Jumat."]);
            }

            $conflict = QaTestSchedule::query()
                ->where('id', '!=', $schedule->id)
                ->where('qa_program_id', $schedule->qa_program_id)
                ->where('line_code', $validated['line_code'])
                ->when(
                    $schedule->qa_color_group_id !== null,
                    fn ($q) => $q->where('qa_color_group_id', $schedule->qa_color_group_id),
                    fn ($q) => $q->whereNull('qa_color_group_id')
                )
                ->whereDate('test_date', $newDateIso)
                ->exists();

            if ($conflict) {
                return back()->withErrors(['test_date' => "Sudah ada jadwal uji yang sama pada tanggal {$newDate->format('d-m-Y')}."]);
            }
        }

        $schedule->update([
            'test_date' => $newDateIso,
            'due_date' => ! empty($validated['due_date']) ? Carbon::parse($validated['due_date'])->format('Y-m-d') : null,
            'line_code' => $validated['line_code'],
            'part_id' => $validated['part_id'] ?? $schedule->part_id,
            'part_name' => $validated['part_name'] ?? $schedule->part_name,
            'notes' => $validated['notes'] ?? $schedule->notes,
        ]);

        AuditLogger::log('update', $schedule, "Mengubah jadwal QA #{$schedule->id} ({$schedule->line_code}, tgl {$newDate->format('d-m-Y')})");

        return back()->with('success', "Jadwal QA #{$schedule->id} berhasil diperbarui.");
    }

    /**
     * Pindahkan (reschedule) tanggal jadwal QA ke hari kerja lain — aturan sama seperti Preventive Maintenance.
     */
    public function reschedule(Request $request, QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat memindahkan jadwal QA.');
        abort_unless($schedule->canBeEditedBy(Auth::user()), 403, 'Dokumen sudah disetujui dan terkunci. Hanya Super Admin yang dapat memindahkan jadwal.');

        if (($schedule->status === 'done' || $schedule->result !== null) && ! Auth::user()?->isSuperAdmin()) {
            return back()->withErrors(['to_date' => 'Jadwal yang sudah selesai diuji tidak dapat dipindahkan.']);
        }

        $validated = $request->validate([
            'to_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $fromCarbon = $schedule->test_date ? $schedule->test_date->copy()->startOfDay() : today();
        $toCarbon = Carbon::parse($validated['to_date'])->startOfDay();
        $toIso = $toCarbon->format('Y-m-d');

        if ($fromCarbon->format('Y-m-d') === $toIso) {
            return back()->withErrors(['to_date' => 'Tanggal tujuan sama dengan tanggal jadwal saat ini.']);
        }

        if (! $this->scheduleService->isWorkingDay($toCarbon)) {
            return back()->withErrors(['to_date' => "Tanggal {$toCarbon->format('d-m-Y')} adalah hari Sabtu, Minggu, atau libur nasional/HRD. Pilih hari kerja Senin–Jumat."]);
        }

        $conflict = QaTestSchedule::query()
            ->where('id', '!=', $schedule->id)
            ->where('qa_program_id', $schedule->qa_program_id)
            ->where('line_code', $schedule->line_code)
            ->when(
                $schedule->qa_color_group_id !== null,
                fn ($q) => $q->where('qa_color_group_id', $schedule->qa_color_group_id),
                fn ($q) => $q->whereNull('qa_color_group_id')
            )
            ->whereDate('test_date', $toIso)
            ->exists();

        if ($conflict) {
            return back()->withErrors(['to_date' => "Sudah ada jadwal uji yang sama pada tanggal {$toCarbon->format('d-m-Y')}."]);
        }

        $dayDiff = $fromCarbon->diffInDays($toCarbon, false);
        $newDueDate = $schedule->due_date ? $schedule->due_date->copy()->addDays($dayDiff)->format('Y-m-d') : null;
        $reason = trim((string) ($validated['reason'] ?? ''));
        $noteSuffix = "Pindah jadwal {$fromCarbon->format('d-m-Y')} → {$toCarbon->format('d-m-Y')}".($reason !== '' ? " ({$reason})" : '');
        $notes = trim(($schedule->notes ? $schedule->notes."\n" : '').$noteSuffix);

        $schedule->update([
            'test_date' => $toIso,
            'due_date' => $newDueDate,
            'notes' => mb_substr($notes, 0, 500),
        ]);

        AuditLogger::log('update', $schedule, "Reschedule QA #{$schedule->id}: {$noteSuffix}");

        return back()->with('success', "Jadwal QA #{$schedule->id} dipindahkan ke {$toCarbon->format('d-m-Y')}.");
    }

    /**
     * Hapus jadwal QA yang belum memiliki hasil (khusus Kepala Divisi / Manajemen / Super Admin).
     */
    public function destroy(QaTestSchedule $schedule): RedirectResponse
    {
        abort_unless($this->canManageQaSchedule(), 403, 'Hanya Kepala Divisi, Manajemen, atau Super Admin yang dapat menghapus jadwal QA.');
        abort_unless($schedule->canBeEditedBy(Auth::user()), 403, 'Dokumen terkunci tidak dapat dihapus.');

        if (($schedule->status === 'done' || $schedule->result !== null) && ! Auth::user()?->isSuperAdmin()) {
            return back()->withErrors(['schedule' => 'Jadwal yang sudah memiliki hasil uji tidak dapat dihapus.']);
        }

        $id = $schedule->id;
        $schedule->delete();
        AuditLogger::log('delete', Auth::user(), "Menghapus jadwal QA #{$id}");

        return back()->with('success', "Jadwal QA #{$id} berhasil dihapus.");
    }

    private function canManageQaSchedule(): bool
    {
        $user = Auth::user();

        return $user !== null && in_array($user->role, [Role::SuperAdmin, Role::Management, Role::DivisionHead], true);
    }

    private function canActAsMr(?\App\Models\User $user): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }
        if (in_array($user->role, [Role::SuperAdmin, Role::Management, Role::DivisionHead, Role::DepartmentHead], true)) {
            return true;
        }
        $title = strtolower((string) ($user->job_title ?? '').' '.(string) ($user->role_title ?? ''));

        return str_contains($title, 'management representative') || preg_match('/\bmr\b/', $title) === 1;
    }

    /**
     * Export Rekap Bulanan QA (SST / Thickness / CASS / Analisa Larutan) ke Excel (.xlsx).
     */
    public function exportExcel(Request $request, \App\Services\QaExcelExportService $exporter)
    {
        $tab = strtolower(trim($request->string('tab', 'sst')->toString()));
        if (! in_array($tab, ['sst', 'thickness', 'cass', 'analisa'], true)) {
            $tab = 'sst';
        }
        $year = max(2024, min(2035, (int) $request->input('year', now()->year)));
        $month = max(1, min(12, (int) $request->input('month', now()->month)));
        $line = $request->filled('line') ? strtoupper(trim((string) $request->input('line'))) : null;

        return $exporter->exportMonthlyQaRecap($tab, $year, $month, $line);
    }

    private function buildDocumentNo(QaTestSchedule $schedule): string
    {
        return app(\App\Services\QaReportFormService::class)->buildDocumentNo($schedule);
    }

    private function lookupErpPart(QaTestSchedule $schedule): ?object
    {
        return app(\App\Services\QaReportFormService::class)->lookupErpPart($schedule);
    }

    private function buildSstReportData(QaTestSchedule $schedule): array
    {
        return app(\App\Services\QaReportFormService::class)->buildSstReportData($schedule);
    }

    private function buildCassReportData(QaTestSchedule $schedule): array
    {
        return app(\App\Services\QaReportFormService::class)->buildCassReportData($schedule);
    }

    private function buildThicknessReportData(QaTestSchedule $schedule): array
    {
        return app(\App\Services\QaReportFormService::class)->buildThicknessReportData($schedule);
    }
}
