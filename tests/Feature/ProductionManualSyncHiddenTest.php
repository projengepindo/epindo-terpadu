<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Models\OpacPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionManualSyncHiddenTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_sync_endpoints_are_not_found_in_production(): void
    {
        $admin = User::factory()->create([
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
            'is_active' => true,
        ]);
        $plan = OpacPlan::create(['year' => 2026]);
        $this->app['env'] = 'production';

        $this->actingAs($admin)->withSession(['_token' => 'token'])
            ->post(route('opac.kpi.sync-master', $plan), ['_token' => 'token'])
            ->assertNotFound();

        $this->actingAs($admin)->withSession(['_token' => 'token'])
            ->post(route('integrations.erp.sync'), ['_token' => 'token', 'period_id' => null])
            ->assertNotFound();

        $this->actingAs($admin)->withSession(['_token' => 'token'])
            ->withHeader('X-CSRF-TOKEN', 'token')
            ->postJson(route('api.v1.erp.sync-now'))
            ->assertNotFound();

        $this->assertDatabaseCount('master_sync_logs', 0);
        $this->assertDatabaseCount('integration_logs', 0);
    }

    public function test_opac_kpi_page_does_not_seed_sample_data_in_production(): void
    {
        $admin = User::factory()->create([
            'role' => Role::SuperAdmin,
            'level' => UserLevel::AdminIso,
        ]);
        $this->app['env'] = 'production';

        $this->actingAs($admin)
            ->get(route('opac.kpi.index'))
            ->assertNotFound();

        $this->assertDatabaseCount('opac_plans', 0);
        $this->assertDatabaseCount('master_line_metrics', 0);
    }
}
