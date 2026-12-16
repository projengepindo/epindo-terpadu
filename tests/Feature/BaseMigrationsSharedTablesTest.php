<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BaseMigrationsSharedTablesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Migrasi dasar dipakai bersama eaisy-v2 di database yang sama. Menjalankan ulang
     * `up()` ketika tabelnya sudah ada tidak boleh melempar error.
     */
    public function test_base_migrations_are_safe_to_run_when_shared_tables_already_exist(): void
    {
        $migrationFiles = [
            '0001_01_01_000000_create_users_table.php',
            '0001_01_01_000001_create_cache_table.php',
            '0001_01_01_000002_create_jobs_table.php',
        ];

        foreach ($migrationFiles as $migrationFile) {
            $migration = require database_path('migrations/'.$migrationFile);
            $migration->up();
        }

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertTrue(Schema::hasTable('cache'));
        $this->assertTrue(Schema::hasTable('jobs'));
    }
}
