<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\MasterSyncLog;
use App\Models\OpacPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpacKpiSyncMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_master_requires_authentication(): void
    {
        $plan = OpacPlan::create(['year' => 2026]);

        $this->post(route('opac.kpi.sync-master', $plan))
            ->assertRedirectToRoute('login');

        $this->assertDatabaseCount('master_sync_logs', 0);
    }

    public function test_sync_master_forbids_requester_level_user(): void
    {
        $plan = OpacPlan::create(['year' => 2026]);
        $requester = User::factory()->create(['level' => UserLevel::Requester]);

        $this->actingAs($requester)
            ->post(route('opac.kpi.sync-master', $plan))
            ->assertForbidden();

        $this->assertDatabaseCount('master_sync_logs', 0);
    }

    public function test_sync_master_reports_partial_result_when_replica_tables_are_missing(): void
    {
        $plan = OpacPlan::create(['year' => 2026]);
        $examiner = User::factory()->create(['level' => UserLevel::Examiner]);

        $this->actingAs($examiner)
            ->post(route('opac.kpi.sync-master', $plan))
            ->assertRedirectToRoute('opac.kpi.index', ['tab' => 'sync'])
            ->assertSessionHas('error', 'Data master untuk OPAC belum lengkap. Data KPI lokal (Cost Down, 5S, Safety, SS) tetap disinkronkan.');

        $this->assertDatabaseHas('master_sync_logs', [
            'year' => 2026,
            'status' => 'partial',
        ]);
        $this->assertSame(1, MasterSyncLog::count());
    }
}
