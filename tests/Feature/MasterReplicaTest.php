<?php

namespace Tests\Feature;

use App\Support\MasterReplica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MasterReplicaTest extends TestCase
{
    use RefreshDatabase;

    public function test_replica_is_unavailable_until_master_tables_exist_locally(): void
    {
        $this->assertFalse(MasterReplica::isAvailable());
    }

    public function test_replica_is_available_when_master_tables_exist_locally(): void
    {
        foreach (['mstcustomer', 'part_all', 'laporan_spv', 'karyawan_all'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->id();
            });
        }

        $this->assertTrue(MasterReplica::isAvailable());
        $this->assertSame(MasterReplica::connection()->getDatabaseName(), MasterReplica::databaseName());
    }

    public function test_replica_availability_is_detected_once_per_request(): void
    {
        foreach (['mstcustomer', 'part_all', 'laporan_spv', 'karyawan_all'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->id();
            });
        }

        $this->assertTrue(MasterReplica::isAvailable());

        DB::enableQueryLog();
        $this->assertTrue(MasterReplica::isAvailable());
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_master_tables_are_read_from_replica_connection_when_enabled(): void
    {
        config(['database.replica.enabled' => true]);

        $this->assertSame('master_replica', MasterReplica::connection()->getName());
    }

    public function test_master_tables_are_read_from_default_connection_when_replica_is_disabled(): void
    {
        config(['database.replica.enabled' => false]);

        $this->assertSame(config('database.default'), MasterReplica::connection()->getName());
    }
}
