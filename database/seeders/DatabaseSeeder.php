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
            // Master mesin & rencana Preventive Maintenance 6 line produksi.
            PreventiveMaintenanceSeeder::class,
            // Periode KPI + realisasi demo (diperbarui oleh erp:sync).
            DemoDataSeeder::class,
            // Form operator Incoming s.d. Invoice (data dummy).
            OperatorEntrySeeder::class,
            // Master data penjadwalan uji QA (SST, CASS, Thickness, Kalibrasi).
            QaMasterSeeder::class,
            // Master jadwal & pemetaan ERP analisa larutan harian (FES-PLB-0-002).
            SolutionAnalysisSeeder::class,
            // Data awal permanen Master Alat Ukur Kalibrasi Eksternal & Verifikasi Internal (FES-PQA-0-002).
            InstrumentCalibrationSeeder::class,
            // Golden set untuk evaluasi retrieval Engineering AI Agent.
            EngAiGoldenSetSeeder::class,
        ]);
    }
}
