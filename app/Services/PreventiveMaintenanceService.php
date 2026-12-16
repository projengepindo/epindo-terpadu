<?php

namespace App\Services;

use App\Enums\ActualStatus;
use App\Enums\PeriodStatus;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\MachineSparepartMovement;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmExecutionItem;
use App\Models\MaintenancePmPlan;
use App\Models\MaintenancePmSchedule;
use App\Models\RepairOrder;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
    public const LINE_CODES = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN', 'GOLD', 'GENERAL'];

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
        $pmEnd = $this->pmEndDate();
        $notificationsEnabled = $today->gte($pmStart) && $today->lte($pmEnd);
        $scheduleMap = $this->buildBalancedMonthlySchedule($plans, $periodStart, $periodEnd);
        $persistedSchedules = $this->persistedSchedulesMap($plans, $periodStart, $periodEnd);

        foreach ($plans as $plan) {
            $machine = $plan->machine;
            $dates = $scheduleMap[$plan->id] ?? [];

            foreach ($dates as $date) {
                $scheduledTotal++;
                $exec = $executions->get($plan->id.'|'.$date);
                $sched = $persistedSchedules->get($plan->id.'|'.$date);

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
                    'schedule_id' => $sched?->id,
                    'schedule_source' => $sched?->source ?? 'auto',
                    'requires_running' => $sched ? (bool) $sched->requires_running : $this->requiresRunningMeasurement($plan),
                    'machine_id' => $machine?->id,
                    'machine_code' => $machine?->code ?? '-',
                    'machine_name' => $machine?->name ?? '-',
                    'line_code' => $machine?->line_code ?? ($lineCode ?? '-'),
                    'category' => $machine?->category ?? '-',
                    'location' => $machine?->location ?? '-',
                    'plan_name' => $plan->name,
                    'frequency' => $plan->frequency,
                    'pic_name' => $sched?->pic_name ?: ($plan->pic_name ?? '-'),
                    'estimated_hours' => $sched ? (float) $sched->estimated_hours : (float) $plan->estimated_hours,
                    'schedule_notes' => $sched?->notes,
                    'checklist' => is_array($plan->checklist) ? $plan->checklist : [],
                    'scheduled_date' => Carbon::parse($date)->format('d-m-Y'),
                    'scheduled_date_iso' => $date,
                    'execution_date' => $exec?->execution_date?->format('d-m-Y'),
                    'status' => $status,
                    'executor_name' => $exec?->executor_name,
                    'verified_by' => $exec?->verified_by,
                    'checklist_result' => is_array($exec?->checklist_result) ? $exec->checklist_result : [],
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
            'pm_end_date' => $pmEnd->format('Y-m-d'),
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
        $pmEnd = $this->pmEndDate();

        if ($targetDate->lt($pmStart) || $targetDate->gt($pmEnd)) {
            return [
                'date_iso' => $targetDate->format('Y-m-d'),
                'date_label' => $targetDate->format('d-m-Y'),
                'is_active_period' => false,
                'notifications_enabled' => false,
                'pm_start_date' => $pmStart->format('Y-m-d'),
                'pm_start_label' => $pmStart->format('d-m-Y'),
                'pm_end_date' => $pmEnd->format('Y-m-d'),
                'pm_end_label' => $pmEnd->format('d-m-Y'),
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
        $persistedSchedules = $this->persistedSchedulesMap($plans, $pmStart, $targetDate);

        $allPics = $plans->pluck('pic_name')
            ->merge($persistedSchedules->pluck('pic_name'))
            ->filter(fn ($p) => filled($p))
            ->map(fn ($p) => trim((string) $p))
            ->unique()
            ->sort()
            ->values()
            ->all();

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

                    $sched = $persistedSchedules->get($plan->id.'|'.$date);
                    $effectivePic = trim((string) ($sched?->pic_name ?: ($plan->pic_name ?? 'Teknisi Maintenance')));
                    if ($picFilter !== null && $picFilter !== '' && strcasecmp($effectivePic, trim($picFilter)) !== 0) {
                        continue;
                    }

                    $exec = $executions->get($plan->id.'|'.$date);
                    $isDone = $exec !== null && in_array($exec->status, ['selesai', 'terlambat', 'tidak_dilakukan'], true);
                    $isToday = ($date === $targetDate->format('Y-m-d'));

                    // Pekerjaan sebelum targetDate yang sudah selesai tidak perlu di-carry-over.
                    if (! $isToday && $isDone) {
                        continue;
                    }

                    $effectiveHours = $sched ? (float) $sched->estimated_hours : (float) $plan->estimated_hours;
                    $isOverdue = ! $isToday;
                    if ($isToday) {
                        $todayCount++;
                    } else {
                        $overdueCount++;
                    }
                    if ($isDone) {
                        $doneCount++;
                    }
                    $totalHours += $effectiveHours;

                    $tasksByLine[$lc][] = [
                        'plan_id' => $plan->id,
                        'schedule_id' => $sched?->id,
                        'machine_id' => $machine?->id,
                        'machine_code' => $machine?->code ?? '-',
                        'machine_name' => $machine?->name ?? '-',
                        'line_code' => $lc,
                        'location' => $machine?->location ?? '',
                        'plan_name' => $plan->name,
                        'frequency' => $plan->frequency,
                        'pic_name' => $effectivePic,
                        'estimated_hours' => $effectiveHours,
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
            'pm_end_date' => $pmEnd->format('Y-m-d'),
            'pm_end_label' => $pmEnd->format('d-m-Y'),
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
        $configured = Carbon::parse((string) config('epindo.pm_start_date', '2027-01-01'))->startOfDay();
        if (Schema::hasTable('maintenance_pm_schedules')) {
            $minSched = MaintenancePmSchedule::query()->min('scheduled_date');
            if ($minSched) {
                $minCarbon = Carbon::parse($minSched)->startOfDay();
                if ($minCarbon->lt($configured)) {
                    return $minCarbon;
                }
            }
        }

        return $configured;
    }

    public function pmEndDate(): Carbon
    {
        $configured = Carbon::parse((string) config('epindo.pm_end_date', '2027-12-31'))->startOfDay();
        if (Schema::hasTable('maintenance_pm_schedules')) {
            $maxSched = MaintenancePmSchedule::query()->max('scheduled_date');
            if ($maxSched) {
                $maxCarbon = Carbon::parse($maxSched)->startOfDay();
                if ($maxCarbon->gt($configured)) {
                    return $maxCarbon;
                }
            }
        }

        return $configured;
    }

    /**
     * Daftar hari libur nasional Indonesia + cuti bersama dari sistem HRD (project_epindo.kalender_kerja & cuti_bersama)
     * + tanggal tambahan dari aturan user.
     *
     * @param  array<int, string>  $extraExcluded
     * @return array<string, string> Map YYYY-MM-DD => keterangan
     */
    public function holidayDates(Carbon $start, Carbon $end, array $extraExcluded = []): array
    {
        $map = [];
        foreach ((array) config('epindo.national_holidays', []) as $iso) {
            if (is_string($iso) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) === 1) {
                $map[$iso] = 'Libur Nasional Indonesia';
            }
        }

        // Ambil cuti bersama & hari libur resmi dari sistem HRD (project_epindo) secara read-only.
        if ($this->canQueryMaster()) {
            $cacheKey = 'pm.hrd_holidays.'.$start->format('Y').'_'.$end->format('Y');
            $hrdHolidays = Cache::remember($cacheKey, 600, function () use ($start, $end): array {
                $found = [];
                try {
                    $conn = DB::connection('epindo_master');
                    $yStart = $start->copy()->startOfYear()->format('Y-m-d');
                    $yEnd = $end->copy()->endOfYear()->format('Y-m-d');

                    // 1. kalender_kerja: ambil baris libur dengan jenis_libur (cuti bersama, nasional, keagamaan, dll.)
                    if ($conn->getSchemaBuilder()->hasTable('kalender_kerja')) {
                        $rows = $conn->table('kalender_kerja')
                            ->where('status', 'libur')
                            ->whereNotNull('jenis_libur')
                            ->where('jenis_libur', '!=', '')
                            ->whereDate('tanggal', '>=', $yStart)
                            ->whereDate('tanggal', '<=', $yEnd)
                            ->get(['tanggal', 'jenis_libur', 'keterangan']);

                        foreach ($rows as $row) {
                            $iso = substr((string) $row->tanggal, 0, 10);
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) === 1) {
                                $label = trim((string) ($row->keterangan ?: $row->jenis_libur ?: 'Libur HRD'));
                                $found[$iso] = 'HRD: '.$label;
                            }
                        }
                    }

                    // 2. cuti_bersama: rentang tgl_mulai..tgl_selesai (maks 31 hari agar aman dari data test)
                    if ($conn->getSchemaBuilder()->hasTable('cuti_bersama')) {
                        $cbRows = $conn->table('cuti_bersama')
                            ->whereNotNull('tgl_mulai')
                            ->whereNotNull('tgl_selesai')
                            ->get(['tgl_mulai', 'tgl_selesai', 'keterangan']);

                        foreach ($cbRows as $cb) {
                            $s = Carbon::parse(substr((string) $cb->tgl_mulai, 0, 10))->startOfDay();
                            $e = Carbon::parse(substr((string) $cb->tgl_selesai, 0, 10))->startOfDay();
                            if ($e->lt($s) || $s->diffInDays($e) > 31) {
                                continue;
                            }
                            $label = trim((string) ($cb->keterangan ?: 'Cuti Bersama HRD'));
                            for ($cur = $s->copy(); $cur->lte($e); $cur->addDay()) {
                                $iso = $cur->format('Y-m-d');
                                if ($iso >= $yStart && $iso <= $yEnd) {
                                    $found[$iso] = 'HRD Cuti Bersama: '.$label;
                                }
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    \Log::warning('PM holidayDates HRD sync warning: '.$e->getMessage());
                }

                return $found;
            });

            foreach ($hrdHolidays as $iso => $lbl) {
                $map[$iso] = $lbl;
            }
        }

        foreach ($extraExcluded as $iso) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) === 1) {
                $map[$iso] = 'Aturan User (Libur Tambahan)';
            }
        }

        return $map;
    }

    /**
     * Generate schedule Preventive Maintenance untuk rentang tanggal yang BELUM terlewati.
     *
     * Aturan dasar:
     * 1. Hari kerja Senin s/d Sabtu (kecuali Minggu).
     * 2. PM yang memerlukan pengukuran saat mesin hidup dijadwalkan Senin s/d Jumat.
     * 3. Mengikuti kalender libur Indonesia + cuti bersama sistem HRD (+ tanggal libur tambahan dari aturan user).
     * 4. Pekerjaan disusun merata setiap hari kerja (load balancing).
     * 5. Waktu pelaksanaan maksimum 0.5 jam (30 menit) per mesin.
     * 6. Data hasil realisasi (`maintenance_pm_executions`) TIDAK tersentuh / tetap aman.
     *
     * @return array<string, mixed>
     */
    public function generateSchedule(
        string $startDateIso,
        string $endDateIso,
        ?string $lineCode,
        ?string $customRules,
        int $userId,
        ?Carbon $referenceDate = null
    ): array {
        $today = ($referenceDate ?? Carbon::now())->startOfDay();
        $start = Carbon::parse($startDateIso)->startOfDay();
        $end = Carbon::parse($endDateIso)->startOfDay();

        if ($start->lt($today)) {
            throw new \InvalidArgumentException('Tanggal awal tidak boleh kurang dari hari ini ('.$today->format('d-m-Y').'). Generate hanya boleh untuk tanggal yang belum terlewati.');
        }

        if ($end->lt($start)) {
            throw new \InvalidArgumentException('Tanggal akhir harus sama atau setelah tanggal awal.');
        }

        if ($start->diffInDays($end) > 732) {
            throw new \InvalidArgumentException('Rentang generate maksimum 732 hari (2 tahun).');
        }

        // Parse tanggal libur tambahan (format YYYY-MM-DD) jika ditulis di kolom aturan user.
        $extraExcluded = [];
        if (filled($customRules)) {
            preg_match_all('/\b(20\d{2}-\d{2}-\d{2})\b/', (string) $customRules, $dm);
            $extraExcluded = array_values(array_unique($dm[1] ?? []));
        }

        $holidaysMap = $this->holidayDates($start, $end, $extraExcluded);
        $plans = $this->plansQuery($lineCode)->with('machine')->get();

        if ($plans->isEmpty()) {
            throw new \InvalidArgumentException('Tidak ada rencana Preventive Maintenance aktif untuk line yang dipilih.');
        }

        $planIds = $plans->pluck('id')->all();

        // Kumpulkan semua realisasi yang sudah ada dalam rentang tanggal agar TIDAK pernah terpengaruh.
        $existingExecutions = MaintenancePmExecution::query()
            ->whereIn('maintenance_pm_plan_id', $planIds)
            ->whereBetween('scheduled_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get(['maintenance_pm_plan_id', 'scheduled_date']);

        $realizedKeys = [];
        $realizedByDate = [];
        foreach ($existingExecutions as $ex) {
            $dIso = $ex->scheduled_date->format('Y-m-d');
            $realizedKeys[$ex->maintenance_pm_plan_id.'|'.$dIso] = true;
            $realizedByDate[$dIso] = ($realizedByDate[$dIso] ?? 0) + 1;
        }

        $batchId = (string) Str::uuid();
        $now = now();
        $recordsToInsert = [];
        $totalWorkdays = 0;
        $holidaysInRange = [];
        $hrdCutiCount = 0;
        $tasksPerDay = [];

        $cursorMonth = $start->copy()->startOfMonth();
        $endMonth = $end->copy()->startOfMonth();

        while ($cursorMonth->lte($endMonth)) {
            $mStart = $cursorMonth->copy()->startOfMonth();
            $mEnd = $cursorMonth->copy()->endOfMonth();
            $winStart = $mStart->lt($start) ? $start->copy() : $mStart;
            $winEnd = $mEnd->gt($end) ? $end->copy() : $mEnd;

            $workdays = [];
            $weekdaysMonFri = [];
            $weeks = [];

            for ($d = $winStart->copy(); $d->lte($winEnd); $d->addDay()) {
                $iso = $d->format('Y-m-d');
                if ($d->isSunday()) {
                    continue;
                }
                if (isset($holidaysMap[$iso])) {
                    $holidaysInRange[$iso] = $holidaysMap[$iso];
                    if (stripos($holidaysMap[$iso], 'HRD') !== false) {
                        $hrdCutiCount++;
                    }
                    continue;
                }

                $workdays[] = $iso;
                $weekKey = $d->isoWeekYear.'-'.str_pad((string) $d->isoWeek, 2, '0', STR_PAD_LEFT);
                $weeks[$weekKey] ??= ['mon_fri' => [], 'sat' => [], 'all' => []];
                if ($d->isSaturday()) {
                    $weeks[$weekKey]['sat'][] = $iso;
                } else {
                    $weekdaysMonFri[] = $iso;
                    $weeks[$weekKey]['mon_fri'][] = $iso;
                }
                $weeks[$weekKey]['all'][] = $iso;
            }

            if ($workdays === []) {
                $cursorMonth->addMonth();
                continue;
            }

            $totalWorkdays += count($workdays);
            $dailyLoad = [];
            foreach ($workdays as $wd) {
                // Sertakan beban realisasi yang sudah ada di tanggal tersebut agar balancing tetap adil.
                $dailyLoad[$wd] = ($realizedByDate[$wd] ?? 0) * 0.5;
                $tasksPerDay[$wd] = $realizedByDate[$wd] ?? 0;
            }

            $weekList = array_values($weeks);
            $weekCount = count($weekList);
            $monthNum = (int) $cursorMonth->month;

            $sortedPlans = $plans->sort(function (MaintenancePmPlan $a, MaintenancePmPlan $b) {
                $runCmp = (int) $this->requiresRunningMeasurement($b) <=> (int) $this->requiresRunningMeasurement($a);
                if ($runCmp !== 0) {
                    return $runCmp;
                }
                $weightCmp = $this->planWorkload($b) <=> $this->planWorkload($a);

                return $weightCmp !== 0 ? $weightCmp : ($a->id <=> $b->id);
            });

            foreach ($sortedPlans as $plan) {
                $monFriOnly = $this->requiresRunningMeasurement($plan);
                // Aturan #5: waktu pelaksanaan maksimum 0.5 jam per mesin.
                $rawHours = (float) $plan->estimated_hours;
                $cappedHours = $rawHours > 0 ? min(0.5, $rawHours) : 0.5;
                // Bobot balancing menggabungkan jam kerja (maks 0.5j) + hitungan pekerjaan agar benar-benar merata.
                $weight = $cappedHours + 0.5;

                $dates = [];
                switch ($plan->frequency) {
                    case 'Harian':
                        $dates = $monFriOnly ? $weekdaysMonFri : $workdays;
                        foreach ($dates as $dt) {
                            $dailyLoad[$dt] += $weight;
                            $tasksPerDay[$dt]++;
                        }
                        break;

                    case 'Mingguan':
                        foreach ($weekList as $wk) {
                            $candidates = $monFriOnly ? $wk['mon_fri'] : $wk['all'];
                            $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                            if ($chosen !== null) {
                                $dates[] = $chosen;
                                $dailyLoad[$chosen] += $weight;
                                $tasksPerDay[$chosen]++;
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
                            $candidates = $monFriOnly ? $wk['mon_fri'] : $wk['all'];
                            $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                            if ($chosen !== null) {
                                $dates[] = $chosen;
                                $dailyLoad[$chosen] += $weight;
                                $tasksPerDay[$chosen]++;
                            }
                        }
                        break;

                    case 'Triwulan':
                        if ((($monthNum - 1) % 3) === ($plan->id % 3)) {
                            $candidates = $monFriOnly ? $weekdaysMonFri : $workdays;
                            $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                            if ($chosen !== null) {
                                $dates[] = $chosen;
                                $dailyLoad[$chosen] += $weight;
                                $tasksPerDay[$chosen]++;
                            }
                        }
                        break;

                    case 'Tahunan':
                        if (((($plan->id - 1) % 12) + 1) === $monthNum) {
                            $candidates = $monFriOnly ? $weekdaysMonFri : $workdays;
                            $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                            if ($chosen !== null) {
                                $dates[] = $chosen;
                                $dailyLoad[$chosen] += $weight;
                                $tasksPerDay[$chosen]++;
                            }
                        }
                        break;

                    case 'Bulanan':
                    default:
                        $candidates = $monFriOnly ? $weekdaysMonFri : $workdays;
                        $chosen = $this->pickLeastLoadedDay($candidates, $dailyLoad);
                        if ($chosen !== null) {
                            $dates[] = $chosen;
                            $dailyLoad[$chosen] += $weight;
                            $tasksPerDay[$chosen]++;
                        }
                        break;
                }

                foreach (array_unique($dates) as $dt) {
                    // Jangan timpa tanggal yang sudah punya realisasi.
                    if (isset($realizedKeys[$plan->id.'|'.$dt])) {
                        continue;
                    }
                    $recordsToInsert[] = [
                        'maintenance_pm_plan_id' => $plan->id,
                        'maintenance_machine_id' => $plan->maintenance_machine_id,
                        'line_code' => $plan->machine?->line_code ?? ($lineCode ?? 'GENERAL'),
                        'scheduled_date' => $dt,
                        'estimated_hours' => round($cappedHours, 2),
                        'requires_running' => $monFriOnly,
                        'pic_name' => $plan->pic_name ?: 'Operator & Leader Maintenance Mesin',
                        'source' => 'generated',
                        'generation_batch_id' => $batchId,
                        'generation_rules' => filled($customRules) ? trim((string) $customRules) : null,
                        'generated_by' => $userId,
                        'updated_by' => $userId,
                        'notes' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            $cursorMonth->addMonth();
        }

        if ($totalWorkdays === 0) {
            throw new \InvalidArgumentException('Tidak ditemukan hari kerja aktif (Senin–Sabtu di luar libur nasional/cuti bersama HRD) pada rentang tanggal yang dipilih.');
        }

        $deletedPreviousCount = 0;

        DB::transaction(function () use ($planIds, $recordsToInsert, &$deletedPreviousCount): void {
            // Ambil seluruh realisasi PM yang sudah ada pada plan terkait agar TIDAK pernah terhapus.
            $allRealizedKeys = MaintenancePmExecution::query()
                ->whereIn('maintenance_pm_plan_id', $planIds)
                ->get(['maintenance_pm_plan_id', 'scheduled_date'])
                ->mapWithKeys(fn ($ex) => [$ex->maintenance_pm_plan_id.'|'.$ex->scheduled_date->format('Y-m-d') => true])
                ->all();

            // Hapus SELURUH schedule sebelumnya pada plan/line terpilih yang belum memiliki realisasi PM.
            $previousSchedules = MaintenancePmSchedule::query()
                ->whereIn('maintenance_pm_plan_id', $planIds)
                ->get(['id', 'maintenance_pm_plan_id', 'scheduled_date']);

            $idsToDelete = [];
            foreach ($previousSchedules as $ps) {
                $key = $ps->maintenance_pm_plan_id.'|'.$ps->scheduled_date->format('Y-m-d');
                if (! isset($allRealizedKeys[$key])) {
                    $idsToDelete[] = $ps->id;
                }
            }

            if ($idsToDelete !== []) {
                $deletedPreviousCount = count($idsToDelete);
                foreach (array_chunk($idsToDelete, 500) as $chunk) {
                    MaintenancePmSchedule::query()->whereIn('id', $chunk)->delete();
                }
            }

            // Bersihkan juga schedule_overrides lama pada plan yang digenerate (tanpa menyentuh realisasi).
            MaintenancePmPlan::query()
                ->whereIn('id', $planIds)
                ->whereNotNull('schedule_overrides')
                ->update(['schedule_overrides' => null]);

            foreach (array_chunk($recordsToInsert, 50) as $chunk) {
                MaintenancePmSchedule::query()->insert($chunk);
            }
        });

        $dayCounts = array_values($tasksPerDay);

        return [
            'batch_id' => $batchId,
            'start_date' => $start->format('d-m-Y'),
            'end_date' => $end->format('d-m-Y'),
            'line_code' => $lineCode ?: 'Semua Line',
            'workdays_count' => $totalWorkdays,
            'holidays_excluded' => count($holidaysInRange),
            'hrd_cuti_bersama_count' => $hrdCutiCount,
            'deleted_previous_count' => $deletedPreviousCount,
            'generated_count' => count($recordsToInsert),
            'preserved_realizations' => count($realizedKeys),
            'max_hours_per_machine' => 0.5,
            'min_tasks_per_day' => $dayCounts !== [] ? min($dayCounts) : 0,
            'max_tasks_per_day' => $dayCounts !== [] ? max($dayCounts) : 0,
            'avg_tasks_per_day' => $dayCounts !== [] ? round(array_sum($dayCounts) / count($dayCounts), 1) : 0.0,
        ];
    }

    /**
     * Metadata batch generate terakhir untuk ditampilkan di dashboard PM.
     *
     * @return array<string, mixed>|null
     */
    public function latestGenerationMeta(?string $lineCode = null): ?array
    {
        if (! Schema::hasTable('maintenance_pm_schedules')) {
            return null;
        }

        $latest = MaintenancePmSchedule::query()
            ->whereNotNull('generation_batch_id')
            ->when($lineCode, fn ($q) => $q->where('line_code', $lineCode))
            ->with('generator:id,name')
            ->latest('id')
            ->first();

        if (! $latest) {
            return null;
        }

        $stats = MaintenancePmSchedule::query()
            ->where('generation_batch_id', $latest->generation_batch_id)
            ->selectRaw('COUNT(*) as total, MIN(scheduled_date) as min_date, MAX(scheduled_date) as max_date')
            ->first();

        return [
            'batch_id' => $latest->generation_batch_id,
            'total' => (int) ($stats->total ?? 0),
            'min_date' => $stats?->min_date ? Carbon::parse($stats->min_date)->format('d-m-Y') : '-',
            'max_date' => $stats?->max_date ? Carbon::parse($stats->max_date)->format('d-m-Y') : '-',
            'generated_by' => $latest->generator?->name ?? 'Kepala Divisi',
            'generated_at' => $latest->created_at?->format('d-m-Y H:i'),
            'rules' => $latest->generation_rules,
        ];
    }

    /**
     * Ambil map jadwal tersimpan di `maintenance_pm_schedules` untuk sekumpulan plan pada rentang tanggal.
     *
     * @return Collection<string, MaintenancePmSchedule>
     */
    private function persistedSchedulesMap(Collection $plans, Carbon $start, Carbon $end): Collection
    {
        if ($plans->isEmpty() || ! Schema::hasTable('maintenance_pm_schedules')) {
            return collect();
        }

        return MaintenancePmSchedule::query()
            ->whereIn('maintenance_pm_plan_id', $plans->pluck('id')->all())
            ->whereBetween('scheduled_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get()
            ->keyBy(fn (MaintenancePmSchedule $s) => $s->maintenance_pm_plan_id.'|'.$s->scheduled_date->format('Y-m-d'));
    }

    /**
     * Data checksheet siap cetak (dipisah per mesin) per 15 hari kerja,
     * hanya menampilkan jadwal yang BELUM diisi.
     *
     * @return array<string, mixed>
     */
    public function printSheets(
        ?string $lineCode,
        int $year,
        int $month,
        ?string $taskDate = null,
        ?int $workPeriod = null,
        ?string $department = null,
        string $statusFilter = 'pending',
        ?int $machineId = null
    ): array {
        $statusFilter = in_array($statusFilter, ['pending', 'done', 'all'], true) ? $statusFilter : 'pending';
        $machineId = ($machineId !== null && $machineId > 0) ? $machineId : null;
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $daysInMonth = (int) $periodStart->daysInMonth;
        $holidays = $this->holidayDates($periodStart, $periodEnd);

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

            if ($machineId !== null && (int) ($row['machine_id'] ?? 0) !== $machineId) {
                continue;
            }

            $isCompletedRow = $row['execution_id'] !== null && in_array($row['status'], ['selesai', 'terlambat', 'tidak_dilakukan'], true);

            // Jika filter 'pending' (Belum Diisi), hilangkan jadwal yang sudah dilaksanakan/selesai.
            if ($statusFilter === 'pending' && $isCompletedRow) {
                continue;
            }

            // Jika filter tanggal diisi:
            // - untuk 'pending': tampilkan jadwal belum dikerjakan hingga tanggal tersebut (carry-over)
            // - untuk 'done' / 'all': tampilkan jadwal tepat pada tanggal tersebut
            if ($taskDate !== null && $taskDate !== '') {
                if ($statusFilter === 'pending') {
                    if ($row['scheduled_date_iso'] > $taskDate || $row['scheduled_date_iso'] < $pmStartIso) {
                        continue;
                    }
                } else {
                    if ($row['scheduled_date_iso'] !== $taskDate) {
                        continue;
                    }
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
                    'has_executed' => false,
                    'executed_count' => 0,
                    'day_meta' => [],
                    'notes' => [],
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
                    'item_values' => [],
                ];
            }

            $machinesMap[$mKey]['plans'][$planKey]['scheduled_days'][$dayNum] = true;
            $isExecuted = $row['execution_id'] !== null && in_array($row['status'], ['selesai', 'sebagian', 'terlambat', 'tidak_dilakukan'], true);
            if ($isExecuted) {
                $machinesMap[$mKey]['has_executed'] = true;
                $machinesMap[$mKey]['executed_count']++;
                $machinesMap[$mKey]['plans'][$planKey]['executed_days'][$dayNum] = $row['status'];

                $chkRes = is_array($row['checklist_result'] ?? null) ? $row['checklist_result'] : [];
                $hasNg = false;
                foreach ($checklist as $cIdx => $rawChk) {
                    $val = null;
                    $entryStatus = null;
                    if (isset($chkRes[$cIdx]) && is_array($chkRes[$cIdx])) {
                        $entryStatus = strtolower(trim((string) ($chkRes[$cIdx]['status'] ?? $chkRes[$cIdx]['result_status'] ?? '')));
                        $measured = trim((string) ($chkRes[$cIdx]['measured_value'] ?? $chkRes[$cIdx]['value'] ?? ''));
                        if ($entryStatus === 'ng') {
                            $val = $measured !== '' ? "NG ({$measured})" : 'NG';
                            $hasNg = true;
                        } elseif ($entryStatus === 'na') {
                            $val = 'N/A';
                        } elseif ($measured !== '') {
                            $val = $measured;
                        } elseif ($entryStatus === 'ok') {
                            $val = 'OK';
                        }
                    } elseif (isset($chkRes[$cIdx]) && is_scalar($chkRes[$cIdx])) {
                        $val = trim((string) $chkRes[$cIdx]);
                    }
                    if ($val === '' || $val === null) {
                        $val = $row['status'] === 'tidak_dilakukan' ? '-' : 'OK';
                    }
                    if (strcasecmp($val, 'NG') === 0 || str_starts_with(strtoupper($val), 'NG ')) {
                        $hasNg = true;
                    }
                    $machinesMap[$mKey]['plans'][$planKey]['item_values'][$cIdx][$dayNum] = $val;
                }

                $noteParts = array_filter([
                    filled($row['findings'] ?? null) ? trim((string) $row['findings']) : null,
                    filled($row['action_taken'] ?? null) ? 'Tindakan: '.trim((string) $row['action_taken']) : null,
                ]);
                if ($noteParts !== []) {
                    $noteStr = 'Tgl '.$dayNum.': '.implode(' | ', $noteParts);
                    $machinesMap[$mKey]['notes'][$noteStr] = $noteStr;
                }

                $execName = trim((string) ($row['executor_name'] ?? ''));
                $shortExec = $execName !== '' ? explode(' ', $execName)[0] : '✓';
                $verifName = trim((string) ($row['verified_by'] ?? ''));
                $shortVerif = $verifName !== '' ? explode(' ', $verifName)[0] : '';
                $prevJudgment = $machinesMap[$mKey]['day_meta'][$dayNum]['judgment'] ?? 'OK';

                $machinesMap[$mKey]['day_meta'][$dayNum] = [
                    'judgment' => ($hasNg || $prevJudgment === 'NG') ? 'NG' : ($row['status'] === 'tidak_dilakukan' ? 'N/A' : 'OK'),
                    'executor' => $shortExec,
                    'executor_full' => $execName,
                    'verified_by' => $shortVerif,
                    'execution_date' => $row['execution_date'] ?? null,
                ];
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
            if ($statusFilter === 'done' && ! $machine['has_executed']) {
                continue;
            }

            $items = [];
            $no = 1;
            foreach ($machine['plans'] as $plan) {
                foreach ($plan['checklist'] as $cIdx => $rawLine) {
                    $parsed = $this->parseChecklistLine((string) $rawLine);
                    $items[] = [
                        'no' => $no++,
                        'plan_id' => $plan['plan_id'],
                        'frequency' => $plan['frequency'],
                        'item' => $parsed['item'],
                        'metode' => $parsed['metode'],
                        'standar' => $parsed['standar'],
                        'input_type' => $parsed['input_type'],
                        'freq_short' => $plan['freq_short'],
                        'scheduled_days' => $plan['scheduled_days'],
                        'executed_days' => $plan['executed_days'],
                        'day_values' => $plan['item_values'][$cIdx] ?? [],
                    ];
                }
            }

            if ($items === []) {
                continue;
            }

            $sheets[] = [
                'machine_id' => $machine['machine_id'],
                'machine_code' => $machine['machine_code'],
                'machine_name' => $machine['machine_name'],
                'line_code' => $machine['line_code'],
                'category' => $machine['category'],
                'location' => $machine['location'],
                'items' => $items,
                'fillable_tasks' => $machine['fillable_tasks'],
                'executed_count' => $machine['executed_count'],
                'day_meta' => $machine['day_meta'],
                'notes' => array_values($machine['notes']),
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
            'status_filter' => $statusFilter,
            'machine_id' => $machineId,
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
    public function findingsRecap(?string $lineCode, int $year, int $month, ?array $summary = null): array
    {
        $summary ??= $this->summary($lineCode, $year, $month);

        $findingRows = collect($summary['rows'])
            ->filter(fn ($r) => filled($r['findings']));

        $linkedOrders = collect();
        $executionIds = $findingRows->pluck('execution_id')->filter()->unique()->values();
        if ($executionIds->isNotEmpty() && Schema::hasTable('repair_orders') && Schema::hasColumn('repair_orders', 'source_pm_execution_id')) {
            $linkedOrders = RepairOrder::query()
                ->whereIn('source_pm_execution_id', $executionIds)
                ->latest('id')
                ->get(['id', 'nomor', 'status', 'source_pm_execution_id'])
                ->groupBy('source_pm_execution_id');
        }

        return $findingRows
            ->map(function ($row) use ($linkedOrders) {
                $order = $row['execution_id'] ? $linkedOrders->get($row['execution_id'])?->first() : null;
                $row['repair_order'] = $order ? [
                    'id' => $order->id,
                    'nomor' => $order->nomor,
                    'status' => $order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status,
                ] : null;

                return $row;
            })
            ->groupBy('machine_name')
            ->map(fn ($items, $machine) => [
                'machine_id' => $items->first()['machine_id'] ?? null,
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
     * Analitik item checklist NG & pemakaian/biaya sparepart dari eksekusi PM pada periode tertentu.
     */
    public function checklistNgAndSparepartRecap(?string $lineCode, int $year, int $month): array
    {
        $periodStart = Carbon::create($year, $month, 1)->startOfMonth()->toDateString();
        $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();

        $ngTotal = 0;
        $ngItems = [];

        if (Schema::hasTable('maintenance_pm_execution_items') && Schema::hasTable('maintenance_pm_executions')) {
            $ngQuery = MaintenancePmExecutionItem::query()
                ->join('maintenance_pm_executions as e', 'e.id', '=', 'maintenance_pm_execution_items.maintenance_pm_execution_id')
                ->leftJoin('maintenance_machines as m', 'm.id', '=', 'e.maintenance_machine_id')
                ->where('maintenance_pm_execution_items.result_status', 'ng')
                ->whereBetween('e.scheduled_date', [$periodStart, $periodEnd])
                ->when($lineCode, fn ($q) => $q->where('e.line_code', $lineCode));

            $ngTotal = (clone $ngQuery)->count();
            $ngItems = $ngQuery
                ->orderByDesc('e.scheduled_date')
                ->orderByDesc('maintenance_pm_execution_items.id')
                ->limit(10)
                ->get([
                    'maintenance_pm_execution_items.item_name',
                    'maintenance_pm_execution_items.measured_value',
                    'maintenance_pm_execution_items.note',
                    'e.scheduled_date',
                    'e.line_code',
                    'm.name as machine_name',
                ])
                ->map(fn ($row) => [
                    'item_name' => (string) $row->item_name,
                    'measured_value' => $row->measured_value,
                    'note' => $row->note,
                    'scheduled_date' => Carbon::parse($row->scheduled_date)->format('d-m-Y'),
                    'line_code' => (string) ($row->line_code ?? '-'),
                    'machine_name' => (string) ($row->machine_name ?? '-'),
                ])
                ->all();
        }

        $spTxCount = 0;
        $spTotalQty = 0.0;
        $spTotalCost = 0.0;
        $spItems = [];

        if (
            Schema::hasTable('machine_sparepart_movements')
            && Schema::hasTable('machine_spareparts')
            && Schema::hasColumn('machine_sparepart_movements', 'maintenance_pm_execution_id')
        ) {
            $movements = MachineSparepartMovement::query()
                ->join('maintenance_pm_executions as e', 'e.id', '=', 'machine_sparepart_movements.maintenance_pm_execution_id')
                ->join('machine_spareparts as sp', 'sp.id', '=', 'machine_sparepart_movements.machine_sparepart_id')
                ->leftJoin('maintenance_machines as m', 'm.id', '=', 'e.maintenance_machine_id')
                ->whereNotNull('machine_sparepart_movements.maintenance_pm_execution_id')
                ->where('machine_sparepart_movements.type', 'out')
                ->whereBetween('e.scheduled_date', [$periodStart, $periodEnd])
                ->when($lineCode, fn ($q) => $q->where('e.line_code', $lineCode))
                ->orderByDesc('machine_sparepart_movements.tanggal')
                ->orderByDesc('machine_sparepart_movements.id')
                ->get([
                    'machine_sparepart_movements.qty',
                    'machine_sparepart_movements.tanggal',
                    'sp.code',
                    'sp.nama_part',
                    'sp.satuan',
                    'sp.harga_satuan',
                    'm.name as machine_name',
                ]);

            $spTxCount = $movements->count();
            foreach ($movements as $mv) {
                $qty = (float) $mv->qty;
                $cost = round($qty * (float) $mv->harga_satuan, 0);
                $spTotalQty += $qty;
                $spTotalCost += $cost;
                if (count($spItems) < 10) {
                    $spItems[] = [
                        'code' => (string) $mv->code,
                        'nama_part' => (string) $mv->nama_part,
                        'qty' => $qty,
                        'satuan' => (string) $mv->satuan,
                        'cost' => $cost,
                        'machine_name' => (string) ($mv->machine_name ?? '-'),
                        'tanggal' => $mv->tanggal ? Carbon::parse($mv->tanggal)->format('d-m-Y') : '-',
                    ];
                }
            }
        }

        return [
            'ng_total' => $ngTotal,
            'ng_items' => $ngItems,
            'sparepart_tx_count' => $spTxCount,
            'sparepart_total_qty' => round($spTotalQty, 2),
            'sparepart_total_cost' => round($spTotalCost, 0),
            'sparepart_items' => $spItems,
        ];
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
        $relations = ['machine'];
        if (Schema::hasTable('maintenance_pm_plan_items')) {
            $relations[] = 'items';
        }

        return $this->plansQuery($lineCode)
            ->with($relations)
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
                'done_total' => $items->filter(fn ($r) => $r['execution_id'] !== null && in_array($r['status'], ['selesai', 'sebagian', 'terlambat'], true))->count(),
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
    public function buildBalancedMonthlySchedule(Collection $plans, Carbon $periodStart, Carbon $periodEnd): array
    {
        // Untuk setiap plan yang sudah pernah di-generate (memiliki baris di `maintenance_pm_schedules`),
        // gunakan HANYA jadwal tersimpan tersebut + realisasi eksekusi (jadwal sintetis lama tidak dimunculkan lagi).
        $generatedPlanIds = [];
        $persistedByPlan = [];
        if ($plans->isNotEmpty() && Schema::hasTable('maintenance_pm_schedules')) {
            $planIds = $plans->pluck('id')->all();
            $generatedPlanIds = MaintenancePmSchedule::query()
                ->whereIn('maintenance_pm_plan_id', $planIds)
                ->distinct()
                ->pluck('maintenance_pm_plan_id')
                ->flip()
                ->all();

            if ($generatedPlanIds !== []) {
                $persistedRows = MaintenancePmSchedule::query()
                    ->whereIn('maintenance_pm_plan_id', array_keys($generatedPlanIds))
                    ->whereBetween('scheduled_date', [$periodStart->format('Y-m-d'), $periodEnd->format('Y-m-d')])
                    ->orderBy('scheduled_date')
                    ->get(['maintenance_pm_plan_id', 'scheduled_date']);

                foreach ($persistedRows as $pr) {
                    $persistedByPlan[$pr->maintenance_pm_plan_id][] = $pr->scheduled_date->format('Y-m-d');
                }

                // Pastikan setiap realisasi eksekusi yang sudah ada di bulan ini juga selalu tampil.
                $execRows = MaintenancePmExecution::query()
                    ->whereIn('maintenance_pm_plan_id', array_keys($generatedPlanIds))
                    ->whereBetween('scheduled_date', [$periodStart->format('Y-m-d'), $periodEnd->format('Y-m-d')])
                    ->get(['maintenance_pm_plan_id', 'scheduled_date']);

                foreach ($execRows as $er) {
                    $persistedByPlan[$er->maintenance_pm_plan_id][] = $er->scheduled_date->format('Y-m-d');
                }
            }
        }

        $schedule = [];
        $remainingPlans = collect();
        foreach ($plans as $plan) {
            if (isset($generatedPlanIds[$plan->id])) {
                $dates = array_values(array_unique($persistedByPlan[$plan->id] ?? []));
                sort($dates);
                $schedule[$plan->id] = $dates;
            } else {
                $remainingPlans->push($plan);
            }
        }

        if ($remainingPlans->isEmpty()) {
            return $schedule;
        }

        $plans = $remainingPlans;
        $holidays = $this->holidayDates($periodStart, $periodEnd);
        $pmStart = $this->pmStartDate();
        $pmEnd = $this->pmEndDate();
        $workdays = [];
        $weekdaysMonFri = [];
        $saturdays = [];
        $weeks = [];

        for ($d = $periodStart->copy(); $d->lte($periodEnd); $d->addDay()) {
            $iso = $d->format('Y-m-d');
            if ($d->lt($pmStart) || $d->gt($pmEnd) || $d->isSunday() || isset($holidays[$iso])) {
                continue;
            }
            $workdays[] = $iso;
            $weekKey = $d->isoWeekYear.'-'.str_pad((string) $d->isoWeek, 2, '0', STR_PAD_LEFT);
            $weeks[$weekKey] ??= ['mon_fri' => [], 'sat' => [], 'all' => []];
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
            return $schedule;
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

            $schedule[$plan->id] = $this->applyScheduleOverrides($plan, $dates, $periodStart, $periodEnd, $pmStart, $pmEnd);
        }

        return $schedule;
    }

    /**
     * Terapkan pemindahan tanggal manual (`schedule_overrides`: orig_date => new_date)
     * termasuk pemindahan lintas bulan dalam periode berlaku PM.
     *
     * @param  array<int, string>  $dates
     * @return array<int, string>
     */
    private function applyScheduleOverrides(
        MaintenancePmPlan $plan,
        array $dates,
        Carbon $periodStart,
        Carbon $periodEnd,
        Carbon $pmStart,
        Carbon $pmEnd
    ): array {
        $overrides = is_array($plan->schedule_overrides) ? $plan->schedule_overrides : [];
        if ($overrides === []) {
            return $dates;
        }

        $pStartIso = $periodStart->format('Y-m-d');
        $pEndIso = $periodEnd->format('Y-m-d');
        $pmStartIso = $pmStart->format('Y-m-d');
        $pmEndIso = $pmEnd->format('Y-m-d');

        $dateSet = array_flip($dates);

        foreach ($overrides as $origDate => $newDate) {
            if (! is_string($origDate) || ! is_string($newDate)) {
                continue;
            }
            unset($dateSet[$origDate]);

            if ($newDate >= $pStartIso && $newDate <= $pEndIso && $newDate >= $pmStartIso && $newDate <= $pmEndIso) {
                $dateSet[$newDate] = true;
            }
        }

        $result = array_keys($dateSet);
        sort($result);

        return $result;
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
            ->with(['pmPlans' => fn ($q) => $q->where('is_active', true)->where('name', 'not like', 'Autonomous Check:%')->orderBy('id')])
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
                            if (in_array($exec->status, ['selesai', 'terlambat'], true)) {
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

        if (! $this->canQueryMaster()) {
            return $defaults;
        }

        $resolver = function () use ($defaults): array {
            try {
                $employees = DB::connection('epindo_master')
                    ->table('karyawan_all')
                    ->where('divisi', 'MAINTENANCE')
                    ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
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
                Cache::put('epindo_master.available', false, 60);
            }

            return $defaults;
        };

        return app()->runningUnitTests()
            ? $resolver()
            : Cache::remember('pm.mtc_signatories', 300, $resolver);
    }

    /**
     * Cek ketersediaan koneksi epindo_master dengan circuit breaker lintas request.
     */
    private function canQueryMaster(): bool
    {
        if (! (bool) env('EPINDO_MASTER_ENABLED', true)
            || empty(config('database.connections.epindo_master.host'))
            || empty(config('database.connections.epindo_master.database'))
            || empty(config('database.connections.epindo_master.username'))) {
            return false;
        }

        $cached = Cache::get('epindo_master.available');
        if ($cached !== null) {
            return (bool) $cached;
        }

        try {
            DB::connection('epindo_master')->getPdo();
            Cache::put('epindo_master.available', true, 60);

            return true;
        } catch (\Throwable) {
            Cache::put('epindo_master.available', false, 60);

            return false;
        }
    }

    /**
     * Riwayat kerusakan, perbaikan, dan pemakaian sparepart mesin dari tabel project_epindo (`mtc_mesin` + `listmesin_mtc`).
     */
    public function machineHistory(?string $lineCode = null, ?int $machineId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $records = [];
        $machines = [];
        $error = null;

        if (! $this->canQueryMaster()) {
            return [
                'records' => $records,
                'machines' => $machines,
                'error' => 'Koneksi database project_epindo tidak aktif atau tidak terjangkau.',
            ];
        }

        $cacheKey = 'pm.machine_history.'.md5(json_encode([$lineCode, $machineId, $dateFrom, $dateTo]));
        if (! app()->runningUnitTests() && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $m = MasterReplica::isAvailable()
                ? MasterReplica::connection()
                : DB::connection('epindo_master');

            $machines = $m->table('listmesin_mtc as lm')
                ->whereRaw("LOWER(TRIM(COALESCE(lm.line, ''))) <> 'line'")
                ->whereRaw("LOWER(TRIM(COALESCE(lm.nama_mesin, ''))) <> 'nama_mesin'")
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

        $payload = [
            'records' => $records,
            'machines' => $machines,
            'error' => $error,
        ];

        if ($error === null && ! app()->runningUnitTests()) {
            Cache::put($cacheKey, $payload, 60);
        }

        return $payload;
    }
}
