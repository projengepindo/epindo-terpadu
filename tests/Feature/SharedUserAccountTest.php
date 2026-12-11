<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\KpiPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SharedUserAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tabel users dipakai bersama eaisy-v2. Akun yang dibuat di sana tidak punya kolom role,
     * level, atau departemen, sehingga harus jatuh ke nilai default yang paling sempit.
     */
    public function test_account_created_without_erp_columns_becomes_a_departmentless_staff(): void
    {
        DB::table('users')->insert([
            'name' => 'Pengguna Eaisy',
            'email' => 'pengguna@eaisy.test',
            'password' => Hash::make('password'),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::where('email', 'pengguna@eaisy.test')->firstOrFail();

        $this->assertSame(Role::Staff, $user->role);
        $this->assertNull($user->department_id);
        $this->assertNull($user->division_id);
        $this->assertSame([], $user->visibleDepartmentIds());
        $this->assertFalse($user->canInputFor(1));
        $this->assertFalse($user->canApproveFor(Department::make(['id' => 1])));
    }

    public function test_departmentless_staff_dashboard_shows_no_company_data_or_trend(): void
    {
        $this->openPeriod();
        $user = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('scope', 'unassigned')
            ->assertViewHas('company', null)
            ->assertViewHas('trend', []);
    }

    public function test_departmentless_staff_cannot_open_the_realisasi_page(): void
    {
        $this->openPeriod();
        $user = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('actuals.index'))
            ->assertForbidden();
    }

    public function test_staff_linked_to_a_department_still_gets_department_scope(): void
    {
        $this->openPeriod();
        $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'PLT',
            'name' => 'Plating',
        ]);
        $user = User::factory()->create([
            'role' => Role::Staff,
            'division_id' => $division->id,
            'department_id' => $department->id,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('scope', 'department');
    }

    private function openPeriod(): KpiPeriod
    {
        return KpiPeriod::create(['year' => 2026, 'month' => 12, 'status' => 'open']);
    }
}
