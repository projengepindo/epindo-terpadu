<?php

namespace Tests\Feature;

use App\Support\MasterReplica;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
