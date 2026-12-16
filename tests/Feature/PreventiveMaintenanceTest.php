<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmExecution;
use App\Models\MaintenancePmPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreventiveMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'super@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
            'is_active' => true,
        ]);
    }

    private function makeMachine(string $code = 'PZ6-001'): MaintenanceMachine
    {
        return MaintenanceMachine::create([
            'line_code' => 'PZ6',
            'code' => $code,
            'name' => 'Rectifier '.$code,
            'category' => 'Produksi',
            'is_active' => true,
        ]);
    }

    private function makePlan(MaintenanceMachine $machine): MaintenancePmPlan
    {
        return MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => 'Cek rectifier',
            'frequency' => 'Mingguan',
            'frequency_days' => 7,
            'checklist' => ['Kabel', 'Kipas'],
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('preventive-maintenance.index'))
            ->assertRedirect(route('login'));
    }

    public function test_index_page_renders_for_authenticated_user(): void
    {
        $this->actingAs($this->admin)
            ->get(route('preventive-maintenance.index', ['year' => 2026, 'month' => 12]))
            ->assertOk();
    }

    public function test_machine_can_be_created_and_code_must_be_unique(): void
    {
        $payload = [
            'line_code' => 'pz6',
            'code' => 'PZ6-100',
            'name' => 'Pompa Filter',
        ];

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.machines.store'), $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('maintenance_machines', [
            'code' => 'PZ6-100',
            'line_code' => 'PZ6',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.machines.store'), $payload)
            ->assertSessionHasErrors('code');

        $this->assertSame(1, MaintenanceMachine::where('code', 'PZ6-100')->count());
    }

    public function test_only_privileged_roles_can_manage_machines_and_plans(): void
    {
        $machine = $this->makeMachine();
        $plan = $this->makePlan($machine);

        $staff = User::create([
            'name' => 'Staf',
            'email' => 'staf@test.local',
            'password' => 'password',
            'role' => Role::Staff,
            'is_active' => true,
        ]);

        $this->actingAs($staff)
            ->post(route('preventive-maintenance.machines.store'), [
                'line_code' => 'PZ6', 'code' => 'PZ6-999', 'name' => 'Mesin Staf',
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->delete(route('preventive-maintenance.plans.destroy', $plan))
            ->assertForbidden();

        $this->actingAs($staff)
            ->put(route('preventive-maintenance.plans.update', $plan), [
                'name' => 'Diubah Staf',
                'frequency' => 'Bulanan',
                'frequency_days' => 30,
            ])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->put(route('preventive-maintenance.plans.update', $plan), [
                'name' => 'Cek rectifier revisi',
                'frequency' => 'Bulanan',
                'frequency_days' => 30,
                'pic_name' => 'Operator & Leader Maintenance Mesin',
                'estimated_hours' => 2,
                'checklist' => "Cek kabel\nCek kipas",
            ])
            ->assertRedirect();

        $plan->refresh();
        $this->assertSame('Cek rectifier revisi', $plan->name);
        $this->assertSame('Bulanan', $plan->frequency);
        $this->assertSame('Operator & Leader Maintenance Mesin', $plan->pic_name);
        $this->assertSame(['Cek kabel', 'Cek kipas'], $plan->checklist);

        $this->actingAs($staff)
            ->post(route('preventive-maintenance.sync-erp'))
            ->assertForbidden();

        $this->assertDatabaseMissing('maintenance_machines', ['code' => 'PZ6-999']);
        $this->assertTrue($plan->fresh()->is_active);

        // Staf tetap boleh menginput hasil eksekusi PM.
        $this->actingAs($staff)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2026-12-15',
                'status' => 'selesai',
            ])
            ->assertRedirect();
    }

    public function test_plan_can_be_created_with_checklist_and_validates_frequency(): void
    {
        $machine = $this->makeMachine();

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.plans.store'), [
                'maintenance_machine_id' => $machine->id,
                'name' => 'Cek rectifier',
                'frequency' => 'Mingguan',
                'frequency_days' => 7,
                'checklist' => "Kabel\n\nKipas\r\nOli",
            ])
            ->assertRedirect();

        $plan = MaintenancePmPlan::firstOrFail();
        $this->assertSame(['Kabel', 'Kipas', 'Oli'], $plan->checklist);
        $this->assertTrue($plan->is_active);

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.plans.store'), [
                'maintenance_machine_id' => $machine->id,
                'name' => 'Frekuensi salah',
                'frequency' => 'Setiap Jam',
                'frequency_days' => 7,
            ])
            ->assertSessionHasErrors('frequency');
    }

    public function test_plan_is_deactivated_not_deleted(): void
    {
        $plan = $this->makePlan($this->makeMachine());

        $this->actingAs($this->admin)
            ->delete(route('preventive-maintenance.plans.destroy', $plan))
            ->assertRedirect();

        $this->assertFalse($plan->fresh()->is_active);
        $this->assertDatabaseHas('maintenance_pm_plans', ['id' => $plan->id]);
    }

    public function test_execution_is_saved_and_resubmission_updates_same_row(): void
    {
        $plan = $this->makePlan($this->makeMachine());

        $payload = [
            'maintenance_pm_plan_id' => $plan->id,
            'scheduled_date' => '2026-12-15',
            'execution_date' => '2026-12-15',
            'status' => 'selesai',
            'executor_name' => 'Teknisi A',
            'actual_hours' => 1.5,
        ];

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.executions.store'), $payload)
            ->assertRedirect();

        $this->assertDatabaseCount('maintenance_pm_executions', 1);

        $execution = MaintenancePmExecution::firstOrFail();
        $this->assertSame('PZ6', $execution->line_code);
        $this->assertSame('selesai', $execution->status);
        $this->assertTrue($execution->isCompleted());

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.executions.store'), array_merge($payload, [
                'status' => 'tidak_dilakukan',
            ]))
            ->assertRedirect();

        $this->assertDatabaseCount('maintenance_pm_executions', 1);
        $this->assertSame('tidak_dilakukan', $execution->fresh()->status);
        $this->assertFalse($execution->fresh()->isCompleted());
    }

    public function test_execution_rejects_invalid_status(): void
    {
        $plan = $this->makePlan($this->makeMachine());

        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.executions.store'), [
                'maintenance_pm_plan_id' => $plan->id,
                'scheduled_date' => '2026-12-15',
                'status' => 'asal-asalan',
            ])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('maintenance_pm_executions', 0);
    }

    public function test_scheduled_dates_skip_sundays_and_respect_pm_start_date(): void
    {
        config([
            'epindo.pm_start_date' => '2026-12-15',
            'epindo.national_holidays' => [],
        ]);

        $plan = $this->makePlan($this->makeMachine());

        $dates = $plan->scheduledDates('2026-12-01', '2026-12-31');

        $this->assertNotEmpty($dates);
        $this->assertSame('2026-12-15', $dates[0]);

        foreach ($dates as $date) {
            $this->assertGreaterThanOrEqual('2026-12-15', $date);
            $this->assertNotSame('0', date('w', strtotime($date)), "{$date} jatuh pada hari Minggu.");
        }
    }

    public function test_schedule_is_active_strictly_for_2027_and_populates_all_twelve_months(): void
    {
        $this->makePlan($this->makeMachine());

        /** @var \App\Services\PreventiveMaintenanceService $service */
        $service = app(\App\Services\PreventiveMaintenanceService::class);

        $this->assertSame('2027-01-01', $service->pmStartDate()->format('Y-m-d'));
        $this->assertSame('2027-12-31', $service->pmEndDate()->format('Y-m-d'));

        // Di luar periode 2027 tidak ada jadwal.
        $this->assertSame(0, $service->summary(null, 2026, 12)['scheduled_total']);
        $this->assertSame(0, $service->summary(null, 2028, 1)['scheduled_total']);

        // Januari & Desember 2027 aktif dan melewati libur nasional (1 Jan & 25 Des 2027).
        $jan2027 = $service->summary(null, 2027, 1);
        $dec2027 = $service->summary(null, 2027, 12);

        $this->assertGreaterThan(0, $jan2027['scheduled_total']);
        $this->assertGreaterThan(0, $dec2027['scheduled_total']);

        $janDates = array_column($jan2027['rows'], 'scheduled_date_iso');
        $decDates = array_column($dec2027['rows'], 'scheduled_date_iso');
        $this->assertNotContains('2027-01-01', $janDates);
        $this->assertNotContains('2027-12-25', $decDates);

        // Master Schedule 2027 terisi penuh untuk 12 bulan (Jan–Des).
        $master = $service->masterSchedule(2027);
        $this->assertCount(1, $master['rows']);
        for ($m = 1; $m <= 12; $m++) {
            $this->assertGreaterThan(0, $master['rows'][0]['months'][$m]['scheduled'], "Bulan {$m}/2027 harus terjadwal.");
        }
    }

    public function test_privileged_role_can_reschedule_pm_day_and_staff_cannot(): void
    {
        $plan = $this->makePlan($this->makeMachine());

        /** @var \App\Services\PreventiveMaintenanceService $service */
        $service = app(\App\Services\PreventiveMaintenanceService::class);
        $janDates = array_column($service->summary(null, 2027, 1)['rows'], 'scheduled_date_iso');
        $origDate = $janDates[0];
        $targetDate = '2027-01-12'; // Selasa, bukan libur nasional

        $staff = User::create([
            'name' => 'Staf PM',
            'email' => 'staf.pm@test.local',
            'password' => 'password',
            'role' => Role::Staff,
            'is_active' => true,
        ]);

        // Staf ditolak.
        $this->actingAs($staff)
            ->post(route('preventive-maintenance.plans.reschedule', $plan), [
                'from_date' => $origDate,
                'to_date' => $targetDate,
            ])
            ->assertForbidden();

        // Hari Minggu ditolak (2027-01-10 adalah Minggu).
        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.plans.reschedule', $plan), [
                'from_date' => $origDate,
                'to_date' => '2027-01-10',
            ])
            ->assertSessionHasErrors('to_date');

        // Super Admin berhasil memindahkan hari.
        $this->actingAs($this->admin)
            ->post(route('preventive-maintenance.plans.reschedule', $plan), [
                'from_date' => $origDate,
                'to_date' => $targetDate,
                'reason' => 'Penyesuaian jadwal produksi',
            ])
            ->assertRedirect();

        $updatedJanDates = array_column($service->summary(null, 2027, 1)['rows'], 'scheduled_date_iso');
        $this->assertNotContains($origDate, $updatedJanDates);
        $this->assertContains($targetDate, $updatedJanDates);
    }
}
