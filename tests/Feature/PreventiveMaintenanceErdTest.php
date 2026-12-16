<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\MachineSparepart;
use App\Models\MachineSparepartMovement;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Models\MaintenancePmSchedule;
use App\Models\RepairOrder;
use App\Models\User;
use App\Services\PreventiveMaintenanceService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreventiveMaintenanceErdTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_generated_and_ungenerated_plans_preserve_persisted_schedules(): void
    {
        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-MIX-01',
            'name' => 'Pompa Sirkulasi Mix Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $generatedPlan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Plan Generated',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        $ungeneratedPlan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Plan Belum Generate',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        MaintenancePmSchedule::create([
            'maintenance_pm_plan_id' => $generatedPlan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-03-10',
            'estimated_hours' => 0.5,
            'requires_running' => false,
            'source' => 'generated',
        ]);

        $service = app(PreventiveMaintenanceService::class);
        $plans = MaintenancePmPlan::with('machine')->whereIn('id', [$generatedPlan->id, $ungeneratedPlan->id])->get();
        $schedule = $service->buildBalancedMonthlySchedule(
            $plans,
            Carbon::parse('2027-03-01'),
            Carbon::parse('2027-03-31')
        );

        $this->assertSame(['2027-03-10'], $schedule[$generatedPlan->id] ?? []);
        $this->assertNotEmpty($schedule[$ungeneratedPlan->id] ?? []);
    }

    public function test_execution_unique_constraint_prevents_duplicate_plan_and_date(): void
    {
        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-UNIQ-01',
            'name' => 'Rectifier Unique Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Cek Tegangan',
            'frequency' => 'Mingguan',
            'frequency_days' => 7,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        MaintenancePmExecution::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-04-05',
            'status' => 'selesai',
        ]);

        $this->expectException(QueryException::class);

        MaintenancePmExecution::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-04-05',
            'status' => 'sebagian',
        ]);
    }

    public function test_store_execution_links_schedule_and_user_foreign_keys(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin]);

        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-FK-01',
            'name' => 'Hoist FK Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Inspeksi Sling',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        $sched = MaintenancePmSchedule::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-05-12',
            'estimated_hours' => 0.5,
            'requires_running' => false,
            'source' => 'generated',
            'generated_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->post(route('preventive-maintenance.executions.store'), [
            'maintenance_pm_plan_id' => $plan->id,
            'scheduled_date' => '2027-05-12',
            'execution_date' => '2027-05-12',
            'status' => 'selesai',
            'verified_by' => 'Leader MTC',
            'actual_hours' => 0.5,
        ]);

        $response->assertRedirect();

        $exec = MaintenancePmExecution::where('maintenance_pm_plan_id', $plan->id)->firstOrFail();
        $this->assertSame($sched->id, $exec->maintenance_pm_schedule_id);
        $this->assertSame($user->id, $exec->executor_user_id);
        $this->assertSame($user->id, $exec->verified_by_user_id);
        $this->assertNotNull($exec->verified_at);
        $this->assertSame($sched->id, $exec->schedule?->id);
        $this->assertSame($exec->id, $sched->fresh()->execution?->id);
    }

    public function test_master_schedule_excludes_autonomous_check_plans(): void
    {
        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-AUTO-01',
            'name' => 'Bak Auto Exclude Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Autonomous Check: Bersihkan Bak',
            'frequency' => 'Harian',
            'frequency_days' => 1,
            'estimated_hours' => 0.25,
            'is_active' => true,
        ]);

        $master = app(PreventiveMaintenanceService::class)->masterSchedule(2027, 'PZ6');
        $this->assertSame([], $master['rows']);
    }

    public function test_staff_cannot_access_raw_tables_or_sync_kpi(): void
    {
        $staff = User::factory()->create(['role' => Role::Staff]);

        $this->actingAs($staff)
            ->get(route('preventive-maintenance.raw'))
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('preventive-maintenance.kpi-sync'), ['year' => 2027, 'month' => 1])
            ->assertForbidden();
    }

    public function test_executed_late_pm_is_counted_as_completed_in_master_schedule(): void
    {
        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-LATE-01',
            'name' => 'Filter Late Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Cek Filter',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        MaintenancePmSchedule::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-06-10',
            'estimated_hours' => 0.5,
            'requires_running' => false,
            'source' => 'generated',
        ]);

        MaintenancePmExecution::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-06-10',
            'execution_date' => '2027-06-12',
            'status' => 'terlambat',
        ]);

        $master = app(PreventiveMaintenanceService::class)->masterSchedule(2027, 'PZ6');
        $this->assertCount(1, $master['rows']);
        $this->assertSame(100.0, $master['rows'][0]['months'][6]['pct']);
    }

    public function test_pm_finding_can_create_linked_repair_order_and_surfaces_in_findings_recap(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-SPP-01',
            'name' => 'Pompa Filter SPP Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Inspeksi Seal Pompa',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);

        MaintenancePmSchedule::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-07-08',
            'estimated_hours' => 0.5,
            'requires_running' => false,
            'source' => 'generated',
        ]);

        $exec = MaintenancePmExecution::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-07-08',
            'execution_date' => '2027-07-08',
            'status' => 'sebagian',
            'findings' => 'Seal pompa bocor halus saat tekanan tinggi',
            'action_taken' => 'Kencangkan baut flange sementara',
        ]);

        $this->actingAs($user)
            ->get(route('surat-perintaan-perbaikan.create', ['pm_execution_id' => $exec->id]))
            ->assertOk()
            ->assertSee('Pompa Filter SPP Test')
            ->assertSee('Seal pompa bocor halus saat tekanan tinggi')
            ->assertSee('name="source_pm_execution_id"', false);

        $response = $this->actingAs($user)->post(route('surat-perintaan-perbaikan.store'), [
            'nomor' => 'SPP/PZ6/2027/07/901',
            'tanggal_request' => '2027-07-08',
            'waktu_request' => '09:15',
            'kepada' => 'Maintenance',
            'dari_line' => 'PZ6',
            'nama_alat' => '[PZ6-TEST-SPP-01] Pompa Filter SPP Test',
            'detail' => 'Tindak lanjut temuan PM: Seal pompa bocor halus saat tekanan tinggi',
            'source_pm_execution_id' => $exec->id,
            'jobs' => [
                [
                    'jenis_pekerjaan' => 'Ganti mechanical seal pompa',
                    'unit' => 1,
                    'satuan' => 'Set',
                    'target_date' => '2027-07-10',
                    'realisasi' => 0,
                ],
            ],
        ]);

        $response->assertRedirect();

        $order = RepairOrder::where('nomor', 'SPP/PZ6/2027/07/901')->firstOrFail();
        $this->assertSame($exec->id, $order->source_pm_execution_id);
        $this->assertSame($machine->id, $order->maintenance_machine_id);
        $this->assertSame($exec->id, $order->sourcePmExecution?->id);
        $this->assertSame($machine->id, $order->maintenanceMachine?->id);
        $this->assertCount(1, $exec->fresh()->repairOrders);

        $recap = app(PreventiveMaintenanceService::class)->findingsRecap('PZ6', 2027, 7);
        $this->assertCount(1, $recap);
        $this->assertSame('SPP/PZ6/2027/07/901', $recap[0]['items'][0]['repair_order']['nomor'] ?? null);
    }

    public function test_store_execution_records_sparepart_usage_and_blocks_insufficient_stock(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-SP-01',
            'name' => 'Pompa Sparepart Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Ganti Seal Berkala',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'estimated_hours' => 1.0,
            'is_active' => true,
        ]);

        $sparepart = MachineSparepart::create([
            'code' => 'SP-TEST-001',
            'nama_part' => 'Mechanical Seal 25mm',
            'satuan' => 'Pcs',
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'stok_aktual' => 5,
            'qty_min' => 2,
            'harga_satuan' => 150000,
            'is_active' => true,
        ]);

        // Qty melebihi stok -> ditolak dan stok tidak berubah
        $this->actingAs($user)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2027-08-10',
                'execution_date' => '2027-08-10',
                'status' => 'selesai',
                'sparepart_id' => $sparepart->id,
                'sparepart_qty' => 10,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(5.0, (float) $sparepart->fresh()->stok_aktual);
        $this->assertSame(0, MachineSparepartMovement::where('machine_sparepart_id', $sparepart->id)->count());

        // Qty valid -> eksekusi + kartu stok keluar tercatat & terhubung ke eksekusi PM
        $this->actingAs($user)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2027-08-10',
                'execution_date' => '2027-08-10',
                'status' => 'selesai',
                'sparepart_id' => $sparepart->id,
                'sparepart_qty' => 2,
                'sparepart_note' => 'Penggantian seal saat PM bulanan',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $exec = MaintenancePmExecution::where('maintenance_pm_plan_id', $plan->id)->firstOrFail();
        $this->assertSame(3.0, (float) $sparepart->fresh()->stok_aktual);
        $this->assertCount(1, $exec->sparepartMovements);

        $movement = $exec->sparepartMovements->first();
        $this->assertSame('out', $movement->type);
        $this->assertSame(2.0, (float) $movement->qty);
        $this->assertSame(5.0, (float) $movement->stok_sebelum);
        $this->assertSame(3.0, (float) $movement->stok_sesudah);
        $this->assertSame($machine->id, $movement->maintenance_machine_id);
        $this->assertSame($exec->id, $movement->maintenance_pm_execution_id);

        $this->actingAs($user)
            ->get(route('spareparts.index'))
            ->assertOk()
            ->assertSee('PM · Ganti Seal Berkala');
    }

    public function test_plan_and_execution_sync_normalized_checklist_items(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-CHK-01',
            'name' => 'Blower Checklist Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('preventive-maintenance.plans.store'), [
                'maintenance_machine_id' => $machine->id,
                'name' => 'Inspeksi Blower Bulanan',
                'frequency' => 'Bulanan',
                'frequency_days' => 30,
                'estimated_hours' => 0.5,
                'checklist' => "Cek kebocoran seal | Metode: Visual | Standar: Kering | Input: OK/NG\nUkur arus motor | Metode: Clamp meter | Standar: < 12 A | Input: Numeric",
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $plan = MaintenancePmPlan::where('maintenance_machine_id', $machine->id)->firstOrFail();
        $planItems = $plan->items;
        $this->assertCount(2, $planItems);
        $this->assertSame('Cek kebocoran seal', $planItems[0]->item_name);
        $this->assertSame('Visual', $planItems[0]->method);
        $this->assertSame('Kering', $planItems[0]->standard);
        $this->assertSame('OK/NG', $planItems[0]->input_type);
        $this->assertSame('Ukur arus motor', $planItems[1]->item_name);
        $this->assertSame('Numeric', $planItems[1]->input_type);

        $this->actingAs($user)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2027-09-10',
                'execution_date' => '2027-09-10',
                'status' => 'sebagian',
                'checklist_result' => [
                    'OK',
                    [
                        'plan_item_id' => $planItems[1]->id,
                        'status' => 'ng',
                        'measured_value' => '14.5 A',
                        'note' => 'Arus motor di atas standar',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $exec = MaintenancePmExecution::where('maintenance_pm_plan_id', $plan->id)->firstOrFail();
        $execItems = $exec->items;
        $this->assertCount(2, $execItems);
        $this->assertSame($planItems[0]->id, $execItems[0]->maintenance_pm_plan_item_id);
        $this->assertSame('ok', $execItems[0]->result_status);
        $this->assertSame($planItems[1]->id, $execItems[1]->maintenance_pm_plan_item_id);
        $this->assertSame('ng', $execItems[1]->result_status);
        $this->assertSame('14.5 A', $execItems[1]->measured_value);
        $this->assertSame('Arus motor di atas standar', $execItems[1]->note);
    }

    public function test_pm_analytics_recap_aggregates_ng_checklist_items_and_sparepart_cost(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $machine = MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => 'PZ6-TEST-ANA-01',
            'name' => 'Heater Analytics Test',
            'category' => 'Produksi',
            'is_active' => true,
        ]);

        $plan = MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Cek Heater Bulanan',
            'frequency' => 'Bulanan',
            'frequency_days' => 30,
            'checklist' => [
                'Cek elemen heater | Metode: Ohm meter | Standar: < 20 Ohm | Input: Numeric',
            ],
            'estimated_hours' => 0.5,
            'is_active' => true,
        ]);
        $plan->syncChecklistItemsFromArray($plan->checklist);

        MaintenancePmSchedule::create([
            'maintenance_pm_plan_id' => $plan->id,
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'scheduled_date' => '2027-10-12',
            'estimated_hours' => 0.5,
            'requires_running' => false,
            'source' => 'generated',
        ]);

        $sparepart = MachineSparepart::create([
            'code' => 'SP-ANA-001',
            'nama_part' => 'Heater Element 3kW',
            'satuan' => 'Pcs',
            'maintenance_machine_id' => $machine->id,
            'line_code' => 'PZ6',
            'stok_aktual' => 4,
            'qty_min' => 1,
            'harga_satuan' => 250000,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2027-10-12',
                'execution_date' => '2027-10-12',
                'status' => 'sebagian',
                'checklist_result' => [
                    [
                        'plan_item_id' => $plan->items()->first()->id,
                        'status' => 'ng',
                        'measured_value' => '45 Ohm',
                        'note' => 'Elemen mulai lemah',
                    ],
                ],
                'sparepart_id' => $sparepart->id,
                'sparepart_qty' => 2,
            ])
            ->assertRedirect();

        $analytics = app(PreventiveMaintenanceService::class)->checklistNgAndSparepartRecap('PZ6', 2027, 10);
        $this->assertSame(1, $analytics['ng_total']);
        $this->assertSame('Cek elemen heater', $analytics['ng_items'][0]['item_name']);
        $this->assertSame('45 Ohm', $analytics['ng_items'][0]['measured_value']);
        $this->assertSame(1, $analytics['sparepart_tx_count']);
        $this->assertSame(2.0, $analytics['sparepart_total_qty']);
        $this->assertSame(500000.0, $analytics['sparepart_total_cost']);

        $this->actingAs($user)
            ->get(route('preventive-maintenance.index', ['line' => 'PZ6', 'year' => 2027, 'month' => 10]))
            ->assertOk()
            ->assertSee('Item Checklist NG')
            ->assertSee('500.000')
            ->assertSee('Cek elemen heater');

        $print = app(PreventiveMaintenanceService::class)->printSheets('PZ6', 2027, 10, null, null, null, 'done', $machine->id);
        $this->assertCount(1, $print['sheets']);
        $this->assertSame('NG', $print['sheets'][0]['day_meta'][12]['judgment'] ?? null);
        $this->assertSame('NG (45 Ohm)', $print['sheets'][0]['items'][0]['day_values'][12] ?? null);
    }
}
