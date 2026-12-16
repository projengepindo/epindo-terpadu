<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportDummyProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_dummy_pages_are_available_outside_production(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->get(route('import-dummy.index'))->assertOk();
        $this->actingAs($admin)->post(route('import-dummy.delete'))->assertRedirect();
    }

    public function test_import_dummy_pages_are_hidden_in_production(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->app['env'] = 'production';

        $this->actingAs($admin)->get(route('import-dummy.index'))->assertNotFound();
        $this->actingAs($admin)->withSession(['_token' => 'token'])
            ->post(route('import-dummy.delete'), ['_token' => 'token'])
            ->assertNotFound();
        $this->actingAs($admin)->withSession(['_token' => 'token'])
            ->post(route('import-dummy.import-real'), ['_token' => 'token', 'confirm_delete_dummy' => '1'])
            ->assertNotFound();
    }

    private function makeSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin',
            'email' => 'admin.dummy@test.local',
            'password' => 'password',
            'role' => Role::SuperAdmin,
            'is_active' => true,
        ]);
    }
}
