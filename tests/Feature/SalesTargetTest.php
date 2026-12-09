<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiTarget;
use App\Models\SalesTargetMonthly;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTargetTest extends TestCase
{
    use RefreshDatabase;

    private function mkMkTDepartment(): Department
    {
        $division = Division::create([
            'code' => 'MKT-CSO',
            'name' => 'Divisi Marketing & CSO',
        ]);

        return Department::create([
            'division_id' => $division->id,
            'code' => 'MKT',
            'name' => 'Sales & Marketing',
            'sales_target_annual' => 1200000000,
        ]);
    }

    public function test_super_admin_can_access_sales_target_page(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $mkt = $this->mkMkTDepartment();

        $this->actingAs($admin)
            ->get(route('sales-target.index', ['department' => $mkt->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Target Penjualan Bulanan')
            ->assertSee('Sales & Marketing');
    }

    public function test_super_admin_can_access_page_without_department_parameter(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $mkt = $this->mkMkTDepartment();

        $this->actingAs($admin)
            ->get(route('sales-target.index'))
            ->assertOk()
            ->assertSee('Sales & Marketing');

        $this->assertNull($admin->department_id);
        $this->assertSame('MKT', $mkt->code);
    }

    public function test_department_head_without_parameter_uses_own_department(): void
    {
        $mkt = $this->mkMkTDepartment();

        $head = User::create([
            'name' => 'Kepala Marketing',
            'email' => 'kadep.marketing@kpi.test',
            'password' => 'password',
            'role' => Role::DepartmentHead,
            'department_id' => $mkt->id,
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->get(route('sales-target.index'))
            ->assertOk()
            ->assertSee('Sales & Marketing');
    }

    public function test_department_head_can_save_annual_target(): void
    {
        $mkt = $this->mkMkTDepartment();

        $head = User::create([
            'name' => 'Kepala Marketing',
            'email' => 'kadep.marketing@kpi.test',
            'password' => 'password',
            'role' => Role::DepartmentHead,
            'department_id' => $mkt->id,
            'is_active' => true,
        ]);

        $this->actingAs($head)
            ->post(route('sales-target.store'), [
                'department_id' => $mkt->id,
                'year' => 2026,
                'sales_target_annual' => 1500000000,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(1500000000.00, (float) $mkt->fresh()->sales_target_annual);
    }

    public function test_distribute_creates_monthly_targets_and_kpi_targets(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $mkt = $this->mkMkTDepartment();

        $kpi = Kpi::create([
            'department_id' => $mkt->id,
            'code' => 'MKT-01',
            'name' => 'Pertumbuhan Penjualan vs Target',
            'unit' => '%',
            'polarity' => 'max',
            'weight' => 20,
            'default_target' => 100,
            'cap_percent' => 120,
        ]);

        $this->actingAs($admin)
            ->post(route('sales-target.distribute'), [
                'department_id' => $mkt->id,
                'year' => 2026,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        // 12 monthly targets tercipta
        $this->assertCount(12, SalesTargetMonthly::where('department_id', $mkt->id)->where('year', 2026)->get());

        // Setiap bulan = 100.000.000 (1.2B / 12)
        foreach (range(1, 12) as $bulan) {
            $target = SalesTargetMonthly::where('department_id', $mkt->id)
                ->where('year', 2026)
                ->where('month', $bulan)
                ->first();
            $this->assertNotNull($target);
            $this->assertSame(100000000.00, (float) $target->target_value);
        }

        // Target KPI MKT-01 tercipta untuk setiap periode
        $this->assertCount(12, KpiTarget::where('kpi_id', $kpi->id)->get());
    }

    public function test_distribute_fails_when_annual_target_is_zero(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);

        $division = Division::create([
            'code' => 'MKT-CSO',
            'name' => 'Divisi Marketing & CSO',
        ]);

        $mkt = Department::create([
            'division_id' => $division->id,
            'code' => 'MKT',
            'name' => 'Sales & Marketing',
            'sales_target_annual' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('sales-target.distribute'), [
                'department_id' => $mkt->id,
                'year' => 2026,
            ])
            ->assertSessionHasErrors('sales_target_annual');
    }
}
