<?php

namespace App\Console\Commands;

use App\Services\SystemKpiSyncService;
use Illuminate\Console\Command;

class SyncSystemKpisCommand extends Command
{
    protected $signature = 'kpi:sync-system {year=2026 : Tahun KPI yang disinkronkan}';

    protected $description = 'Sinkronkan otomatis seluruh KPI yang memiliki sumber data sistem (ERP project_epindo & modul lokal)';

    public function handle(SystemKpiSyncService $sync): int
    {
        $year = (int) $this->argument('year');
        $this->info("Menjalankan sinkronisasi KPI sistem untuk tahun {$year}...");

        $result = $sync->syncYear($year);

        $this->info("Selesai! KPI terotomatisasi: {$result['kpis_automated']}, Baris actual tersimpan: {$result['actual_rows_written']}.");
        $this->line('Kode KPI: '.implode(', ', $result['codes']));

        return self::SUCCESS;
    }
}
