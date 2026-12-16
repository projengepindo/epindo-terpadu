<?php

namespace App\Http\Controllers;

use App\Enums\RepairStatus;
use App\Enums\Role;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\MachineSparepart;
use App\Models\MachineSparepartMovement;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Models\MaintenancePmSchedule;
use App\Models\RepairOrder;
use App\Services\AuditLogger;
use App\Services\PreventiveMaintenanceService;
use App\Services\RealtimeNotifier;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Modul Preventive Maintenance (PM).
 *
 * Menyediakan:
 *  - Ringkasan & rekap PM per line / per bulan
 *  - Input hasil eksekusi PM terjadwal
 *  - CRUD master mesin, rencana PM, dan mesin per line
 */
class PreventiveMaintenanceController extends Controller
{
    public function __construct(
        private readonly PreventiveMaintenanceService $pmService,
    ) {}

    public function index(Request $request): View
    {
        $pmStartDate = $this->pmService->pmStartDate();
        $pmEndDate = $this->pmService->pmEndDate();
        $simDate = session('system_sim_date') ?: session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;
        $anchorDate = $refDate ?? now()->startOfDay();
        $defaultPeriodDate = $anchorDate->lt($pmStartDate)
            ? $pmStartDate
            : ($anchorDate->gt($pmEndDate) ? $pmEndDate : $anchorDate);

        $year = max(2020, min(2035, (int) $request->input('year', (int) $defaultPeriodDate->year)));
        $month = max(1, min(12, (int) $request->input('month', (int) $defaultPeriodDate->month)));
        $line = $request->string('line')->toString();
        $lineCode = in_array(strtoupper($line), PreventiveMaintenanceService::LINE_CODES, true)
            ? strtoupper($line)
            : null;

        $holidays = $this->pmService->holidayDates(
            $defaultPeriodDate->copy()->startOfMonth(),
            $defaultPeriodDate->copy()->addMonth()->endOfMonth()
        );
        $defaultTaskCursor = $defaultPeriodDate->copy();
        while ($defaultTaskCursor->lte($pmEndDate) && ($defaultTaskCursor->isSunday() || isset($holidays[$defaultTaskCursor->format('Y-m-d')]))) {
            $defaultTaskCursor->addDay();
        }
        $defaultTaskDate = $defaultTaskCursor->format('Y-m-d');
        $taskDate = $request->filled('task_date')
            ? Carbon::parse($request->string('task_date')->toString())->format('Y-m-d')
            : $defaultTaskDate;
        $picFilter = trim($request->string('pic')->toString());
        $dailyLineParam = $request->has('daily_line') ? strtoupper(trim($request->string('daily_line')->toString())) : null;
        $dailyLine = $dailyLineParam !== null
            ? (in_array($dailyLineParam, PreventiveMaintenanceService::LINE_CODES, true) ? $dailyLineParam : null)
            : $lineCode;
        $department = trim($request->string('department')->toString());

        $historyLineRaw = strtoupper(trim($request->string('history_line')->toString()));
        $historyLine = in_array($historyLineRaw, PreventiveMaintenanceService::LINE_CODES, true)
            ? $historyLineRaw
            : $lineCode;
        $historyMachineId = $request->filled('history_mesin') ? max(0, (int) $request->input('history_mesin')) : null;
        $historyFrom = trim($request->string('history_from')->toString());
        $historyTo = trim($request->string('history_to')->toString());

        $summary = $this->pmService->summary($lineCode, $year, $month, $refDate);
        $dailyTasks = $this->pmService->dailyManpowerTasks($taskDate, $dailyLine, $picFilter !== '' ? $picFilter : null);
        $masterSchedule = $this->pmService->masterSchedule($year, $lineCode, $department !== '' ? $department : null);
        $machineHistory = $this->pmService->machineHistory(
            $historyLine,
            $historyMachineId,
            $historyFrom !== '' ? $historyFrom : null,
            $historyTo !== '' ? $historyTo : null,
        );

        $kpiActual = null;
        $kpi = Kpi::where('code', 'MNT-01')->first();
        $period = KpiPeriod::where('year', $year)->where('month', $month)->first();
        if ($kpi && $period) {
            $kpiActual = KpiActual::where('kpi_id', $kpi->id)
                ->where('kpi_period_id', $period->id)
                ->first();
        }

        $spareparts = Schema::hasTable('machine_spareparts')
            ? MachineSparepart::query()
                ->where('is_active', true)
                ->when($lineCode, fn ($q) => $q->where(fn ($sub) => $sub->where('line_code', $lineCode)->orWhereNull('line_code')))
                ->orderBy('code')
                ->get(['id', 'code', 'nama_part', 'satuan', 'stok_aktual', 'line_code'])
            : collect();

        return view('preventive-maintenance.index', [
            'summary' => $summary,
            'dailyTasks' => $dailyTasks,
            'masterSchedule' => $masterSchedule,
            'machineHistory' => $machineHistory,
            'taskDate' => $taskDate,
            'dailyLine' => $dailyLine,
            'picFilter' => $picFilter,
            'department' => $department,
            'historyLine' => $historyLine,
            'historyMachineId' => $historyMachineId,
            'historyFrom' => $historyFrom,
            'historyTo' => $historyTo,
            'pmStartDate' => $pmStartDate->format('Y-m-d'),
            'pmEndDate' => $pmEndDate->format('Y-m-d'),
            'todayIso' => $anchorDate->format('Y-m-d'),
            'latestGeneration' => $this->pmService->latestGenerationMeta($lineCode),
            'findings' => $this->pmService->findingsRecap($lineCode, $year, $month, $summary),
            'pmAnalytics' => $this->pmService->checklistNgAndSparepartRecap($lineCode, $year, $month),
            'machines' => $this->pmService->machines($lineCode),
            'plans' => $this->pmService->plans($lineCode),
            'executions' => $this->pmService->executions($lineCode, $year, $month),
            'spareparts' => $spareparts,
            'kpiActual' => $kpiActual,
            'lineCode' => $lineCode,
            'year' => $year,
            'month' => $month,
            'lineCodes' => PreventiveMaintenanceService::LINE_CODES,
            'statuses' => MaintenancePmExecution::STATUSES,
        ]);
    }

    /** Print-out Check Sheet Preventive Maintenance per mesin (format manual A4 Landscape). */
    public function print(Request $request): View
    {
        $pmStart = $this->pmService->pmStartDate();
        $year = max(2020, min(2035, (int) $request->input('year', (int) $pmStart->year)));
        $month = max(1, min(12, (int) $request->input('month', (int) $pmStart->month)));
        $line = strtoupper($request->string('line')->toString());
        $lineCode = in_array($line, PreventiveMaintenanceService::LINE_CODES, true) ? $line : null;
        $department = trim($request->string('department')->toString());
        $taskDate = $request->filled('task_date')
            ? Carbon::parse($request->string('task_date')->toString())->format('Y-m-d')
            : null;
        $workPeriod = $request->filled('period') ? max(1, (int) $request->input('period')) : null;
        $machineId = $request->filled('machine_id') ? max(1, (int) $request->input('machine_id')) : null;
        $defaultStatus = $machineId !== null ? 'done' : 'pending';
        $statusRaw = strtolower(trim($request->string('status', $defaultStatus)->toString()));
        $statusFilter = in_array($statusRaw, ['pending', 'done', 'all'], true) ? $statusRaw : $defaultStatus;

        $printData = $this->pmService->printSheets(
            $lineCode,
            $year,
            $month,
            $taskDate,
            $workPeriod,
            $department !== '' ? $department : null,
            $statusFilter,
            $machineId,
        );

        return view('preventive-maintenance.print', [
            'printData' => $printData,
            'lineCodes' => PreventiveMaintenanceService::LINE_CODES,
        ]);
    }

    /** Print-out PDF Master Schedule Preventive Maintenance 1 Tahun. */
    public function printMasterSchedule(Request $request): View
    {
        $year = max(2020, min(2035, (int) $request->input('year', (int) $this->pmService->pmStartDate()->year)));
        $line = strtoupper($request->string('line')->toString());
        $lineCode = in_array($line, PreventiveMaintenanceService::LINE_CODES, true) ? $line : null;
        $department = trim($request->string('department')->toString());

        $masterSchedule = $this->pmService->masterSchedule($year, $lineCode, $department !== '' ? $department : null);

        return view('preventive-maintenance.master-schedule-print', [
            'masterSchedule' => $masterSchedule,
            'lineCodes' => PreventiveMaintenanceService::LINE_CODES,
        ]);
    }

    /** Input hasil eksekusi PM terjadwal. */
    public function storeExecution(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_pm_plan_id' => ['required', 'exists:maintenance_pm_plans,id'],
            'scheduled_date' => ['required', 'date'],
            'execution_date' => ['nullable', 'date'],
            'status' => ['required', 'in:'.implode(',', MaintenancePmExecution::STATUSES)],
            'executor_name' => ['nullable', 'string', 'max:120'],
            'findings' => ['nullable', 'string', 'max:2000'],
            'action_taken' => ['nullable', 'string', 'max:2000'],
            'actual_hours' => ['nullable', 'numeric', 'min:0'],
            'downtime_hours' => ['nullable', 'numeric', 'min:0'],
            'verified_by' => ['nullable', 'string', 'max:120'],
            'checklist_result' => ['nullable', 'array'],
            'sparepart_id' => ['nullable', 'integer', 'exists:machine_spareparts,id'],
            'sparepart_qty' => ['nullable', 'numeric', 'min:0.01'],
            'sparepart_note' => ['nullable', 'string', 'max:255'],
        ]);

        $plan = MaintenancePmPlan::with('machine')->findOrFail($validated['maintenance_pm_plan_id']);
        $machine = $plan->machine;

        $scheduledDate = Carbon::parse($validated['scheduled_date'])->format('Y-m-d');
        $sparepartId = ! empty($validated['sparepart_id']) ? (int) $validated['sparepart_id'] : null;
        $sparepartQty = ! empty($validated['sparepart_qty']) ? (float) $validated['sparepart_qty'] : 0.0;

        if ($sparepartId && $sparepartQty > 0 && Schema::hasTable('machine_spareparts')) {
            $checkSp = MachineSparepart::find($sparepartId);
            if ($checkSp && (float) $checkSp->stok_aktual < $sparepartQty) {
                return back()
                    ->withInput()
                    ->with('error', "Stok sparepart {$checkSp->code} ({$checkSp->stok_aktual} {$checkSp->satuan}) tidak mencukupi untuk pemakaian {$sparepartQty} {$checkSp->satuan}.");
            }
        }

        $execution = DB::transaction(function () use ($plan, $machine, $scheduledDate, $validated, $sparepartId, $sparepartQty) {
            // whereDate agar cocok di semua database (kolom bertipe date maupun datetime).
            $execution = MaintenancePmExecution::query()
                ->where('maintenance_pm_plan_id', $plan->id)
                ->whereDate('scheduled_date', $scheduledDate)
                ->first() ?? new MaintenancePmExecution([
                    'maintenance_pm_plan_id' => $plan->id,
                    'scheduled_date' => $scheduledDate,
                ]);

            $executionData = [
                'maintenance_machine_id' => $plan->maintenance_machine_id,
                'line_code' => $machine?->line_code ?? 'PZ6',
                'execution_date' => $validated['execution_date'] ?? null,
                'status' => $validated['status'],
                'checklist_result' => $validated['checklist_result'] ?? null,
                'findings' => $validated['findings'] ?? null,
                'action_taken' => $validated['action_taken'] ?? null,
                'executor_name' => $validated['executor_name'] ?? Auth::user()?->name,
                'verified_by' => $validated['verified_by'] ?? null,
                'verified_at' => ! empty($validated['verified_by']) ? now() : null,
                'actual_hours' => (float) ($validated['actual_hours'] ?? 0),
                'downtime_hours' => (float) ($validated['downtime_hours'] ?? 0),
            ];

            if (Schema::hasColumn('maintenance_pm_executions', 'maintenance_pm_schedule_id') && Schema::hasTable('maintenance_pm_schedules')) {
                $matchedScheduleId = MaintenancePmSchedule::query()
                    ->where('maintenance_pm_plan_id', $plan->id)
                    ->whereDate('scheduled_date', $scheduledDate)
                    ->value('id');
                if ($matchedScheduleId !== null) {
                    $executionData['maintenance_pm_schedule_id'] = (int) $matchedScheduleId;
                }
            }
            if (Schema::hasColumn('maintenance_pm_executions', 'executor_user_id')) {
                $executionData['executor_user_id'] = Auth::id();
            }
            if (Schema::hasColumn('maintenance_pm_executions', 'verified_by_user_id')) {
                $executionData['verified_by_user_id'] = ! empty($validated['verified_by']) ? Auth::id() : null;
            }

            $execution->fill($executionData);
            $execution->save();

            if (! empty($validated['checklist_result']) && is_array($validated['checklist_result'])) {
                $execution->syncChecklistResults($validated['checklist_result'], $plan);
            }

            if ($sparepartId && $sparepartQty > 0 && Schema::hasTable('machine_spareparts') && Schema::hasTable('machine_sparepart_movements')) {
                $sparepart = MachineSparepart::query()->lockForUpdate()->findOrFail($sparepartId);
                $before = (float) $sparepart->stok_aktual;
                $after = max(0, round($before - $sparepartQty, 2));
                $sparepart->update(['stok_aktual' => $after]);

                $movementPayload = [
                    'machine_sparepart_id' => $sparepart->id,
                    'maintenance_machine_id' => $plan->maintenance_machine_id,
                    'type' => 'out',
                    'qty' => $sparepartQty,
                    'stok_sebelum' => $before,
                    'stok_sesudah' => $after,
                    'reference_no' => "PM-{$execution->id}",
                    'tanggal' => $validated['execution_date'] ?? $scheduledDate,
                    'keterangan' => trim((string) ($validated['sparepart_note'] ?? '')) ?: "Pemakaian PM: {$plan->name}",
                    'created_by' => Auth::id(),
                ];
                if (Schema::hasColumn('machine_sparepart_movements', 'maintenance_pm_execution_id')) {
                    $movementPayload['maintenance_pm_execution_id'] = $execution->id;
                }

                MachineSparepartMovement::create($movementPayload);
            }

            return $execution;
        });

        AuditLogger::log(
            'create',
            $execution,
            "Input Preventive Maintenance '{$plan->name}' pada mesin {$machine?->name} ({$execution->scheduled_date?->format('d-m-Y')}) — Status: {$execution->status}"
        );

        // Perbarui KPI MNT-01 secara otomatis untuk periode eksekusi.
        $kpiResult = $this->pmService->syncKpiActual(
            (int) $execution->scheduled_date->format('Y'),
            (int) $execution->scheduled_date->format('n')
        );

        RealtimeNotifier::broadcast('erp.data-changed', [
            'kind' => 'module',
            'module' => 'preventive-maintenance',
            'label' => 'Preventive Maintenance',
            'action' => 'updated',
            'action_label' => 'diperbarui',
            'id' => $execution->id,
            'title' => $plan->name,
            'actor' => Auth::user()?->name ?? 'Sistem',
            'changed_at' => now()->toISOString(),
        ]);

        $msg = "PM '{$plan->name}' ({$machine?->name}) tercatat dengan status {$execution->status}. {$kpiResult['message']}";
        if ($request->input('redirect_to') === 'print') {
            return redirect()->route('preventive-maintenance.print', [
                'line' => $request->input('return_line'),
                'month' => $request->input('return_month', (int) $this->pmService->pmStartDate()->month),
                'year' => $request->input('return_year', (int) $this->pmService->pmStartDate()->year),
                'period' => $request->input('return_period', 1),
                'task_date' => $request->input('return_task_date'),
            ])->with('success', $msg);
        }

        return back()->with('success', $msg);
    }

    /** Sinkronkan rekap % PM completion ke KPI MNT-01. */
    public function syncKpi(Request $request): RedirectResponse
    {
        $pmStart = $this->pmService->pmStartDate();
        $year = max(2020, min(2035, (int) $request->input('year', (int) $pmStart->year)));
        $month = max(1, min(12, (int) $request->input('month', (int) $pmStart->month)));

        $result = $this->pmService->syncKpiActual($year, $month, $request->boolean('force'));

        AuditLogger::log('update', null, $result['message']);

        return back()->with($result['updated'] ? 'success' : 'error', $result['message']);
    }

    /** Simpan master mesin baru. */
    public function storeMachine(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'line_code' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:50', 'unique:maintenance_machines,code'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:60'],
            'location' => ['nullable', 'string', 'max:120'],
            'manufacturer' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:60'],
            'installed_year' => ['nullable', 'integer', 'min:1980', 'max:2100'],
        ]);

        $machine = MaintenanceMachine::create([
            'line_code' => strtoupper($validated['line_code']),
            'code' => $validated['code'],
            'name' => $validated['name'],
            'category' => $validated['category'] ?? 'Produksi',
            'location' => $validated['location'] ?? null,
            'manufacturer' => $validated['manufacturer'] ?? null,
            'serial_number' => $validated['serial_number'] ?? null,
            'installed_year' => $validated['installed_year'] ?? null,
            'is_active' => true,
        ]);

        AuditLogger::log('create', $machine, "Tambah master mesin PM: {$machine->code} — {$machine->name} (Line {$machine->line_code})");

        return back()->with('success', "Mesin PM '{$machine->code} — {$machine->name}' berhasil ditambahkan.");
    }

    /** Simpan rencana PM baru. */
    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'maintenance_machine_id' => ['required', 'exists:maintenance_machines,id'],
            'name' => ['required', 'string', 'max:150'],
            'frequency' => ['required', 'in:'.implode(',', MaintenancePmPlan::FREQUENCIES)],
            'frequency_days' => ['required', 'integer', 'min:1', 'max:365'],
            'checklist' => ['nullable', 'string', 'max:3000'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $checklist = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['checklist'] ?? '')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $validated['maintenance_machine_id'],
            'name' => $validated['name'],
            'frequency' => $validated['frequency'],
            'frequency_days' => $validated['frequency_days'],
            'checklist' => $checklist,
            'pic_name' => $validated['pic_name'] ?? null,
            'estimated_hours' => (float) ($validated['estimated_hours'] ?? 0),
            'notes' => $validated['notes'] ?? null,
            'is_active' => true,
        ]);

        if ($checklist !== []) {
            $plan->syncChecklistItemsFromArray($checklist);
        }

        AuditLogger::log('create', $plan, "Tambah rencana PM '{$plan->name}' ({$plan->frequency})");

        return back()->with('success', "Rencana PM '{$plan->name}' berhasil disimpan.");
    }

    /** Ubah rencana PM (frekuensi, PIC, estimasi jam, item cek). */
    public function updatePlan(Request $request, MaintenancePmPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'frequency' => ['required', 'in:'.implode(',', MaintenancePmPlan::FREQUENCIES)],
            'frequency_days' => ['required', 'integer', 'min:1', 'max:365'],
            'checklist' => ['nullable', 'string', 'max:10000'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $checklist = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['checklist'] ?? '')))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->all();

        $plan->update([
            'name' => $validated['name'],
            'frequency' => $validated['frequency'],
            'frequency_days' => $validated['frequency_days'],
            'checklist' => $checklist,
            'pic_name' => $validated['pic_name'] ?: 'Operator & Leader Maintenance Mesin',
            'estimated_hours' => (float) ($validated['estimated_hours'] ?? 0),
            'notes' => $validated['notes'] ?? $plan->notes,
        ]);

        $plan->syncChecklistItemsFromArray($checklist);

        AuditLogger::log('update', $plan, "Ubah rencana PM '{$plan->name}' ({$plan->frequency}, PIC: {$plan->pic_name})");

        return back()->with('success', "Rencana PM '{$plan->name}' berhasil diperbarui.");
    }

    /** Pindahkan hari/tanggal jadwal PM tertentu ke hari kerja lain dalam periode berlaku. */
    public function reschedulePlan(Request $request, MaintenancePmPlan $plan): RedirectResponse
    {
        $pmStart = $this->pmService->pmStartDate();
        $pmEnd = $this->pmService->pmEndDate();

        $validated = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:'.$pmStart->format('Y-m-d'), 'before_or_equal:'.$pmEnd->format('Y-m-d')],
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $fromDate = Carbon::parse($validated['from_date'])->format('Y-m-d');
        $toCarbon = Carbon::parse($validated['to_date'])->startOfDay();
        $toDate = $toCarbon->format('Y-m-d');

        if ($fromDate === $toDate) {
            return back()->with('error', 'Tanggal tujuan sama dengan tanggal jadwal saat ini.');
        }

        if ($toCarbon->isSunday()) {
            return back()->withErrors(['to_date' => 'Tanggal tujuan jatuh pada hari Minggu. Pilih hari kerja (Senin–Sabtu).'])->withInput();
        }

        $holidays = $this->pmService->holidayDates($toCarbon, $toCarbon);
        if (isset($holidays[$toDate])) {
            return back()->withErrors(['to_date' => 'Tanggal tujuan adalah hari libur ('.$holidays[$toDate].'). Pilih hari kerja lainnya.'])->withInput();
        }

        // Jika tanggal asal ada di tabel maintenance_pm_schedules, perbarui langsung agar hasil edit manual tersimpan.
        $existingSchedule = MaintenancePmSchedule::query()
            ->where('maintenance_pm_plan_id', $plan->id)
            ->whereDate('scheduled_date', $fromDate)
            ->first();

        if ($existingSchedule) {
            if ($existingSchedule->requires_running && $toCarbon->isSaturday()) {
                return back()->withErrors(['to_date' => 'PM dengan pengukuran saat mesin hidup hanya boleh dijadwalkan Senin–Jumat.'])->withInput();
            }
            $conflict = MaintenancePmSchedule::query()
                ->where('maintenance_pm_plan_id', $plan->id)
                ->whereDate('scheduled_date', $toDate)
                ->where('id', '!=', $existingSchedule->id)
                ->exists();
            if ($conflict) {
                return back()->withErrors(['to_date' => 'Sudah ada jadwal untuk rencana PM ini pada tanggal tujuan.'])->withInput();
            }
            $existingSchedule->update([
                'scheduled_date' => $toDate,
                'source' => 'manual',
                'updated_by' => Auth::id(),
                'notes' => filled($validated['reason'] ?? null) ? trim((string) $validated['reason']) : $existingSchedule->notes,
            ]);
        } else {
            $overrides = is_array($plan->schedule_overrides) ? $plan->schedule_overrides : [];

            // Jika from_date sebelumnya sudah merupakan hasil pemindahan, perbarui tanggal asalnya.
            $originalKey = array_search($fromDate, $overrides, true);
            if ($originalKey !== false) {
                if ($originalKey === $toDate) {
                    unset($overrides[$originalKey]);
                } else {
                    $overrides[$originalKey] = $toDate;
                }
            } else {
                $overrides[$fromDate] = $toDate;
            }

            $plan->update(['schedule_overrides' => $overrides !== [] ? $overrides : null]);
        }

        // Cegah duplikasi eksekusi PM jika tanggal tujuan sudah memiliki realisasi eksekusi.
        $hasFromExecution = MaintenancePmExecution::query()
            ->where('maintenance_pm_plan_id', $plan->id)
            ->whereDate('scheduled_date', $fromDate)
            ->exists();
        if ($hasFromExecution) {
            $hasTargetExecution = MaintenancePmExecution::query()
                ->where('maintenance_pm_plan_id', $plan->id)
                ->whereDate('scheduled_date', $toDate)
                ->exists();
            if ($hasTargetExecution) {
                return back()->withErrors([
                    'to_date' => 'Sudah ada realisasi eksekusi PM pada tanggal tujuan sehingga jadwal tidak dapat digabung.',
                ])->withInput();
            }
        }

        // Pindahkan juga record eksekusi jika sudah ada pada tanggal lama.
        $execUpdate = ['scheduled_date' => $toDate];
        if (isset($existingSchedule) && $existingSchedule && Schema::hasColumn('maintenance_pm_executions', 'maintenance_pm_schedule_id')) {
            $execUpdate['maintenance_pm_schedule_id'] = $existingSchedule->id;
        }
        MaintenancePmExecution::query()
            ->where('maintenance_pm_plan_id', $plan->id)
            ->whereDate('scheduled_date', $fromDate)
            ->update($execUpdate);

        $reasonSuffix = filled($validated['reason'] ?? null) ? ' — Alasan: '.trim((string) $validated['reason']) : '';
        AuditLogger::log(
            'update',
            $plan,
            "Pindah jadwal PM '{$plan->name}' dari ".Carbon::parse($fromDate)->format('d-m-Y').' ke '.$toCarbon->format('d-m-Y').$reasonSuffix
        );

        return back()->with(
            'success',
            "Jadwal PM '{$plan->name}' dipindahkan dari ".Carbon::parse($fromDate)->format('d-m-Y').' ke '.$toCarbon->format('d-m-Y').'.'
        );
    }

    /** Generate schedule Preventive Maintenance otomatis (HANYA role Super Admin & Kepala Divisi). */
    public function generateSchedule(Request $request): RedirectResponse
    {
        abort_unless(
            in_array(Auth::user()?->role, [Role::SuperAdmin, Role::DivisionHead], true),
            403,
            'Hanya Super Admin dan Kepala Divisi yang diperbolehkan melakukan generate schedule Preventive Maintenance.'
        );

        $simDate = session('system_sim_date') ?: session('sim_date');
        $today = $simDate ? Carbon::parse($simDate)->startOfDay() : now()->startOfDay();

        $validated = $request->validate([
            'start_date' => ['required', 'date', 'after_or_equal:'.$today->format('Y-m-d')],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'line_code' => ['nullable', 'string', 'in:'.implode(',', PreventiveMaintenanceService::LINE_CODES)],
            'custom_rules' => ['nullable', 'string', 'max:2000'],
        ], [
            'start_date.after_or_equal' => 'Tanggal awal tidak boleh kurang dari hari ini ('.$today->format('d-m-Y').'). Generate hanya bisa dilakukan untuk tanggal yang belum terlewati.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
        ]);

        try {
            $res = $this->pmService->generateSchedule(
                $validated['start_date'],
                $validated['end_date'],
                filled($validated['line_code'] ?? null) ? strtoupper((string) $validated['line_code']) : null,
                $validated['custom_rules'] ?? null,
                (int) Auth::id(),
                $today,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['start_date' => $e->getMessage()])->withInput();
        }

        AuditLogger::log(
            'create',
            null,
            sprintf(
                'Generate Schedule PM (%s) periode %s s/d %s: %d jadwal lama dihapus, %d jadwal baru dibuat (%d hari kerja, %d libur/cuti bersama HRD dikecualikan, %d realisasi tetap aman)',
                $res['line_code'],
                $res['start_date'],
                $res['end_date'],
                $res['deleted_previous_count'],
                $res['generated_count'],
                $res['workdays_count'],
                $res['holidays_excluded'],
                $res['preserved_realizations']
            )
        );

        RealtimeNotifier::broadcast('erp.data-changed', [
            'kind' => 'module',
            'module' => 'preventive-maintenance',
            'label' => 'Preventive Maintenance',
            'action' => 'updated',
            'action_label' => 'digenerate',
            'id' => null,
            'title' => "Generate Schedule PM {$res['start_date']} s/d {$res['end_date']}",
            'actor' => Auth::user()?->name ?? 'Kepala Divisi',
            'changed_at' => now()->toISOString(),
        ]);

        $startCarbon = Carbon::parse($validated['start_date']);

        return redirect()->route('preventive-maintenance.index', [
            'line' => $validated['line_code'] ?: null,
            'daily_line' => $validated['line_code'] ?: '',
            'year' => (int) $startCarbon->year,
            'month' => (int) $startCarbon->month,
            'task_date' => $validated['start_date'],
        ])->with(
            'success',
            sprintf(
                'Generate schedule PM berhasil (%s | %s s/d %s): %d jadwal lama dihapus, %d jadwal baru disusun merata di %d hari kerja (rata-rata %s tugas/hari, maks 0.5 jam/mesin, %d libur nasional/cuti bersama HRD dikecualikan). %d data realisasi tetap aman tidak berubah.',
                $res['line_code'],
                $res['start_date'],
                $res['end_date'],
                $res['deleted_previous_count'],
                $res['generated_count'],
                $res['workdays_count'],
                $res['avg_tasks_per_day'],
                $res['holidays_excluded'],
                $res['preserved_realizations']
            )
        );
    }

    /** Edit manual item jadwal PM hasil generate (sesuai role pengelola PM). */
    public function updateSchedule(Request $request, MaintenancePmSchedule $schedule): RedirectResponse
    {
        $validated = $request->validate([
            'scheduled_date' => ['required', 'date'],
            'estimated_hours' => ['required', 'numeric', 'min:0.1', 'max:0.5'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'estimated_hours.max' => 'Waktu pelaksanaan maksimum adalah 0.5 jam (30 menit) per mesin.',
        ]);

        $oldDate = $schedule->scheduled_date->format('Y-m-d');
        $newCarbon = Carbon::parse($validated['scheduled_date'])->startOfDay();
        $newDate = $newCarbon->format('Y-m-d');

        if ($newCarbon->isSunday()) {
            return back()->withErrors(['scheduled_date' => 'Tanggal jadwal tidak boleh hari Minggu (hari kerja Senin–Sabtu).'])->withInput();
        }

        if ($schedule->requires_running && $newCarbon->isSaturday()) {
            return back()->withErrors(['scheduled_date' => 'PM dengan pengukuran saat mesin hidup harus dijadwalkan pada hari Senin–Jumat.'])->withInput();
        }

        $holidays = $this->pmService->holidayDates($newCarbon, $newCarbon);
        if (isset($holidays[$newDate])) {
            return back()->withErrors(['scheduled_date' => 'Tanggal tujuan adalah hari libur ('.$holidays[$newDate].').'])->withInput();
        }

        $hasExecution = MaintenancePmExecution::query()
            ->where('maintenance_pm_plan_id', $schedule->maintenance_pm_plan_id)
            ->whereDate('scheduled_date', $oldDate)
            ->exists();

        if ($hasExecution && $oldDate !== $newDate) {
            return back()->with('error', 'Jadwal ini sudah memiliki data realisasi PM sehingga tanggalnya tidak dapat diubah.');
        }

        $conflict = MaintenancePmSchedule::query()
            ->where('maintenance_pm_plan_id', $schedule->maintenance_pm_plan_id)
            ->whereDate('scheduled_date', $newDate)
            ->where('id', '!=', $schedule->id)
            ->exists();

        if ($conflict) {
            return back()->withErrors(['scheduled_date' => 'Sudah ada jadwal untuk rencana PM ini pada tanggal '.$newCarbon->format('d-m-Y').'.'])->withInput();
        }

        $schedule->update([
            'scheduled_date' => $newDate,
            'estimated_hours' => round((float) $validated['estimated_hours'], 2),
            'pic_name' => filled($validated['pic_name'] ?? null) ? trim((string) $validated['pic_name']) : $schedule->pic_name,
            'notes' => filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
            'source' => 'manual',
            'updated_by' => Auth::id(),
        ]);

        AuditLogger::log('update', $schedule, "Edit manual jadwal PM #{$schedule->id} ke {$newCarbon->format('d-m-Y')} (Est: {$schedule->estimated_hours}j, PIC: {$schedule->pic_name})");

        return back()->with('success', "Jadwal PM berhasil diperbarui ke {$newCarbon->format('d-m-Y')} (Est. {$schedule->estimated_hours} jam).");
    }

    /** Hapus manual satu jadwal hasil generate (hanya jika belum ada realisasi). */
    public function destroySchedule(MaintenancePmSchedule $schedule): RedirectResponse
    {
        $hasExecution = MaintenancePmExecution::query()
            ->where('maintenance_pm_plan_id', $schedule->maintenance_pm_plan_id)
            ->whereDate('scheduled_date', $schedule->scheduled_date->format('Y-m-d'))
            ->exists();

        if ($hasExecution) {
            return back()->with('error', 'Jadwal ini sudah memiliki realisasi PM dan tidak dapat dihapus.');
        }

        $dateLabel = $schedule->scheduled_date->format('d-m-Y');
        $schedule->delete();

        AuditLogger::log('delete', null, "Hapus manual jadwal PM #{$schedule->id} ({$dateLabel})");

        return back()->with('success', "Jadwal PM tanggal {$dateLabel} berhasil dihapus.");
    }

    /** Update item checksheet (Item Check, Metode, Standar, Frekuensi, Tipe Input) langsung per mesin dari halaman Checksheet (HANYA Super Admin & Kepala Divisi). */
    public function updateMachineChecksheet(Request $request, MaintenanceMachine $machine): RedirectResponse
    {
        abort_unless(
            in_array(Auth::user()?->role, [Role::SuperAdmin, Role::DivisionHead], true),
            403,
            'Hanya Super Admin dan Kepala Divisi yang diperbolehkan mengubah checksheet mesin.'
        );
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.item' => ['required', 'string', 'max:200'],
            'items.*.metode' => ['required', 'string', 'max:100'],
            'items.*.standar' => ['required', 'string', 'max:120'],
            'items.*.frequency' => ['required', 'in:'.implode(',', MaintenancePmPlan::FREQUENCIES)],
            'items.*.input_type' => ['required', 'in:OK/NG,Angka'],
        ]);

        $freqDaysMap = [
            'Harian' => 1,
            'Mingguan' => 7,
            '2 Mingguan' => 14,
            'Bulanan' => 30,
            'Triwulan' => 90,
            'Tahunan' => 365,
        ];

        $grouped = [];
        foreach ($validated['items'] as $row) {
            $item = trim(str_replace('|', '/', (string) $row['item']));
            $metode = trim(str_replace('|', '/', (string) $row['metode'])) ?: 'Visual';
            $standar = trim(str_replace('|', '/', (string) $row['standar'])) ?: 'OK';
            $inputType = $row['input_type'] === 'Angka' ? 'Angka' : 'OK/NG';
            $freq = (string) $row['frequency'];

            if ($item === '') {
                continue;
            }

            $grouped[$freq][] = "{$item} | Metode: {$metode} | Standar: {$standar} | Input: {$inputType}";
        }

        if ($grouped === []) {
            return back()->withErrors(['items' => 'Minimal harus ada 1 item check yang valid.']);
        }

        DB::transaction(function () use ($machine, $grouped, $freqDaysMap): void {
            $existingPlans = MaintenancePmPlan::query()
                ->where('maintenance_machine_id', $machine->id)
                ->where('name', 'not like', 'Autonomous Check:%')
                ->orderBy('id')
                ->get();

            $handledPlanIds = [];

            foreach ($grouped as $freq => $lines) {
                $plan = $existingPlans->first(fn ($p) => $p->frequency === $freq && ! in_array($p->id, $handledPlanIds, true));

                if ($plan) {
                    $plan->update([
                        'checklist' => $lines,
                        'is_active' => true,
                    ]);
                    $handledPlanIds[] = $plan->id;
                } else {
                    $created = MaintenancePmPlan::create([
                        'maintenance_machine_id' => $machine->id,
                        'name' => "PM {$freq} — {$machine->name}",
                        'frequency' => $freq,
                        'frequency_days' => $freqDaysMap[$freq] ?? 30,
                        'checklist' => $lines,
                        'pic_name' => 'Operator & Leader Maintenance Mesin',
                        'estimated_hours' => 0.5,
                        'is_active' => true,
                    ]);
                    $handledPlanIds[] = $created->id;
                }
            }

            // Nonaktifkan plan lama yang item-nya sudah dipindahkan / dikosongkan (histori eksekusi tetap aman).
            foreach ($existingPlans as $ep) {
                if (! in_array($ep->id, $handledPlanIds, true) && $ep->is_active) {
                    $ep->update(['is_active' => false]);
                }
            }
        });

        $totalItems = array_sum(array_map('count', $grouped));
        AuditLogger::log('update', $machine, "Update Checksheet mesin {$machine->name} ({$machine->code}): {$totalItems} item check");

        RealtimeNotifier::broadcast('erp.data-changed', [
            'kind' => 'module',
            'module' => 'preventive-maintenance',
            'label' => 'Preventive Maintenance',
            'action' => 'updated',
            'action_label' => 'diperbarui',
            'id' => $machine->id,
            'title' => "Checksheet {$machine->name}",
            'actor' => Auth::user()?->name ?? 'Sistem',
            'changed_at' => now()->toISOString(),
        ]);

        return redirect()->route('preventive-maintenance.print', array_filter([
            'line' => $request->input('return_line'),
            'department' => $request->input('return_department'),
            'month' => $request->input('return_month'),
            'year' => $request->input('return_year'),
            'task_date' => $request->input('return_task_date'),
            'status' => $request->input('return_status', 'pending'),
            'machine_id' => $request->input('return_machine_id'),
        ], fn ($v) => $v !== null && $v !== ''))->with('success', "Checksheet mesin '{$machine->name}' berhasil diperbarui ({$totalItems} item check).");
    }

    /** Nonaktifkan rencana PM. */
    public function destroyPlan(MaintenancePmPlan $plan): RedirectResponse
    {
        $plan->update(['is_active' => false]);

        AuditLogger::log('update', $plan, "Nonaktifkan rencana PM '{$plan->name}'");

        return back()->with('success', "Rencana PM '{$plan->name}' dinonaktifkan.");
    }

    /** Sinkronisasi Master Mesin (listmesin_mtc) & Breakdown (mtc_mesin) dari ERP existing (epindo_master). */
    public function syncFromErp(): RedirectResponse
    {
        $enabled = (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));

        if (! $enabled) {
            return back()->with('error', 'Koneksi epindo_master belum aktif.');
        }

        $m = DB::connection('epindo_master');
        $machinesCreated = 0;
        $machinesUpdated = 0;
        $machinesSkipped = 0;
        $machineMap = [];

        foreach ($m->table('listmesin_mtc')->orderBy('id')->get() as $lm) {
            $rawName = trim((string) ($lm->nama_mesin ?? ''));
            $rawLine = trim((string) ($lm->line ?? ''));

            // Lewati baris header CSV kotor di listmesin_mtc (mis. id=321: line="line", nama_mesin="nama_mesin").
            if (
                $rawName === ''
                || strcasecmp($rawName, 'nama_mesin') === 0
                || strcasecmp($rawLine, 'line') === 0
            ) {
                $machinesSkipped++;

                continue;
            }

            $line = strtoupper($rawLine !== '' ? $rawLine : 'GENERAL');
            if ($line === 'PZ5') {
                $line = 'PZ6';
            } elseif ($line === 'PHC1') {
                $line = 'PHC';
            }
            $line = substr($line, 0, 20);

            $name = substr($rawName, 0, 150);
            $sn = trim((string) ($lm->no_seri ?? ''));
            $sn = $sn !== '' ? substr($sn, 0, 100) : null;
            $loc = trim((string) ($lm->type_mesin ?? ''));
            $loc = $loc !== '' ? substr($loc, 0, 100) : null;
            $maker = trim((string) ($lm->maker ?? ''));
            $maker = $maker !== '' ? substr($maker, 0, 100) : null;

            $installedYear = null;
            foreach ([$lm->tgl_pakai ?? null, $lm->tgl_beli ?? null] as $dateCandidate) {
                if ($dateCandidate && preg_match('/^(\d{4})/', (string) $dateCandidate, $ym)) {
                    $yr = (int) $ym[1];
                    if ($yr >= 1970 && $yr <= 2100) {
                        $installedYear = $yr;
                        break;
                    }
                }
            }

            $candidateCode = substr($sn ?: ('ERP-M-'.$lm->id), 0, 40);

            // Cocokkan ke mesin lokal yang sudah ada (code -> line+serial_number -> line+nama)
            // agar mesin hasil impor Excel yang sudah punya rencana PM tidak terduplikasi.
            $existing = MaintenanceMachine::where('code', $candidateCode)->first();
            if (! $existing && $sn !== null) {
                $existing = MaintenanceMachine::where('line_code', $line)
                    ->where('serial_number', $sn)
                    ->first();
            }
            if (! $existing) {
                $existing = MaintenanceMachine::where('line_code', $line)
                    ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                    ->first();
            }

            $hasErpIdCol = Schema::hasColumn('maintenance_machines', 'erp_listmesin_id');
            if ($existing) {
                $upd = [
                    'location' => $existing->location ?: $loc,
                    'manufacturer' => $maker ?: $existing->manufacturer,
                    'serial_number' => $existing->serial_number ?: $sn,
                    'installed_year' => $installedYear ?: $existing->installed_year,
                    'is_active' => true,
                ];
                if ($hasErpIdCol && ! $existing->erp_listmesin_id) {
                    $upd['erp_listmesin_id'] = (int) $lm->id;
                }
                $existing->update($upd);
                $machineMap[$lm->id] = $existing;
                $machinesUpdated++;
            } else {
                // Pastikan kode unik jika ada no_seri ganda di listmesin_mtc.
                $code = $candidateCode;
                if (MaintenanceMachine::where('code', $code)->exists()) {
                    $code = substr('ERP-M-'.$lm->id, 0, 40);
                }

                $createData = [
                    'code' => $code,
                    'name' => $name,
                    'line_code' => $line,
                    'category' => 'Produksi',
                    'location' => $loc,
                    'manufacturer' => $maker,
                    'serial_number' => $sn,
                    'installed_year' => $installedYear,
                    'is_active' => true,
                ];
                if ($hasErpIdCol) {
                    $createData['erp_listmesin_id'] = (int) $lm->id;
                }
                $machine = MaintenanceMachine::create($createData);
                $machineMap[$lm->id] = $machine;
                $machinesCreated++;
            }
        }

        $pmPlansSynced = 0;

        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $breakdownsCreated = 0;
        $existingNomors = array_flip(
            RepairOrder::where('nomor', 'like', 'ERP-MTC-%')->pluck('nomor')->all()
        );
        $mtcRows = $m->table('mtc_mesin')
            ->where('tgl', '>=', $minDate)
            ->orderByDesc('id')
            ->get();
        foreach ($mtcRows as $r) {
            $nomor = 'ERP-MTC-'.$r->id;
            if (isset($existingNomors[$nomor])) {
                continue;
            }
            $existingNomors[$nomor] = true;

            $mc = $machineMap[$r->id_mesin] ?? null;
            $line = $mc?->line_code ?: 'PZ6';
            $startedAt = ($r->tgl_mulai && $r->jam_mulai) ? "{$r->tgl_mulai} {$r->jam_mulai}" : null;
            $completedAt = ($r->tgl_selesai && $r->jam_selesai) ? "{$r->tgl_selesai} {$r->jam_selesai}" : null;
            $downtimeHours = 0.0;
            if ($startedAt && $completedAt) {
                try {
                    $downtimeHours = round(max(0, Carbon::parse($startedAt)->diffInMinutes(Carbon::parse($completedAt)) / 60), 2);
                } catch (\Throwable) {
                }
            }

            $reqDate = $r->tgl ?: now()->toDateString();
            $commitDate = $r->tgl_selesai ?: $reqDate;

            RepairOrder::create([
                'nomor' => $nomor,
                'tanggal_request' => $reqDate,
                'waktu_request' => $r->jam_buat,
                'kepada' => 'Maintenance',
                'dari_line' => $line,
                'nama_alat' => $mc?->name ?: ('Mesin #'.$r->id_mesin),
                'detail' => substr(trim((string) ($r->masalah ?: '-')), 0, 2000),
                'penyebab' => $r->penyebab ? substr(trim((string) $r->penyebab), 0, 1000) : null,
                'tindakan' => $r->perbaikan ? substr(trim((string) $r->perbaikan), 0, 2000) : null,
                'hasil_pekerjaan' => $r->hasil_perbaikan ? substr(trim((string) $r->hasil_perbaikan), 0, 1000) : null,
                'initial_commitment_date' => $commitDate,
                'effective_commitment_date' => $commitDate,
                'started_at' => $startedAt,
                'completed_at' => $completedAt,
                'repair_hours' => $downtimeHours,
                'downtime_hours' => $downtimeHours,
                'status' => $completedAt ? RepairStatus::Completed : RepairStatus::InProgress,
            ]);
            $breakdownsCreated++;
        }

        AuditLogger::log('sync', null, "Sinkron Maintenance ERP: {$machinesCreated} mesin baru, {$machinesUpdated} diperbarui, {$pmPlansSynced} rencana PM, {$breakdownsCreated} breakdown");

        return back()->with('success', "Sinkronisasi Maintenance ERP selesai: {$machinesCreated} mesin baru, {$machinesUpdated} mesin diperbarui, {$pmPlansSynced} rencana PM disinkronkan, & {$breakdownsCreated} riwayat breakdown/SPP ditambahkan.");
    }

    /**
     * Daftar tabel mentah Preventive Maintenance yang diizinkan untuk ditampilkan / diekspor.
     *
     * @return array<string, string>
     */
    private function allowedRawTables(): array
    {
        return [
            'maintenance_machines' => 'Master Mesin (maintenance_machines)',
            'maintenance_pm_plans' => 'Rencana PM & Checklist (maintenance_pm_plans)',
            'maintenance_pm_schedules' => 'Jadwal PM (maintenance_pm_schedules)',
            'maintenance_pm_executions' => 'Realisasi / Eksekusi PM (maintenance_pm_executions)',
        ];
    }

    /**
     * Halaman penampil tabel database mentah Preventive Maintenance.
     */
    public function rawTables(Request $request): View
    {
        $tables = $this->allowedRawTables();
        $activeTable = (string) $request->input('table', 'maintenance_pm_plans');
        if (! array_key_exists($activeTable, $tables)) {
            $activeTable = 'maintenance_pm_plans';
        }

        $search = trim((string) $request->input('q', ''));
        $perPage = max(10, min(200, (int) $request->input('per_page', 50)));

        $counts = [];
        foreach (array_keys($tables) as $t) {
            $counts[$t] = Schema::hasTable($t) ? DB::table($t)->count() : null;
        }

        $columns = [];
        $rows = null;
        if (Schema::hasTable($activeTable)) {
            $columns = Schema::getColumnListing($activeTable);
            $query = DB::table($activeTable);
            if ($search !== '' && $columns !== []) {
                $query->where(function ($q) use ($columns, $search) {
                    foreach ($columns as $col) {
                        $q->orWhere($col, 'like', '%'.$search.'%');
                    }
                });
            }
            if (in_array('id', $columns, true)) {
                $query->orderBy('id');
            }
            $rows = $query->paginate($perPage)->withQueryString();
        }

        return view('preventive-maintenance.raw', [
            'tables' => $tables,
            'activeTable' => $activeTable,
            'counts' => $counts,
            'columns' => $columns,
            'rows' => $rows,
            'search' => $search,
            'perPage' => $perPage,
        ]);
    }

    /**
     * Unduh seluruh isi tabel mentah Preventive Maintenance sebagai file CSV (UTF-8 BOM, siap buka di Excel).
     */
    public function exportRawTable(Request $request, string $table): StreamedResponse
    {
        $tables = $this->allowedRawTables();
        abort_unless(array_key_exists($table, $tables) && Schema::hasTable($table), 404);

        $columns = Schema::getColumnListing($table);
        $search = trim((string) $request->input('q', ''));
        $filename = $table.'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($table, $columns, $search) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $columns);

            $query = DB::table($table);
            if ($search !== '' && $columns !== []) {
                $query->where(function ($q) use ($columns, $search) {
                    foreach ($columns as $col) {
                        $q->orWhere($col, 'like', '%'.$search.'%');
                    }
                });
            }
            if (in_array('id', $columns, true)) {
                $query->orderBy('id');
            }

            foreach ($query->cursor() as $row) {
                $line = [];
                foreach ($columns as $col) {
                    $val = $row->{$col} ?? '';
                    $line[] = is_scalar($val) ? (string) $val : json_encode($val, JSON_UNESCAPED_UNICODE);
                }
                fputcsv($out, $line);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
