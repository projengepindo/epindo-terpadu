<?php

namespace App\Console\Commands;

use App\Models\KpiPeriod;
use App\Services\ErpSyncService;
use Illuminate\Console\Command;

class SyncErpData extends Command
{
    protected $signature = 'erp:sync
        {period? : Periode (YYYY-MM) atau ID periode}
        {--kpi=* : Batasi ke kode KPI tertentu}
        {--line= : Filter line ERP (mis. PZ6)}
        {--approve : Langsung tandai realisasi sebagai disetujui}
        {--dry-run : Hitung nilai tanpa menyimpan}
        {--force : Timpa realisasi manual yang sudah disetujui}';

    protected $description = 'Tarik realisasi KPI dari ERP (read-only) untuk satu periode';

    public function handle(ErpSyncService $sync): int
    {
        $period = $this->resolvePeriod();

        if (! $period) {
            $this->error('Periode tidak ditemukan. Buat periode terlebih dahulu atau gunakan format YYYY-MM.');

            return self::FAILURE;
        }

        if (! $sync->connectionIsAvailable()) {
            $driver = $sync->driver();
            $this->error($driver === 'api'
                ? 'Koneksi API ERP tidak tersedia. Periksa ERP_API_BASE_URL, ERP_API_KEY, dan pastikan aplikasi ERP di port 8000 berjalan.'
                : 'Koneksi database ERP tidak tersedia. Periksa variabel ERP_DB_* dan pastikan server ERP dapat dijangkau.');

            return self::FAILURE;
        }

        $result = $sync->syncPeriod($period, [
            'kpi_codes' => $this->option('kpi'),
            'line' => $this->option('line'),
            'approve' => (bool) $this->option('approve'),
            'dry_run' => (bool) $this->option('dry-run'),
            'force' => (bool) $this->option('force'),
        ]);

        $this->info(sprintf(
            'Periode %s (%s) — %d diproses, %d diperbarui, %d dilewati, %d gagal.',
            $result['period'],
            $result['driver'] ?? $sync->driver(),
            $result['processed'],
            $result['updated'],
            $result['skipped'],
            $result['failed'],
        ));

        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }

        return $result['failed'] > 0 && $result['updated'] === 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    private function resolvePeriod(): ?KpiPeriod
    {
        $value = $this->argument('period');

        if ($value !== null && ctype_digit((string) $value)) {
            return KpiPeriod::find((int) $value);
        }

        if ($value !== null && preg_match('/^(\d{4})-(\d{2})$/', (string) $value, $matches)) {
            return KpiPeriod::forDate((int) $matches[1], (int) $matches[2]);
        }

        return KpiPeriod::resolve();
    }
}
