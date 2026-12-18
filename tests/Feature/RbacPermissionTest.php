<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_column_is_synced_to_spatie_role_on_create_and_update(): void
    {
        $user = User::factory()->create(['role' => Role::Staff, 'is_active' => true]);

        $this->assertTrue($user->hasRole('staff'));

        $user->update(['role' => Role::Management]);
        $user->refresh();

        $this->assertTrue($user->hasRole('management'));
        $this->assertFalse($user->hasRole('staff'));
    }

    public function test_cbd_view_is_granted_by_permission_not_by_job_title_text(): void
    {
        $user = User::factory()->create([
            'role' => Role::Staff,
            'is_active' => true,
            'job_title' => 'Staff Marketing',
        ]);

        $this->assertFalse($user->canViewCbdAndPartPrice());

        $user->givePermissionTo('cbd.view');

        $this->assertTrue($user->fresh()->canViewCbdAndPartPrice());
    }

    public function test_super_admin_gets_cbd_and_master_permissions_from_role(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin, 'is_active' => true]);

        $this->assertTrue($user->canViewCbdAndPartPrice());
        $this->assertTrue($user->canManageMaster());
        $this->assertTrue($user->canViewMaster());
    }

    public function test_division_head_approves_only_departments_in_own_division(): void
    {
        $ownDivision = Division::query()->create(['code' => 'MKT', 'name' => 'Marketing']);
        $otherDivision = Division::query()->create(['code' => 'ENG', 'name' => 'Engineering']);
        $ownDepartment = Department::query()->create(['division_id' => $ownDivision->id, 'code' => 'MKT-CSO', 'name' => 'CSO']);
        $otherDepartment = Department::query()->create(['division_id' => $otherDivision->id, 'code' => 'ENG-D', 'name' => 'Engineering']);

        $divisionHead = User::factory()->create([
            'role' => Role::DivisionHead,
            'is_active' => true,
            'division_id' => $ownDivision->id,
        ]);

        $this->assertTrue($divisionHead->canApproveFor($ownDepartment));
        $this->assertFalse($divisionHead->canApproveFor($otherDepartment));
    }

    public function test_staff_cannot_approve_any_department(): void
    {
        $division = Division::query()->create(['code' => 'MKT', 'name' => 'Marketing']);
        $department = Department::query()->create(['division_id' => $division->id, 'code' => 'MKT-CSO', 'name' => 'CSO']);

        $staff = User::factory()->create([
            'role' => Role::Staff,
            'is_active' => true,
            'division_id' => $division->id,
            'department_id' => $department->id,
        ]);

        $this->assertFalse($staff->canApproveFor($department));
    }
}
