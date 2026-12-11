<?php

namespace Tests\Feature;

use App\Models\Kpi;
use App\Models\OpacItem;
use Database\Seeders\OpacSeeder;
use Database\Seeders\ProductionBootstrapSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProductionBootstrapSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_loads_master_data_without_demo_accounts_or_subsystem_records(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->runSeeder(new ProductionBootstrapSeeder);

        $this->assertGreaterThan(0, Kpi::query()->count());
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('opac_plans', 1);
        $this->assertDatabaseCount('opac_cost_downs', 0);
        $this->assertDatabaseCount('opac_five_s_audits', 0);
        $this->assertDatabaseCount('opac_safety_records', 0);
        $this->assertDatabaseCount('opac_suggestions', 0);
        $this->assertDatabaseCount('master_sync_logs', 0);
    }

    public function test_bootstrap_keeps_opac_targets_but_leaves_actuals_empty_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->runSeeder(new ProductionBootstrapSeeder);

        $this->assertGreaterThan(0, OpacItem::query()->whereNotNull('monthly_targets')->count());
        $this->assertSame(0, OpacItem::query()->whereNotNull('monthly_actuals')->count());
    }

    public function test_opac_seeder_writes_snapshot_actuals_outside_production(): void
    {
        $this->runSeeder(new OpacSeeder);

        $this->assertGreaterThan(0, OpacItem::query()->whereNotNull('monthly_actuals')->count());
    }

    public function test_opac_seeder_rerun_in_production_keeps_actuals_synced_from_erp(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->runSeeder(new OpacSeeder);

        OpacItem::query()->update(['monthly_actuals' => json_encode(['1' => 99])]);

        $this->runSeeder(new OpacSeeder);

        $this->assertTrue(OpacItem::query()->get()->every(
            fn (OpacItem $item): bool => $item->monthly_actuals === ['1' => 99],
        ));
    }

    public function test_bootstrap_does_not_write_sample_master_line_metrics_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->runSeeder(new ProductionBootstrapSeeder);

        $this->assertDatabaseCount('master_line_metrics', 0);
    }

    public function test_bootstrap_refuses_to_run_twice(): void
    {
        $this->runSeeder(new ProductionBootstrapSeeder);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('katalog KPI sudah berisi');

        $this->runSeeder(new ProductionBootstrapSeeder);
    }

    private function runSeeder(Seeder $seeder): void
    {
        $seeder->setContainer($this->app)->__invoke();
    }
}
