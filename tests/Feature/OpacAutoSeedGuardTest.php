<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpacAutoSeedGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_opac_page_does_not_seed_demo_data_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $user = User::factory()->create(['level' => UserLevel::Requester]);

        $this->actingAs($user)
            ->get(route('opac.index'))
            ->assertNotFound();

        $this->assertDatabaseCount('opac_plans', 0);
        $this->assertDatabaseCount('opac_cost_downs', 0);
        $this->assertDatabaseCount('opac_five_s_audits', 0);
        $this->assertDatabaseCount('opac_safety_records', 0);
        $this->assertDatabaseCount('opac_suggestions', 0);
        $this->assertDatabaseCount('master_sync_logs', 0);
    }
}
