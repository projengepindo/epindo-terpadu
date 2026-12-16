<?php

namespace Database\Seeders;

use App\Models\Kpi;
use Illuminate\Database\Seeder;
use RuntimeException;

class ProductionBootstrapSeeder extends Seeder
{
    /**
     * Master data awal untuk instalasi production: organisasi, katalog KPI, pemetaan ERP, dan plan OPAC.
     * Tidak memuat akun demo maupun data subsistem OPAC.
     *
     * @throws RuntimeException Bila katalog KPI sudah berisi, agar suntingan yang sudah dilakukan lewat UI tidak tertimpa.
     */
    public function run(): void
    {
        if (Kpi::query()->exists()) {
            throw new RuntimeException('Bootstrap ditolak: katalog KPI sudah berisi. Seeder ini hanya untuk instalasi awal.');
        }

        $this->call([
            KpiMasterSeeder::class,
            ErpMetricMappingSeeder::class,
            OpacSeeder::class,
            // Jadwal analisa larutan harian idempotent (updateOrCreate), aman dijalankan ulang.
            SolutionAnalysisSeeder::class,
        ]);
    }
}
