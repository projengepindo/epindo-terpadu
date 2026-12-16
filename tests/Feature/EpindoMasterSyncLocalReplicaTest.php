<?php

namespace Tests\Feature;

use App\Models\MasterSyncLog;
use App\Models\OpacCostDown;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Services\OpacAggregationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Agregasi OPAC membaca tabel replika master di database lokal, bukan koneksi
 * koneksi ke server master.
 */
class EpindoMasterSyncLocalReplicaTest extends TestCase
{
    use RefreshDatabase;

    public function test_has_replica_tables_depends_on_local_replica_tables(): void
    {
        $service = app(OpacAggregationService::class);

        $this->assertFalse($service->hasReplicaTables());

        foreach (['karyawan_all', 'kapasitas_target_productivity', 'laporan_spv', 'isi_laporan_spv'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->id();
            });
        }

        $this->assertTrue($service->hasReplicaTables());
    }

    public function test_aggregate_without_replica_tables_only_recalculates_local_subsystems(): void
    {
        $plan = OpacPlan::create(['year' => 2026]);
        $costDownItem = OpacItem::create([
            'opac_plan_id' => $plan->id,
            'section_code' => 'cost_down',
            'theme' => 'Cost Down',
        ]);
        OpacCostDown::create([
            'opac_plan_id' => $plan->id,
            'month' => 3,
            'line' => 'PZ6',
            'category' => 'Material',
            'title' => 'Efisiensi chemical',
            'saving_juta' => 12.5,
        ]);

        $result = app(OpacAggregationService::class)->aggregate(2026);

        $this->assertFalse($result['ok']);
        $this->assertSame('partial', $result['status']);
        $this->assertStringContainsString('belum lengkap', $result['message']);
        $this->assertEquals(12.5, $costDownItem->fresh()->monthly_actuals['3']);

        $log = MasterSyncLog::query()->latest('id')->firstOrFail();
        $this->assertStringStartsWith('database-lokal/', $log->source);
    }
}
