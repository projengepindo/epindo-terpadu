<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tombol sinkron yang menyalin data tabel replika master ke tabel lokal slave sudah dihapus.
 * Data master dibaca langsung dari replika, sehingga salinan ganda tidak boleh dibuat lagi.
 */
class ReplicaCopySyncRemovedTest extends TestCase
{
    public function test_replica_copy_sync_routes_are_removed(): void
    {
        foreach ([
            'preventive-maintenance.sync-erp',
            'spareparts.sync-machines',
            'procurement.sync-erp',
            'incoming.sync-erp',
            'marketing-cso.sync-erp',
        ] as $name) {
            $this->assertFalse(Route::has($name), "Rute {$name} seharusnya sudah dihapus.");
        }
    }

    public function test_kpi_sync_routes_remain_registered(): void
    {
        foreach ([
            'preventive-maintenance.kpi-sync',
            'integrations.erp.sync',
        ] as $name) {
            $this->assertTrue(Route::has($name), "Rute sinkron KPI {$name} harus tetap ada.");
        }
    }
}
