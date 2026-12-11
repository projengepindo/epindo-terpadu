<?php

namespace Tests\Feature;

use App\Enums\PeriodStatus;
use App\Enums\Polarity;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\ErpMetricMapping;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\User;
use App\Services\ErpSyncService;
use App\Services\RealtimeNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class RealtimeBroadcastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'realtime.enabled' => true,
            'realtime.connection' => 'reverb',
            'realtime.channel' => 'erp.sync',
            'realtime.event' => 'erp.data-changed',
        ]);
    }

    public function test_local_model_change_is_broadcast_immediately(): void
    {
        $division = RealtimeNotifier::mute(fn () => Division::create([
            'code' => 'PROD',
            'name' => 'Produksi',
        ]));

        Broadcast::spy();
        Broadcast::shouldReceive('connection')->with('reverb')->andReturnSelf();

        Department::create([
            'division_id' => $division->id,
            'code' => 'PRD',
            'name' => 'Produksi Plating',
        ]);

        Broadcast::shouldHaveReceived('broadcast')
            ->once()
            ->withArgs(fn (array $channels, string $event, array $payload): bool => $channels === ['erp.sync']
                && $event === 'erp.data-changed'
                && $payload['kind'] === 'model'
                && $payload['model'] === 'Department'
                && $payload['label'] === 'Departemen'
                && $payload['action'] === 'created'
                && $payload['action_label'] === 'ditambahkan'
                && $payload['title'] === 'Produksi Plating'
                && $payload['actor'] === 'Sistem');
    }

    public function test_muted_changes_do_not_broadcast(): void
    {
        Broadcast::spy();
        Broadcast::shouldReceive('connection')->with('reverb')->andReturnSelf();

        RealtimeNotifier::mute(fn () => Division::create([
            'code' => 'MKT',
            'name' => 'Marketing',
        ]));

        Broadcast::shouldNotHaveReceived('broadcast');
    }

    public function test_erp_sync_broadcasts_one_summary_when_a_mapping_fails(): void
    {
        [$department, $period] = $this->makeSyncContext();

        // Endpoint di luar allowlist membuat satu pemetaan gagal, sehingga ringkasan tetap dikirim.
        ErpMetricMapping::create([
            'kpi_id' => Kpi::create([
                'department_id' => $department->id,
                'code' => 'RT-01',
                'name' => 'KPI broadcast',
                'unit' => '%',
                'polarity' => Polarity::Min,
                'weight' => 100,
                'default_target' => 5,
                'cap_percent' => 120,
                'data_source' => 'erp',
            ])->id,
            'code' => 'ERP-RT-01',
            'source_type' => 'api',
            'api_endpoint' => 'tidak-diizinkan',
            'numerator' => [],
            'denominator' => [],
            'result_type' => 'percent',
            'is_active' => true,
        ]);

        Broadcast::spy();
        Broadcast::shouldReceive('connection')->with('reverb')->andReturnSelf();

        app(ErpSyncService::class)->syncPeriod($period);

        Broadcast::shouldHaveReceived('broadcast')
            ->once()
            ->withArgs(fn (array $channels, string $event, array $payload): bool => $channels === ['erp.sync']
                && $event === 'erp.data-synced'
                && $payload['kind'] === 'sync'
                && $payload['period'] === 'Desember 2026');
    }

    public function test_erp_sync_without_changes_does_not_broadcast(): void
    {
        [, $period] = $this->makeSyncContext();

        Broadcast::spy();
        Broadcast::shouldReceive('connection')->with('reverb')->andReturnSelf();

        app(ErpSyncService::class)->syncPeriod($period);

        Broadcast::shouldNotHaveReceived('broadcast');
    }

    /**
     * @return array{0: Department, 1: KpiPeriod}
     */
    private function makeSyncContext(): array
    {
        [$department] = RealtimeNotifier::mute(function (): array {
            $division = Division::create(['code' => 'PROD', 'name' => 'Produksi']);
            $department = Department::create([
                'division_id' => $division->id,
                'code' => 'PRD',
                'name' => 'Produksi Plating',
            ]);

            return [$department];
        });

        $period = RealtimeNotifier::mute(fn () => KpiPeriod::create([
            'year' => 2026,
            'month' => 12,
            'status' => PeriodStatus::Open,
        ]));

        config(['erp.enabled' => true, 'erp.driver' => 'api']);

        return [$department, $period];
    }

    public function test_authenticated_layout_exposes_realtime_toast_container(): void
    {
        $user = User::factory()->create(['role' => Role::SuperAdmin]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('id="erp-realtime-toasts"', false);
    }
}
