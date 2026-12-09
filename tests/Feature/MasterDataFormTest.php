<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataFormTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin Master',
            'email' => 'admin.master@kpi.test',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);
    }

    public function test_department_sort_order_automatically_follows_last_order_in_division(): void
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Divisi Produksi', 'sort_order' => 1]);
        $other = Division::create(['code' => 'ADM', 'name' => 'Divisi Administrasi', 'sort_order' => 2]);

        Department::create(['division_id' => $division->id, 'code' => 'PRD', 'name' => 'Plating', 'sort_order' => 7]);
        Department::create(['division_id' => $other->id, 'code' => 'FIN', 'name' => 'Finance', 'sort_order' => 2]);

        $this->actingAs($this->admin())
            ->post(route('departments.store'), [
                'division_id' => $division->id,
                'code' => 'IT',
                'name' => 'IT dan Software Development',
                'head_name' => 'Adam Sholehudin',
                'sort_order' => 999,
                'is_active' => 1,
            ])
            ->assertRedirect(route('departments.index'));

        $this->assertDatabaseHas('departments', [
            'code' => 'IT',
            'division_id' => $division->id,
            'sort_order' => 8,
        ]);
    }

    public function test_division_sort_order_automatically_follows_last_order(): void
    {
        Division::create(['code' => 'MKT-CSO', 'name' => 'Divisi Marketing & CSO', 'sort_order' => 4]);
        Division::create(['code' => 'PROD', 'name' => 'Divisi Produksi', 'sort_order' => 9]);

        $this->actingAs($this->admin())
            ->post(route('divisions.store'), [
                'code' => 'MNT',
                'name' => 'Divisi Maintenance',
                'head_name' => 'Kasmin Gurning',
                'sort_order' => 999,
                'is_active' => 1,
            ])
            ->assertRedirect(route('divisions.index'));

        $this->assertDatabaseHas('divisions', [
            'code' => 'MNT',
            'sort_order' => 10,
        ]);
    }

    public function test_department_form_uses_employee_directory_and_shows_automatic_order(): void
    {
        $division = Division::create(['code' => 'PROD', 'name' => 'Divisi Produksi', 'sort_order' => 1]);
        Department::create(['division_id' => $division->id, 'code' => 'PRD', 'name' => 'Plating', 'sort_order' => 3]);

        User::create([
            'name' => 'Adam Sholehudin',
            'email' => 'adam@kpi.test',
            'password' => 'password',
            'role' => Role::DepartmentHead,
            'division_id' => $division->id,
            'job_title' => 'Kepala IT',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->get(route('departments.create', ['division' => $division->id]))
            ->assertOk()
            ->assertSee('Adam Sholehudin')
            ->assertSee('Kepala IT')
            ->assertSee('Otomatis: urutan terakhir pada divisi ini + 1.')
            ->assertSee('name="sort_order"', false)
            ->assertSee('readonly', false);
    }

    public function test_division_form_uses_employee_directory_and_shows_automatic_order(): void
    {
        Division::create(['code' => 'PROD', 'name' => 'Divisi Produksi', 'sort_order' => 4]);

        User::create([
            'name' => 'Kasmin Gurning',
            'email' => 'kasmin@kpi.test',
            'password' => 'password',
            'role' => Role::DivisionHead,
            'job_title' => 'Kepala Maintenance',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->get(route('divisions.create'))
            ->assertOk()
            ->assertSee('Kasmin Gurning')
            ->assertSee('Kepala Maintenance')
            ->assertSee('Otomatis: urutan divisi terakhir + 1.')
            ->assertSee('readonly', false);
    }
}
