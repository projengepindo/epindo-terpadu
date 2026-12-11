<?php

namespace Tests\Feature;

use App\Enums\ActualStatus;
use App\Enums\Polarity;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_read_protected_api_endpoints(): void
    {
        foreach ([
            '/api/v1/auth/me',
            '/api/v1/master/departments',
            '/api/v1/master/users',
            '/api/v1/kpi/periods',
            '/api/v1/kpi/actuals',
            '/api/v1/kpi/targets',
            '/api/v1/report/kpi',
            '/api/v1/sales-target',
            '/api/v1/surat-perintaan-perbaikan',
        ] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
    }

    public function test_guest_cannot_store_kpi_actual(): void
    {
        [, $kpi, $period] = $this->makeOrg();

        $this->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 99,
        ])->assertUnauthorized();

        $this->assertDatabaseCount('kpi_actuals', 0);
    }

    public function test_only_super_admin_can_trigger_erp_sync(): void
    {
        $staff = $this->makeUser(Role::Staff, 'staff.sync@test.local');
        $management = $this->makeUser(Role::Management, 'mgmt.sync@test.local');
        $admin = $this->makeUser(Role::SuperAdmin, 'admin.sync@test.local');
        KpiPeriod::create(['year' => 2026, 'month' => 12, 'status' => 'open']);

        $this->actingAs($staff)->postJson('/api/v1/erp/sync-now')->assertForbidden();
        $this->actingAs($management)->postJson('/api/v1/erp/sync-now')->assertForbidden();
        $this->actingAs($admin)->postJson('/api/v1/erp/sync-now')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_user_directory_is_limited_to_master_viewers(): void
    {
        $staff = $this->makeUser(Role::Staff, 'staff.users@test.local');
        $management = $this->makeUser(Role::Management, 'mgmt.users@test.local');

        $this->actingAs($staff)->getJson('/api/v1/master/users')->assertForbidden();
        $this->actingAs($management)->getJson('/api/v1/master/users')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_staff_can_store_draft_for_own_department(): void
    {
        [$department, $kpi, $period] = $this->makeOrg();
        $staff = $this->makeUser(Role::Staff, 'staff.own@test.local', $department);

        $this->actingAs($staff)->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 92.5,
        ])->assertCreated();

        $this->assertDatabaseHas('kpi_actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'status' => ActualStatus::Draft->value,
            'source' => 'api',
            'submitted_by' => null,
        ]);
    }

    public function test_staff_cannot_store_kpi_actual_for_another_department(): void
    {
        [, $kpi, $period] = $this->makeOrg();
        $otherDepartment = Department::create([
            'division_id' => $kpi->department->division_id,
            'code' => 'MNT',
            'name' => 'Maintenance',
        ]);
        $outsider = $this->makeUser(Role::Staff, 'staff.other@test.local', $otherDepartment);

        $this->actingAs($outsider)->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 1,
        ])->assertForbidden();

        $this->assertDatabaseCount('kpi_actuals', 0);
    }

    public function test_api_cannot_set_approved_status_or_overwrite_approved_actual(): void
    {
        [$department, $kpi, $period] = $this->makeOrg();
        $staff = $this->makeUser(Role::Staff, 'staff.approved@test.local', $department);

        $this->actingAs($staff)->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 1,
            'status' => ActualStatus::Approved->value,
        ])->assertUnprocessable();

        KpiActual::create([
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 88,
            'source' => 'manual',
            'status' => ActualStatus::Approved,
        ]);

        $this->actingAs($staff)->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 1,
        ])->assertConflict();

        $this->assertSame('88.0000', KpiActual::where('kpi_id', $kpi->id)->value('actual_value'));
    }

    public function test_api_cannot_store_actual_in_locked_period(): void
    {
        [$department, $kpi, $period] = $this->makeOrg();
        $period->update(['status' => 'locked']);
        $staff = $this->makeUser(Role::Staff, 'staff.locked@test.local', $department);

        $this->actingAs($staff)->postJson('/api/v1/kpi/actuals', [
            'kpi_id' => $kpi->id,
            'kpi_period_id' => $period->id,
            'actual_value' => 1,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('kpi_actuals', 0);
    }

    public function test_inbound_api_key_is_read_from_config(): void
    {
        config(['erp.api.inbound_key' => 'test-inbound-key']);

        $this->getJson('/api/v1/epindo/catalog')->assertUnauthorized();
        $this->getJson('/api/v1/epindo/catalog', ['X-API-Key' => 'wrong-key'])->assertUnauthorized();
        $this->getJson('/api/v1/epindo/catalog', ['X-API-Key' => 'test-inbound-key'])->assertOk();
    }

    public function test_inbound_api_key_is_rejected_when_not_configured(): void
    {
        config(['erp.api.inbound_key' => '']);

        $this->getJson('/api/v1/epindo/catalog', ['X-API-Key' => ''])->assertUnauthorized();
    }

    public function test_inactive_user_cannot_log_in_through_api(): void
    {
        $user = $this->makeUser(Role::Staff, 'inactive@test.local');
        $user->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@test.local',
            'password' => 'password',
        ])->assertForbidden();

        $this->assertGuest();
    }

    /**
     * @return array{0: Department, 1: Kpi, 2: KpiPeriod}
     */
    private function makeOrg(): array
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'PLT',
            'name' => 'Plating',
        ]);

        $kpi = Kpi::create([
            'department_id' => $department->id,
            'code' => 'PLT-01',
            'name' => 'First Pass Yield',
            'unit' => '%',
            'polarity' => Polarity::Max,
            'weight' => 100,
            'default_target' => 100,
            'cap_percent' => 120,
        ]);

        $period = KpiPeriod::create([
            'year' => 2026,
            'month' => 12,
            'status' => 'open',
        ]);

        return [$department, $kpi, $period];
    }

    private function makeUser(Role $role, string $email, ?Department $department = null): User
    {
        return User::create([
            'name' => $role->label(),
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'division_id' => $department?->division_id,
            'department_id' => $department?->id,
            'is_active' => true,
        ]);
    }
}
