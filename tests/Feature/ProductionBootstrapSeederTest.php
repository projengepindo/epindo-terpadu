<?php

namespace Tests\Feature;

use App\Models\Kpi;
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
