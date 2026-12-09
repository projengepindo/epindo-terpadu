<?php

namespace App\Services;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Preventive Maintenance Service.
 *
 * Menghitung rencana PM terjadwal dari master mesin + rencana PM, lalu
 * menggabungkannya dengan hasil eksekusi agar diperoleh:
 *   - PM terjadwal / selesai / terlambat / pending
 *   - % PM completion (KPI MNT-01)
 *   - rekap temuan, jam pengerjaan, dan downtime akibat PM
 *
 * Jadwal "terjadwal" bersifat generatif dari `frequency_days` sehingga
 * aplikasi tetap punya angka meskipun eksekusi belum pernah diinput.
 */
class PreventiveMaintenanceService
{
    public const LINE_CODES = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN', 'GENERAL'];

    /**
     * Ringkasan modul untuk satu line (null = semua line).
     */
    public function summary(?string $lineCode, int $year, int $month, ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::now())->startOfDay();
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $plans = $this->plansQuery($lineCode)->get();
        $executions = $this->executionsQuery($lineCode, $periodStart, $periodEnd)
            ->get()
            ->keyBy(fn ($e) => $e->maintenance_pm_plan_id.'|'.$e->scheduled_date->format('Y-m-d'));

        $rows = [];
        $scheduledTotal = 0;
        $doneTotal = 0;
        $lateTotal = 0;
        $pendingTotal = 0;
        $actualHours = 0.0;
        $downtimeHours = 0.0;
        $findingsCount = 0;

        $pmStart = $this->pmStartDate();
        $notificationsEnabled = $today->gte($pmStart);
        $scheduleMap = $this->buildBalancedMonthlySchedule($plans, $periodStart, $periodEnd);

        foreach ($plans as $plan) {
            $machine = $plan->machine;
            $dates = $scheduleMap[$plan->id] ?? [];

            foreach ($dates as $date) {
                $scheduledTotal++;
                $exec = $executions->get($plan->id.'|'.$date);

                $status = match (true) {
                    $exec !== null => $exec->status,
                    $notificationsEnabled && Carbon::parse($date)->lessThan($today) => 'terlambat',
                    default => 'terjadwal',
                };

                $isDone = in_array($status, ['selesai', 'sebagian', 'terlambat'], true) && $exec !== null;
                if ($isDone) {
                    $doneTotal++;
                } elseif ($status === 'terlambat') {
                    $lateTotal++;
                } else {
                    $pendingTotal++;
                }

                $actualHours += (float) ($exec?->actual_hours ?? 0);
                $downtimeHours += (float) ($exec?->downtime_hours ?? 0);
                if ($exec && filled($exec->findings)) {
                    $findingsCount++;
                }

                $rows[] = [
                    'plan_id' => $plan->id,
                    'machine_id' => $machine?->id,
                    'machine_code' => $machine?->code ?? '-',
                    'machine_name' => $machine?->name ?? '-',
                    'line_code' => $machine?->line_code ?? ($lineCode ?? '-'),
                    'category' => $machine?->category ?? '-',
                    'location' => $machine?->location ?? '-',
                    'plan_name' => $plan->name,
                    'frequency' => $plan->frequency,
                    'pic_name' => $plan->pic_name ?? '-',
                    'estimated_hours' => (float) $plan->estimated_hours,
                    'checklist' => is_array($plan->checklist) ? $plan->checklist : [],
                    'scheduled_date' => Carbon::parse($date)->format('d-m-Y'),
                    'scheduled_date_iso' => $date,
                    'execution_date' => $exec?->execution_date?->format('d-m-Y'),
                    'status' => $status,
                    'executor_name' => $exec?->executor_name,
                    'findings' => $exec?->findings,
                    'action_taken' => $exec?->action_taken,
                    'actual_hours' => (float) ($exec?->actual_hours ?? 0),
                    'downtime_hours' => (float) ($exec?->downtime_hours ?? 0),
                    'execution_id' => $exec?->id,
                ];
            }
        }

        $completionPct = $scheduledTotal > 0 ? round(($doneTotal / $scheduledTotal) * 100, 2) : 0;

        return [
            'line_code' => $lineCode,
            'year' => $year,
            'month' => $month,
            'month_name' => $periodStart->format('F'),
            'period_start' => $periodStart->format('d-m-Y'),
            'period_end' => $periodEnd->format('d-m-Y'),
            'scheduled_total' => $scheduledTotal,
            'done_total' => $doneTotal,
            'late_total' => $lateTotal,
            'pending_total' => $pendingTotal,
            'completion_pct' => $completionPct,
            'target_pct' => 95,
            'actual_hours' => round($actualHours, 2),
            'downtime_hours' => round($downtimeHours, 2),
            'findings_count' => $findingsCount,
            'machine_total' => $this->machinesQuery($lineCode)->count(),
            'plan_total' => $plans->count(),
            'rows' => $rows,
            'rows_by_machine' => $this->groupRowsByMachine($rows),
            'pm_start_date' => $pmStart->format('Y-m-d'),
            'notifications_enabled' => $notificationsEnabled,
        ];
    }

    /**
     * Daftar tugas PM harian untuk man power preventive pada tanggal tertentu,
     * dikelompokkan berdasarkan line proses, serta menyertakan pekerjaan terlewat (carry-over).
     */
    public function dailyManpowerTasks(string $targetDateIso, ?string $lineCode = null, ?string $picFilter = null): array
    {
        $targetDate = Carbon::parse($targetDateIso)->startOfDay();
        $pmStart = $this->pmStartDate();

        if ($targetDate->lt($pmStart)) {
            return [
                'date_iso' => $targetDate->format('Y-m-d'),
                'date_label' => $targetDate->format('d-m-Y'),
                'is_active_period' => false,
                'notifications_enabled' => false,
                'pm_start_date' => $pmStart->format('Y-m-d'),
                'pm_start_label' => $pmStart->format('d-m-Y'),
                'total' => 0,
                'today_count' => 0,
                'overdue_count' => 0,
                'done_count' => 0,
                'estimated_hours' => 0.0,
                'groups' => [],
                'pics' => [],
            ];
        }

        $plans = $this->plansQuery($lineCode)->with('machine')->get();
        $allPics = $plans->pluck('pic_name')
            ->filter(fn ($p) => filled($p))
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($picFilter !== null && $picFilter !== '') {
            $plans = $plans->filter(fn (MaintenancePmPlan $p) => strcasecmp(trim((string) $p->pic_name), trim($picFilter)) === 0)->values();
        }

        $executions = $this->executionsQuery($lineCode, $pmStart, $targetDate)
            ->get()
            ->keyBy(fn ($e) => $e->maintenance_pm_plan_id.'|'.$e->scheduled_date->format('Y-m-d'));

        $tasksByLine = [];
        $todayCount = 0;
        $overdueCount = 0;
        $doneCount = 0;
        $totalHours = 0.0;

        $cursorMonth = $pmStart->copy()->startOfMonth();
        $targetMonthStart = $targetDate->copy()->startOfMonth();

        while ($cursorMonth->lte($targetMonthStart)) {
            $mStart = $cursorMonth->copy()->startOfMonth();
            $mEnd = $cursorMonth->copy()->endOfMonth();
            $scheduleMap = $this->buildBalancedMonthlySchedule($plans, $mStart, $mEnd);

            foreach ($plans as $plan) {
                $machine = $plan->machine;
                $lc = $machine?->line_code ?? ($lineCode ?? 'GENERAL');
                $dates = $scheduleMap[$plan->id] ?? [];

                foreach ($dates as $date) {
                    if ($date > $targetDate->format('Y-m-d')) {
                        continue;
                    }

                    $exec = $executions->get($plan->id.'|'.$date);
                    $isDone = $exec !== null && in_array($exec->status, ['selesai', 'tidak_dilakukan'], true);
                    $isToday = ($date === $targetDate->format('Y-m-d'));

                    // Pekerjaan sebelum targetDate yang sudah selesai tidak perlu di-carry-over.
                    if (! $isToday && $isDone) {
                        continue;
                    }

                    $isOverdue = ! $isToday;
                    if ($isToday) {
                        $todayCount++;
                    } else {
                        $overdueCount++;
                    }
                    if ($isDone) {
                        $doneCount++;
                    }
                    $totalHours += (float) $plan->estimated_hours;

                    $tasksByLine[$lc][] = [
                        'plan_id' => $plan->id,
                        'machine_id' => $machine?->id,
                        'machine_code' => $machine?->code ?? '-',
                        'machine_name' => $machine?->name ?? '-',
                        'line_code' => $lc,
                        'location' => $machine?->location ?? '',
                        'plan_name' => $plan->name,
                        'frequency' => $plan->frequency,
                        'pic_name' => $plan->pic_name ?? 'Teknisi Maintenance',
                        'estimated_hours' => (float) $plan->estimated_hours,
                        'checklist' => is_array($plan->checklist) ? $plan->checklist : [],
                        'scheduled_date_iso' => $date,
                        'scheduled_date' => Carbon::parse($date)->format('d-m-Y'),
                        'is_overdue' => $isOverdue,
                        'days_overdue' => $isOverdue ? Carbon::parse($date)->diffInDays($targetDate) : 0,
                        'status' => $exec?->status ?? ($isOverdue ? 'terlambat' : 'terjadwal'),
                        'is_done' => $isDone,
                    ];
                }
            }

            $cursorMonth->addMonth();
        }

        $orderedLines = array_values(array_unique(array_merge(self::LINE_CODES, array_keys($tasksByLine))));
        $groups = [];
        foreach ($orderedLines as $lc) {
            $items = $tasksByLine[$lc] ?? [];
            if ($items === []) {
                continue;
            }
            usort($items, function (array $a, array $b) {
                $ov = (int) $b['is_overdue'] <=> (int) $a['is_overdue'];
                if ($ov !== 0) {
                    return $ov;
                }
                $dt = strcmp($a['scheduled_date_iso'], $b['scheduled_date_iso']);

                return $dt !== 0 ? $dt : strcmp($a['machine_name'], $b['machine_name']);
            });

            $groups[] = [
                'line_code' => $lc,
                'total' => count($items),
                'overdue_count' => count(array_filter($items, fn ($i) => $i['is_overdue'])),
                'today_count' => count(array_filter($items, fn ($i) => ! $i['is_overdue'])),
                'done_count' => count(array_filter($items, fn ($i) => $i['is_done'])),
                'estimated_hours' => round(array_sum(array_column($items, 'estimated_hours')), 1),
                'items' => $items,
            ];
        }

        return [
            'date_iso' => $targetDate->format('Y-m-d'),
            'date_label' => $targetDate->format('d-m-Y'),
            'is_active_period' => true,
            'notifications_enabled' => true,
            'pm_start_date' => $pmStart->format('Y-m-d'),
            'pm_start_label' => $pmStart->format('d-m-Y'),
            'total' => $todayCount + $overdueCount,
            'today_count' => $todayCount,
            'overdue_count' => $overdueCount,
            'done_count' => $doneCount,
            'estimated_hours' => round($totalHours, 1),
            'groups' => $groups,
            'pics' => $allPics,
        ];
    }

    public function pmStartDate(): Carbon
    {
        return Carbon::parse((string) config('epindo.pm_start_date', '2026-12-15'))->startOfDay();
    }

    /**
     * Data checksheet siap cetak (dipisah per mesin) per 15 hari kerja,
     * hanya menampilkan jadwal yang BELUM diisi.
     *
     * @return array<string, mixed>
     */
    public function printSheets(?string $lineCode, int $year, int $month, ?string $taskDate = null, ?int $workPeriod = null, ?string $department = null): array
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $daysInMonth = (int) $periodStart->daysInMonth;
        $holidays = array_flip((array) config('epindo.national_holidays', []));

        $displayDays = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $d = Carbon::create($year, $month, $day);
            $iso = $d->format('Y-m-d');
            $isHoliday = isset($holidays[$iso]);
            $isSunday = $d->isSunday();
            $displayDays[] = [
                'day' => $day,
                'iso' => $iso,
                'is_sunday' => $isSunday,
                'is_saturday' => $d->isSaturday(),
                'is_holiday' => $isHoliday,
                'is_red' => $isSunday || $isHoliday,
            ];
        }

        $totalPeriods = 1;
        $workPeriod = 1;
        $displayDaySet = array_flip(array_column($displayDays, 'day'));

        $department = $department !== null && trim($department) !== '' ? trim($department) : null;
        $departments = MaintenanceMachine::query()
            ->where('is_active', true)
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();

        $summary = $this->summary($lineCode, $year, $month);
        $pmStartIso = $this->pmStartDate()->format('Y-m-d');
        $machinesMap = [];

        foreach ($summary['rows'] as $row) {
            if ($department !== null && strcasecmp((string) ($row['category'] ?? ''), $department) !== 0) {
                continue;
            }

            // Hilangkan jadwal yang sudah dilaksanakan/selesai dari tampilan print out.
            if ($row['execution_id'] !== null && in_array($row['status'], ['selesai', 'tidak_dilakukan'], true)) {
                continue;
            }

            // Jika filter tanggal diisi, tampilkan semua jadwal yang belum dikerjakan hingga tanggal tersebut (carry-over).
            if ($taskDate !== null && $taskDate !== '') {
                if ($row['scheduled_date_iso'] > $taskDate || $row['scheduled_date_iso'] < $pmStartIso) {
                    continue;
                }
            }

            $dayNum = (int) Carbon::parse($row['scheduled_date_iso'])->day;
            if (! isset($displayDaySet[$dayNum])) {
                continue;
            }

            $checklist = $row['checklist'] ?? [];
            if ($checklist === []) {
                continue;
            }

            $mKey = ($row['machine_id'] ?? 0).'|'.$row['machine_code'];
            if (! isset($machinesMap[$mKey])) {
                $machinesMap[$mKey] = [
                    'machine_id' => $row['machine_id'],
                    'machine_code' => $row['machine_code'],
                    'machine_name' => $row['machine_name'],
                    'line_code' => $row['line_code'],
                    'category' => $row['category'],
                    'location' => $row['location'],
                    'plans' => [],
                    'fillable_tasks' => [],
                ];
            }

            $planKey = (string) $row['plan_id'];
            if (! isset($machinesMap[$mKey]['plans'][$planKey])) {
                $machinesMap[$mKey]['plans'][$planKey] = [
                    'plan_id' => $row['plan_id'],
                    'plan_name' => $row['plan_name'],
                    'frequency' => $row['frequency'],
                    'freq_short' => $this->shortFrequency($row['frequency']),
                    'checklist' => $checklist,
                    'scheduled_days' => [],
                    'executed_days' => [],
                ];
            }

            $machinesMap[$mKey]['plans'][$planKey]['scheduled_days'][$dayNum] = true;
            $isExecuted = $row['execution_id'] !== null && in_array($row['status'], ['selesai', 'sebagian'], true);
            if ($isExecuted) {
                $machinesMap[$mKey]['plans'][$planKey]['executed_days'][$dayNum] = true;
            } else {
                $machinesMap[$mKey]['fillable_tasks'][] = [
                    'plan_id' => $row['plan_id'],
                    'plan_name' => $row['plan_name'],
                    'frequency' => $row['frequency'],
                    'scheduled_date_iso' => $row['scheduled_date_iso'],
                    'scheduled_date' => $row['scheduled_date'],
                    'items' => array_map(fn ($raw) => $this->parseChecklistLine((string) $raw), $checklist),
                ];
            }
        }

        $sheets = [];
        foreach ($machinesMap as $machine) {
            $items = [];
            $no = 1;
            foreach ($machine['plans'] as $plan) {
                foreach ($plan['checklist'] as $rawLine) {
                    $parsed = $this->parseChecklistLine((string) $rawLine);
                    $items[] = [
                        'no' => $no++,
                        'item' => $parsed['item'],
                        'metode' => $parsed['metode'],
                        'standar' => $parsed['standar'],
                        'input_type' => $parsed['input_type'],
                        'freq_short' => $plan['freq_short'],
                        'scheduled_days' => $plan['scheduled_days'],
                        'executed_days' => $plan['executed_days'],
                    ];
                }
            }

            if ($items === []) {
                continue;
            }

            $sheets[] = [
                'machine_code' => $machine['machine_code'],
                'machine_name' => $machine['machine_name'],
                'line_code' => $machine['line_code'],
                'category' => $machine['category'],
                'location' => $machine['location'],
                'items' => $items,
                'fillable_tasks' => $machine['fillable_tasks'],
            ];
        }

        usort($sheets, function (array $a, array $b) {
            $lc = strcmp($a['line_code'], $b['line_code']);

            return $lc !== 0 ? $lc : strcmp($a['machine_code'], $b['machine_code']);
        });

        return [
            'line_code' => $lineCode,
            'department' => $department,
            'departments' => $departments,
            'year' => $year,
            'month' => $month,
            'task_date' => $taskDate,
            'work_period' => $workPeriod,
            'total_periods' => $totalPeriods,
            'display_days' => $displayDays,
            'sheets' => $sheets,
            'signatories' => $this->mtcSignatories(),
        ];
    }

    private function shortFrequency(string $frequency): string
    {
        return match ($frequency) {
            'Harian' => '1 hr',
            'Mingguan' => '1 mgg',
            '2 Mingguan' => '2 mgg',
            'Bulanan' => '1 bln',
            'Triwulan' => '3 bln',
            'Tahunan' => '1 thn',
            default => $frequency,
        };
    }

    /**
     * @return array{item: string, metode: string, standar: string, input_type: string}
     */
    private function parseChecklistLine(string $line): array
    {
        $parts = array_map('trim', explode('|', $line));
        $item = $parts[0] ?? $line;
        $metode = 'Visual';
        $standar = 'OK';
        $inputType = 'OK/NG';

        foreach (array_slice($parts, 1) as $part) {
            if (stripos($part, 'Metode:') === 0) {
                $metode = trim(substr($part, 7)) ?: '-';
            } elseif (stripos($part, 'Standar:') === 0) {
                $standar = trim(substr($part, 8)) ?: '-';
            } elseif (stripos($part, 'Input:') === 0) {
                $inputType = trim(substr($part, 6)) ?: 'OK/NG';
            }
        }

        return [
            'item' => $item,
            'metode' => $metode,
            'standar' => $standar,
            'input_type' => $inputType,
        ];
    }

    /**
     * Rekap temuan (tidak normalitas) per mesin — untuk preventive action.
     */
    public function findingsRecap(?string $lineCode, int $year, int $month): array
    {
        $summary = $this->summary($lineCode, $year, $month);

        return collect($summary['rows'])
            ->filter(fn ($r) => filled($r['findings']))
            ->groupBy('machine_name')
            ->map(fn ($items, $machine) => [
                'machine_name' => $machine,
                'line_code' => $items->first()['line_code'],
                'total_findings' => $items->count(),
                'total_hours' => round($items->sum('actual_hours'), 2),
                'items' => $items->values(),
            ])
            ->sortByDesc('total_findings')
            ->values()
            ->all();
    }

    /**
     * Daftar mesin + jumlah rencana PM-nya (untuk form input).
     */
    public function machines(?string $lineCode): Collection
    {
        return $this->machinesQuery($lineCode)
            ->withCount(['pmPlans' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('line_code')
            ->orderBy('code')
            ->get();
    }

    /**
     * Daftar rencana PM aktif.
     */
    public function plans(?string $lineCode): Collection
    {
        return $this->plansQuery($lineCode)
            ->with('machine')
            ->orderBy('maintenance_machine_id')
            ->orderBy('name')
            ->get();
    }

    /**
     * Daftar eksekusi dalam periode.
     */
    public function executions(?string $lineCode, int $year, int $month): Collection
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        return $this->executionsQuery($lineCode, $periodStart, $periodEnd)
            ->with(['machine', 'plan'])
            ->orderByDesc('scheduled_date')
            ->get();
    }

    private function groupRowsByMachine(array $rows): array
    {
        return collect($rows)
            ->groupBy('machine_name')
            ->map(fn ($items, $machine) => [
                'machine_name' => $machine,
                'machine_code' => $items->first()['machine_code'],
                'line_code' => $items->first()['line_code'],
                'category' => $items->first()['category'],
                'location' => $items->first()['location'],
                'scheduled_total' => $items->count(),
                'done_total' => $items->filter(fn ($r) => $r['execution_id'] !== null)->count(),
                'late_total' => $items->filter(fn ($r) => $r['status'] === 'terlambat' && $r['execution_id'] === null)->count(),
                'pending_total' => $items->filter(fn ($r) => $r['status'] === 'terjadwal')->count(),
                'findings_count' => $items->filter(fn ($r) => filled($r['findings']))->count(),
                'actual_hours' => round($items->sum('actual_hours'), 2),
                'downtime_hours' => round($items->sum('downtime_hours'), 2),
                'items' => $items->values(),
            ])
            ->sortByDesc('late_total')
            ->values()
            ->all();
    }

    private function machinesQuery(?string $lineCode)
    {
        $query = MaintenanceMachine::query()->where('is_active', true);

        if ($lineCode) {
            $query->where('line_code', $lineCode);
        }

        return $query;
    }

    /**
     * Sinkronkan % PM completion ke KPI MNT-01 (Preventive Maintenance Completion).
     *
     * KPI MNT-01 bersifat plant-level (tanpa production_line), sehingga nilai
     * yang dipakai adalah agregat seluruh line. Realisasi yang sudah berstatus
     * "Disetujui" tidak ditimpa agar hasil persetujuan tetap sah.
     *
     * @return array<string, mixed>
     */
    public function syncKpiActual(int $year, int $month, bool $force = false): array
    {
        $kpi = Kpi::query()
            ->where('code', 'MNT-01')
            ->where('is_active', true)
            ->first();

        if (! $kpi) {
            return ['updated' => false, 'message' => 'KPI MNT-01 tidak ditemukan.'];
        }

        $period = KpiPeriod::firstOrCreate(
            ['year' => $year, 'month' => $month],
            ['status' => PeriodStatus::Open]
        );

        $summary = $this->summary(null, $year, $month);
        $value = (float) $summary['completion_pct'];

        $actual = KpiActual::firstOrNew([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
        ]);

        if ($actual->exists && $actual->status === ActualStatus::Approved && ! $force) {
            return [
                'updated' => false,
                'message' => 'Realisasi KPI MNT-01 periode '.$period->label.' sudah disetujui dan tidak ditimpa.',
                'value' => $actual->actual_value !== null ? (float) $actual->actual_value : null,
            ];
        }

        $actual->fill([
            'actual_value' => $value,
            'note' => sprintf(
                'Otomatis dari modul Preventive Maintenance: %d/%d PM selesai (%.2f%%) — %s',
                $summary['done_total'],
                $summary['scheduled_total'],
                $value,
                now()->locale('id')->translatedFormat('d M Y H:i')
            ),
            'source' => 'pm_module',
            'status' => ActualStatus::Draft,
            'submitted_by' => null,
            'submitted_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ]);
        $actual->save();

        return [
            'updated' => true,
            'message' => sprintf(
                'KPI MNT-01 periode %s diperbarui menjadi %.2f%% (%d/%d PM selesai).',
                $period->label,
                $value,
                $summary['done_total'],
                $summary['scheduled_total']
            ),
            'value' => $value,
        ];
    }

    private function plansQuery(?string $lineCode)
    {
        $query = MaintenancePmPlan::query()
            ->where('maintenance_pm_plans.is_active', true)
            ->where('maintenance_pm_plans.name', 'not like', 'Autonomous Check:%')
            ->whereHas('machine', fn ($q) => $q->where('maintenance_machines.is_active', true));

        if ($lineCode) {
            $query->whereHas('machine', fn ($q) => $q->where('maintenance_machines.line_code', $lineCode));
        }

        return $query;
    }

    /**
     * Menyusun jadwal PM bulanan yang merata di hari kerja Senin–Sabtu (kecuali libur nasional).
     * Pekerjaan preventive dengan beban berat dijadwalkan pada hari Sabtu.
     *
     * @return array<int, array<int, string>>
     */
    private function buildBalancedMonthlySchedule(Collection $plans, Carbon $periodStart, Carbon $periodEnd): array
    {
        $holidays = array_flip((array) config('epindo.national_holidays', []));
        $pmStart = $this->pmStartDate();
        $workdays = [];
        $weekdaysMonFri = [];
        $saturdays = [];
        $weeks = [];

        for ($d = $periodStart->copy(); $d->lte($periodEnd); $d->addDay()) {
            $iso = $d->format('Y-m-d');
            if ($d->lt($pmStart) || $d->isSunday() || isset($holidays[$iso])) {
                continue;
            }
            $workdays[] = $iso;
            $weekKey = $d->isoWeekYear.'-'.str_pad((string) $d->isoWeek, 2, '0', STR_PAD_LEFT);
            if ($d->isSaturday()) {
                $saturdays[] = $iso;
                $weeks[$weekKey]['sat'][] = $iso;
            } else {
                $weekdaysMonFri[] = $iso;
                $weeks[$weekKey]['mon_fri'][] = $iso;
            }
            $weeks[$weekKey]['all'][] = $iso;
        }

        if ($workdays === []) {
            return [];
        }

        $dailyLoad = array_fill_keys($workdays, 0.0);
        $weekList = array_values($weeks);
        $weekCount = count($weekList);
        $month = (int) $periodStart->month;

        $sortedPlans = $plans->sort(function (MaintenancePmPlan $a, MaintenancePmPlan $b) {
            // Prioritaskan rencana yang hanya boleh Senin-Jumat (pengukuran saat mesin berjalan) lebih dulu,
            // lalu urutkan dari beban kerja terbesar agar distribusi Senin-Sabtu benar-benar merata.
            $runCmp = (int) $this->requiresRunningMeasurement($b) <=> (int) $this->requiresRunningMeasurement($a);
            if ($runCmp !== 0) {
                return $runCmp;
            }
            $weightCmp = $this->planWorkload($b) <=> $this->planWorkload($a);

            return $weightCmp !== 0 ? $weightCmp : ($a->id <=> $b->id);
        });

        $schedule = [];
        foreach ($sortedPlans as $plan) {
            $weight = $this->planWorkload($plan);
            $monFriOnly = $this->requiresRunningMeasurement($plan);
            $dates = [];

            switch ($plan->frequency) {
                case 'Harian':
                    $dates = $workdays;
                    foreach ($dates as $dt) {
                        $dailyLoad[$dt] += $weight;
                    }
                    break;

                case 'Mingguan':
                    foreach ($weekList as $wk) {
                        $candidates = $monFriOnly
                            ? ($wk['mon_fri'] !== [] ? $wk['mon_fri'] : $wk['all'])
                            : $wk['all'];
                        $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                        if ($chosen !== null) {
                            $dates[] = $chosen;
                            $dailyLoad[$chosen] += $weight;
                        }
                    }
                    break;

                case '2 Mingguan':
                    $startOffset = $plan->id % 2;
                    $targetWeekIndices = [];
                    for ($wi = $startOffset; $wi < $weekCount; $wi += 2) {
                        $targetWeekIndices[] = $wi;
                    }
                    if ($targetWeekIndices === [] && $weekCount > 0) {
                        $targetWeekIndices = [0];
                    }
                    foreach ($targetWeekIndices as $wi) {
                        $wk = $weekList[$wi];
                        $candidates = $monFriOnly
                            ? ($wk['mon_fri'] !== [] ? $wk['mon_fri'] : $wk['all'])
                            : $wk['all'];
                        $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                        if ($chosen !== null) {
                            $dates[] = $chosen;
                            $dailyLoad[$chosen] += $weight;
                        }
                    }
                    break;

                case 'Triwulan':
                    if ((($month - 1) % 3) === ($plan->id % 3)) {
                        $candidates = $monFriOnly
                            ? ($weekdaysMonFri !== [] ? $weekdaysMonFri : $workdays)
                            : $workdays;
                        $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                        if ($chosen !== null) {
                            $dates[] = $chosen;
                            $dailyLoad[$chosen] += $weight;
                        }
                    }
                    break;

                case 'Tahunan':
                    if (((($plan->id - 1) % 12) + 1) === $month) {
                        $candidates = $monFriOnly
                            ? ($weekdaysMonFri !== [] ? $weekdaysMonFri : $workdays)
                            : $workdays;
                        $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                        if ($chosen !== null) {
                            $dates[] = $chosen;
                            $dailyLoad[$chosen] += $weight;
                        }
                    }
                    break;

                case 'Bulanan':
                default:
                    $candidates = $monFriOnly
                        ? ($weekdaysMonFri !== [] ? $weekdaysMonFri : $workdays)
                        : $workdays;
                    $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                    if ($chosen !== null) {
                        $dates[] = $chosen;
                        $dailyLoad[$chosen] += $weight;
                    }
                    break;
            }

            $schedule[$plan->id] = $dates;
        }

        return $schedule;
    }

    /**
     * Cek apakah rencana PM membutuhkan pengukuran saat mesin berjalan (harus dijadwalkan Senin–Jumat).
     */
    private function requiresRunningMeasurement(MaintenancePmPlan $plan): bool
    {
        if ($plan->frequency === 'Harian') {
            return false;
        }

        $checklist = is_array($plan->checklist) ? $plan->checklist : [];
        foreach ($checklist as $rawLine) {
            $line = (string) $rawLine;
            if (stripos($line, 'Input: Angka') !== false) {
                return true;
            }
            if (preg_match('/\b(thermo\s*gun|tang\s*ampere|clamp\s*meter|avometer|multimeter|tachometer|vibrometer|pressure\s*gauge|ukur|pengukuran|ampere|volt|tegangan|temperatur|suhu|tekanan|rpm|running|beroperasi|mesin\s*berjalan)\b/i', $line)) {
                return true;
            }
        }

        $haystack = $plan->name.' '.($plan->machine?->name ?? '');

        return (bool) preg_match('/\b(ukur|pengukuran|ampere|temperatur|tekanan|running|beroperasi|mesin\s*berjalan)\b/i', $haystack);
    }

    private function planWorkload(MaintenancePmPlan $plan): float
    {
        $itemCount = is_array($plan->checklist) ? count($plan->checklist) : 0;

        return max(0.5, (float) $plan->estimated_hours) + ($itemCount * 0.15);
    }

    /**
     * @param  array<int, string>  $candidates
     * @param  array<string, float>  $dailyLoad
     */
    private function pickLeastLoadedDay(array $candidates, array $dailyLoad): ?string
    {
        $bestDate = null;
        $bestLoad = INF;

        foreach ($candidates as $date) {
            $load = $dailyLoad[$date] ?? 0.0;
            if ($load < $bestLoad) {
                $bestLoad = $load;
                $bestDate = $date;
            }
        }

        return $bestDate;
    }

    private function executionsQuery(?string $lineCode, Carbon $start, Carbon $end)
    {
        $query = MaintenancePmExecution::query()
            ->whereBetween('scheduled_date', [$start->format('Y-m-d'), $end->format('Y-m-d')]);

        if ($lineCode) {
            $query->where('line_code', $lineCode);
        }

        return $query;
    }

    /**
     * Master Schedule Preventive Maintenance 1 Tahun (Jan–Des).
     * Mengembalikan daftar mesin beserta status tiap bulan (persentase item selesai).
     */
    public function masterSchedule(int $year, ?string $lineCode = null, ?string $department = null): array
    {
        $department = $department !== null && trim($department) !== '' ? trim($department) : null;

        $machines = MaintenanceMachine::query()
            ->where('is_active', true)
            ->when($lineCode, fn ($q) => $q->where('line_code', $lineCode))
            ->when($department, fn ($q) => $q->whereRaw('LOWER(category) = ?', [mb_strtolower($department)]))
            ->with(['pmPlans' => fn ($q) => $q->where('is_active', true)->orderBy('id')])
            ->orderBy('line_code')
            ->orderBy('name')
            ->get();

        $yearStart = Carbon::create($year, 1, 1)->startOfYear();
        $yearEnd = Carbon::create($year, 12, 31)->endOfYear();

        $executions = $this->executionsQuery($lineCode, $yearStart, $yearEnd)
            ->get()
            ->keyBy(fn ($e) => $e->maintenance_pm_plan_id.'|'.$e->scheduled_date->format('Y-m-d'));

        $allPlans = $machines->pluck('pmPlans')->flatten(1);
        $monthlyMaps = [];
        for ($m = 1; $m <= 12; $m++) {
            $mStart = Carbon::create($year, $m, 1)->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $monthlyMaps[$m] = $this->buildBalancedMonthlySchedule($allPlans, $mStart, $mEnd);
        }

        $rows = [];
        $no = 1;
        foreach ($machines as $machine) {
            $plans = $machine->pmPlans;
            if ($plans->isEmpty()) {
                continue;
            }

            $monthsData = [];
            $yearScheduled = 0;
            $yearDone = 0.0;

            for ($m = 1; $m <= 12; $m++) {
                $scheduledCount = 0;
                $doneWeight = 0.0;

                foreach ($plans as $plan) {
                    $dates = $monthlyMaps[$m][$plan->id] ?? [];
                    foreach ($dates as $date) {
                        $scheduledCount++;
                        $exec = $executions->get($plan->id.'|'.$date);
                        if ($exec !== null) {
                            if ($exec->status === 'selesai') {
                                $doneWeight += 1.0;
                            } elseif ($exec->status === 'sebagian') {
                                $doneWeight += 0.5;
                            }
                        }
                    }
                }

                $pct = $scheduledCount > 0 ? round(min(100.0, ($doneWeight / $scheduledCount) * 100), 1) : null;
                $monthsData[$m] = [
                    'scheduled' => $scheduledCount,
                    'done' => $doneWeight,
                    'pct' => $pct,
                ];
                $yearScheduled += $scheduledCount;
                $yearDone += $doneWeight;
            }

            $freqs = $plans->pluck('frequency')->unique()->implode(', ');
            $yearPct = $yearScheduled > 0 ? round(($yearDone / $yearScheduled) * 100, 1) : 0.0;

            $rows[] = [
                'no' => $no++,
                'machine_id' => $machine->id,
                'machine_code' => $machine->code,
                'machine_name' => $machine->name,
                'line_code' => $machine->line_code,
                'category' => $machine->category ?? 'Produksi',
                'months' => $monthsData,
                'year_scheduled' => $yearScheduled,
                'year_done' => $yearDone,
                'year_pct' => $yearPct,
                'keterangan' => $freqs.' ('.rtrim(rtrim(number_format($yearDone, 1, '.', ''), '0'), '.').'/'.$yearScheduled.' selesai)',
            ];
        }

        $departments = MaintenanceMachine::query()
            ->where('is_active', true)
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values()
            ->all();

        return [
            'year' => $year,
            'line_code' => $lineCode,
            'department' => $department,
            'departments' => $departments,
            'rows' => $rows,
            'signatories' => $this->mtcSignatories(),
        ];
    }

    /**
     * Ambil nama penandatangan MTC (Leader, Supervisor, Manager) dari data kekaryawanan project_epindo.
     *
     * @return array{leader: array{name: string, nik: string, title: string}, supervisor: array{name: string, nik: string, title: string}, manager: array{name: string, nik: string, title: string}}
     */
    public function mtcSignatories(): array
    {
        $defaults = [
            'leader' => ['name' => 'PARMIN', 'nik' => '1069', 'title' => 'Leader MTC'],
            'supervisor' => ['name' => 'NIZAR EFFENDI', 'nik' => '722', 'title' => 'Supervisor MTC'],
            'manager' => ['name' => 'KASMIN GURNING', 'nik' => '1587', 'title' => 'Manager MTC'],
        ];

        try {
            $employees = DB::connection('epindo_master')
                ->table('karyawan_all')
                ->where('divisi', 'MAINTENANCE')
                ->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereNotIn('status', ['RESIGN', 'KELUAR', 'NONAKTIF']);
                })
                ->orderBy('id')
                ->get(['nik', 'nama', 'jabatan', 'lane']);

            if ($employees->isEmpty()) {
                return $defaults;
            }

            $leader = $employees->first(fn ($e) => stripos((string) $e->jabatan, 'LEADER') !== false)
                ?? $employees->first(fn ($e) => stripos((string) $e->jabatan, 'SENIOR OPERATOR') !== false && stripos((string) $e->lane, 'PREVENTIVE') !== false)
                ?? $employees->first(fn ($e) => stripos((string) $e->jabatan, 'SENIOR OPERATOR') !== false);

            $supervisor = $employees->first(fn ($e) => strtoupper((string) $e->jabatan) === 'SUPERVISOR' && stripos((string) $e->lane, 'PREVENTIVE') !== false)
                ?? $employees->first(fn ($e) => strtoupper((string) $e->jabatan) === 'SUPERVISOR');

            $manager = $employees->first(fn ($e) => strtoupper((string) $e->jabatan) === 'MANAGER');

            if ($leader) {
                $defaults['leader']['name'] = trim((string) $leader->nama);
                $defaults['leader']['nik'] = (string) ($leader->nik ?? '-');
            }
            if ($supervisor) {
                $defaults['supervisor']['name'] = trim((string) $supervisor->nama);
                $defaults['supervisor']['nik'] = (string) ($supervisor->nik ?? '-');
            }
            if ($manager) {
                $defaults['manager']['name'] = trim((string) $manager->nama);
                $defaults['manager']['nik'] = (string) ($manager->nik ?? '-');
            }
        } catch (\Throwable) {
            // Gunakan fallback default jika koneksi epindo_master tidak tersedia
        }

        return $defaults;
    }

    /**
     * Riwayat kerusakan, perbaikan, dan pemakaian sparepart mesin dari tabel project_epindo (`mtc_mesin` + `listmesin_mtc`).
     */
    public function machineHistory(?string $lineCode = null, ?int $machineId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $records = [];
        $machines = [];
        $error = null;

        try {
            $m = DB::connection('epindo_master');

            $machines = $m->table('listmesin_mtc as lm')
                ->whereIn('lm.id', function ($sub) {
                    $sub->select('id_mesin')->from('mtc_mesin')->whereNotNull('id_mesin')->where('id_mesin', '>', 0);
                })
                ->when($lineCode, function ($q) use ($lineCode) {
                    $erpLine = $lineCode === 'PHC' ? 'PHC1' : $lineCode;
                    $q->whereRaw('UPPER(lm.line) = ?', [$erpLine]);
                })
                ->orderBy('lm.line')
                ->orderBy('lm.nama_mesin')
                ->get(['lm.id', 'lm.nama_mesin', 'lm.line'])
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'nama_mesin' => trim((string) $row->nama_mesin),
                    'line' => strtoupper((string) $row->line) === 'PHC1' ? 'PHC' : strtoupper((string) $row->line),
                ])
                ->all();

            $query = $m->table('mtc_mesin as m')
                ->leftJoin('listmesin_mtc as lm', 'lm.id', '=', 'm.id_mesin')
                ->leftJoin('karyawan_all as k', 'k.id', '=', 'm.id_pic')
                ->select([
                    'm.id',
                    'm.id_mesin',
                    'm.tgl',
                    'm.tipe',
                    'm.masalah',
                    'm.penyebab',
                    'm.perbaikan',
                    'm.hasil_perbaikan',
                    'm.sparepart',
                    'm.jml_sparepart',
                    'm.tgl_mulai',
                    'm.jam_mulai',
                    'm.tgl_selesai',
                    'm.jam_selesai',
                    'm.status',
                    'lm.nama_mesin',
                    'lm.type_mesin',
                    'lm.line',
                    'k.nama as pic_nama',
                ])
                ->orderByDesc('m.tgl')
                ->orderByDesc('m.id');

            if ($lineCode) {
                $erpLine = $lineCode === 'PHC' ? 'PHC1' : $lineCode;
                $query->whereRaw('UPPER(lm.line) = ?', [$erpLine]);
            }
            if ($machineId && $machineId > 0) {
                $query->where('m.id_mesin', $machineId);
            }
            if ($dateFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $query->whereDate('m.tgl', '>=', $dateFrom);
            }
            if ($dateTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $query->whereDate('m.tgl', '<=', $dateTo);
            }

            $rows = $query->limit(200)->get();

            foreach ($rows as $row) {
                $rawLine = strtoupper(trim((string) ($row->line ?? '')));
                $line = $rawLine === 'PHC1' ? 'PHC' : ($rawLine !== '' ? $rawLine : '-');
                $durationHours = null;
                if ($row->tgl_mulai && $row->jam_mulai && $row->tgl_selesai && $row->jam_selesai) {
                    try {
                        $s = Carbon::parse(substr((string) $row->tgl_mulai, 0, 10).' '.trim((string) $row->jam_mulai));
                        $e = Carbon::parse(substr((string) $row->tgl_selesai, 0, 10).' '.trim((string) $row->jam_selesai));
                        $sec = $s->diffInSeconds($e, false);
                        if ($sec >= 0) {
                            $durationHours = round($sec / 3600, 2);
                        }
                    } catch (\Throwable) {
                        $durationHours = null;
                    }
                }

                $records[] = [
                    'id' => (int) $row->id,
                    'tgl' => $row->tgl ? substr((string) $row->tgl, 0, 10) : '-',
                    'line' => $line,
                    'id_mesin' => (int) ($row->id_mesin ?? 0),
                    'nama_mesin' => trim((string) ($row->nama_mesin ?? '')) ?: ('Mesin #'.($row->id_mesin ?? 0)),
                    'type_mesin' => trim((string) ($row->type_mesin ?? '')) ?: '-',
                    'tipe' => $row->tipe ?? '-',
                    'masalah' => $row->masalah ?? '-',
                    'penyebab' => $row->penyebab ?? '-',
                    'perbaikan' => $row->perbaikan ?? '-',
                    'hasil_perbaikan' => $row->hasil_perbaikan ?? '-',
                    'sparepart' => $row->sparepart ?? '-',
                    'jml_sparepart' => (int) ($row->jml_sparepart ?? 0),
                    'status' => $row->status ?? '-',
                    'pic_name' => trim((string) ($row->pic_nama ?? '')) ?: '-',
                    'duration_hours' => $durationHours,
                ];
            }
        } catch (\Throwable $e) {
            \Log::warning('PM machineHistory error: '.$e->getMessage());
            $error = 'Tidak dapat terhubung ke database project_epindo.';
        }

        return [
            'records' => $records,
            'machines' => $machines,
            'error' => $error,
        ];
    }
}
