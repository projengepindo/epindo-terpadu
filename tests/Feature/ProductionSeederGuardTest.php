<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ErpDemoSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProductionSeederGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_is_refused_in_production_before_creating_users(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            $this->runSeeder(new DatabaseSeeder);
            $this->fail('DatabaseSeeder seharusnya ditolak di production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ditolak di production', $exception->getMessage());
        }

        $this->assertSame(0, User::query()->count());
    }

    public function test_demo_erp_seeder_is_refused_in_production(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->expectException(RuntimeException::class);

        $this->runSeeder(new ErpDemoSeeder);
    }

    private function runSeeder(Seeder $seeder): void
    {
        $seeder->setContainer($this->app)->__invoke();
    }
}
