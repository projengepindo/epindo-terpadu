<?php

namespace App\Http\Controllers;

use App\Enums\RepairStatus;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Models\RepairOrder;
use App\Services\AuditLogger;
use App\Services\PreventiveMaintenanceService;
use App\Services\RealtimeNotifier;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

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
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', (int) now()->month)));
        $line = $request->string('line')->toString();
        $lineCode = in_array(strtoupper($line), PreventiveMaintenanceService::LINE_CODES, true)
            ? strtoupper($line)
            : null;

        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;

        $pmStartDate = $this->pmService->pmStartDate();
        $defaultTaskDate = ($refDate ?? now()->startOfDay())->lt($pmStartDate)
            ? $pmStartDate->format('Y-m-d')
            : ($refDate ?? now()->startOfDay())->format('Y-m-d');
        $taskDate = $request->filled('task_date')
            ? Carbon::parse($request->string('task_date')->toString())->format('Y-m-d')
            : $defaultTaskDate;
        $picFilter = trim($request->string('pic')->toString());
        $department = trim($request->string('department')->toString());

        $historyLineRaw = strtoupper(trim($request->string('history_line')->toString()));
        $historyLine = in_array($historyLineRaw, PreventiveMaintenanceService::LINE_CODES, true)
            ? $historyLineRaw
            : $lineCode;
        $historyMachineId = $request->filled('history_mesin') ? max(0, (int) $request->input('history_mesin')) : null;
        $historyFrom = trim($request->string('history_from')->toString());
        $historyTo = trim($request->string('history_to')->toString());

        $summary = $this->pmService->summary($lineCode, $year, $month, $refDate);
        $dailyTasks = $this->pmService->dailyManpowerTasks($taskDate, $lineCode, $picFilter !== '' ? $picFilter : null);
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

        return view('preventive-maintenance.index', [
            'summary' => $summary,
            'dailyTasks' => $dailyTasks,
            'masterSchedule' => $masterSchedule,
            'machineHistory' => $machineHistory,
            'taskDate' => $taskDate,
            'picFilter' => $picFilter,
            'department' => $department,
            'historyLine' => $historyLine,
            'historyMachineId' => $historyMachineId,
            'historyFrom' => $historyFrom,
            'historyTo' => $historyTo,
            'pmStartDate' => $pmStartDate->format('Y-m-d'),
            'findings' => $this->pmService->findingsRecap($lineCode, $year, $month),
            'machines' => $this->pmService->machines($lineCode),
            'plans' => $this->pmService->plans($lineCode),
            'executions' => $this->pmService->executions($lineCode, $year, $month),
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
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', (int) now()->month)));
        $line = strtoupper($request->string('line')->toString());
        $lineCode = in_array($line, PreventiveMaintenanceService::LINE_CODES, true) ? $line : null;
        $department = trim($request->string('department')->toString());
        $taskDate = $request->filled('task_date')
            ? Carbon::parse($request->string('task_date')->toString())->format('Y-m-d')
            : null;
        $workPeriod = $request->filled('period') ? max(1, (int) $request->input('period')) : null;

        $printData = $this->pmService->printSheets(
            $lineCode,
            $year,
            $month,
            $taskDate,
            $workPeriod,
            $department !== '' ? $department : null,
        );

        return view('preventive-maintenance.print', [
            'printData' => $printData,
            'lineCodes' => PreventiveMaintenanceService::LINE_CODES,
        ]);
    }

    /** Print-out PDF Master Schedule Preventive Maintenance 1 Tahun. */
    public function printMasterSchedule(Request $request): View
    {
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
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
        ]);

        $plan = MaintenancePmPlan::with('machine')->findOrFail($validated['maintenance_pm_plan_id']);
        $machine = $plan->machine;

        $execution = MaintenancePmExecution::updateOrCreate(
            [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => Carbon::parse($validated['scheduled_date'])->format('Y-m-d'),
            ],
            [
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
            ]
        );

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
                'month' => $request->input('return_month', 12),
                'year' => $request->input('return_year', 2026),
                'period' => $request->input('return_period', 1),
                'task_date' => $request->input('return_task_date'),
            ])->with('success', $msg);
        }

        return back()->with('success', $msg);
    }

    /** Sinkronkan rekap % PM completion ke KPI MNT-01. */
    public function syncKpi(Request $request): RedirectResponse
    {
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = max(1, min(12, (int) $request->input('month', (int) now()->month)));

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

        AuditLogger::log('create', $plan, "Tambah rencana PM '{$plan->name}' ({$plan->frequency})");

        return back()->with('success', "Rencana PM '{$plan->name}' berhasil disimpan.");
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
        $machineMap = [];

        foreach ($m->table('listmesin_mtc')->get() as $lm) {
            $code = trim((string) ($lm->no_seri ?: 'ERP-M-'.$lm->id));
            if ($code === '') {
                $code = 'ERP-M-'.$lm->id;
            }
            $code = substr($code, 0, 40);
            $line = strtoupper(trim((string) ($lm->line ?: 'ALL')));
            if ($line === 'PZ5') {
                $line = 'PZ6';
            } elseif ($line === 'PHC1') {
                $line = 'PHC';
            }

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

            $machine = MaintenanceMachine::updateOrCreate(
                ['code' => $code],
                [
                    'name' => substr(trim((string) ($lm->nama_mesin ?: 'Mesin #'.$lm->id)), 0, 150),
                    'line_code' => substr($line, 0, 20),
                    'location' => ($loc = trim((string) ($lm->type_mesin ?? ''))) !== '' ? substr($loc, 0, 100) : null,
                    'manufacturer' => ($maker = trim((string) ($lm->maker ?? ''))) !== '' ? substr($maker, 0, 100) : null,
                    'serial_number' => ($sn = trim((string) ($lm->no_seri ?? ''))) !== '' ? substr($sn, 0, 100) : null,
                    'installed_year' => $installedYear,
                    'is_active' => true,
                ]
            );
            $machineMap[$lm->id] = $machine;
            if ($machine->wasRecentlyCreated) {
                $machinesCreated++;
            } else {
                $machinesUpdated++;
            }
        }

        $pmPlansSynced = 0;

        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $breakdownsCreated = 0;
        $mtcRows = $m->table('mtc_mesin')
            ->whereDate('tgl', '>=', $minDate)
            ->orderByDesc('id')
            ->get();
        foreach ($mtcRows as $r) {
            $nomor = 'ERP-MTC-'.$r->id;
            if (RepairOrder::where('nomor', $nomor)->exists()) {
                continue;
            }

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
}
