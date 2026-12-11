<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * @throws RuntimeException Selalu di production: seeder menanam akun demo ke tabel users bersama.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeder ditolak di production: database ini adalah slave yang dipakai bersama eaisy-v2.');
        }

        $this->call([
            // Struktur organisasi, katalog 109 KPI, produksi line, user KPI.
            KpiMasterSeeder::class,
            // Pemetaan KPI <-> sumber data ERP (API/local).
            ErpMetricMappingSeeder::class,
            // Data demo ERP: SPP/ISO 9001, OPAC, loading shift, user ERP.
            ErpDemoSeeder::class,
            // Periode KPI + realisasi demo (diperbarui oleh erp:sync).
            DemoDataSeeder::class,
            // OperatorEntrySeeder dinonaktifkan sementara: model OperatorEntry belum ada di repo.
        ]);
    }
}
