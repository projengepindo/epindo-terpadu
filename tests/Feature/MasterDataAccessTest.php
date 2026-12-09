<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataAccessTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(): array
    {
        $division = Division::create([
            'code' => 'MKT-CSO',
            'name' => 'Divisi Marketing & CSO',
        ]);

        $department = Department::create([
            'division_id' => $division->id,
            'code' => 'MKT',
            'name' => 'Sales & Marketing',
        ]);

        return [$division, $department];
    }

    private function makeUser(Role $role, array $attributes = []): User
    {
        static $seq = 0;
        $seq++;

        return User::create(array_merge([
            'name' => 'User '.$role->value.' '.$seq,
            'email' => str_replace('_', '.', $role->value).$seq.'@kpi.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
        ], $attributes));
    }

    public function test_management_and_division_head_can_view_master_data_read_only(): void
    {
        [$division, $department] = $this->makeOrg();

        foreach ([Role::Management, Role::DivisionHead] as $role) {
            $user = $this->makeUser($role, ['division_id' => $division->id]);

            foreach (['divisions.index', 'departments.index', 'kpis.index', 'periods.index', 'users.index'] as $routeName) {
                $this->actingAs($user)
                    ->get(route($routeName))
                    ->assertOk();
            }

            // Halaman tulis tetap ditolak.
            $this->actingAs($user)->get(route('divisions.create'))->assertForbidden();
            $this->actingAs($user)->get(route('departments.create'))->assertForbidden();
            $this->actingAs($user)->get(route('kpis.create'))->assertForbidden();
            $this->actingAs($user)->get(route('users.create'))->assertForbidden();

            $this->actingAs($user)->post(route('periods.store'), [
                'year' => 2027,
                'month' => 1,
            ])->assertForbidden();
        }

        // Badge read-only tampil pada halaman daftar divisi.
        $this->actingAs($user)
            ->get(route('divisions.index'))
            ->assertSee('Mode lihat (read-only)')
            ->assertDontSee('+ Tambah Divisi');
    }

    public function test_super_admin_can_manage_master_data(): void
    {
        $admin = $this->makeUser(Role::SuperAdmin);

        $this->actingAs($admin)->get(route('divisions.index'))->assertOk()->assertSee('+ Tambah Divisi');
        $this->actingAs($admin)->get(route('departments.index'))->assertOk()->assertSee('+ Tambah Departemen');
        $this->actingAs($admin)->get(route('kpis.index'))->assertOk()->assertSee('+ Tambah KPI');
        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('+ Tambah Pengguna');
        $this->actingAs($admin)->get(route('periods.index'))->assertOk()->assertSee('Buat Periode');
    }

    public function test_staff_cannot_view_master_data(): void
    {
        [, $department] = $this->makeOrg();
        $staff = $this->makeUser(Role::Staff, ['department_id' => $department->id]);

        $this->actingAs($staff)->get(route('divisions.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
    }

    public function test_sidebar_shows_master_data_for_management_but_not_system_admin(): void
    {
        [$division] = $this->makeOrg();
        $manager = $this->makeUser(Role::Management, ['division_id' => $division->id]);

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Master Data')
            ->assertSee('Divisi')
            ->assertDontSee('Administrasi Sistem');
    }
}
