<?php

namespace App\Console\Commands;

use App\Services\InstrumentCalibrationService;
use Illuminate\Console\Command;

class SyncInstrumentPicsCommand extends Command
{
    protected $signature = 'qa-calibration:sync-pics
        {--overwrite : Tetapkan ulang PIC semua alat ukur sesuai karyawan aktif di lokasi/line masing-masing}';

    protected $description = 'Sinkronkan PIC seluruh alat ukur (Kalibrasi Eksternal & Verifikasi Internal) dari data karyawan aktif ERP';

    public function handle(InstrumentCalibrationService $service): int
    {
        $overwrite = (bool) $this->option('overwrite');
        $summary = $service->syncPicsFromActiveEmployees($overwrite);

        $this->info(sprintf(
            'Sinkronisasi PIC selesai (%d karyawan aktif dibaca): %d alat aktif — %d ditetapkan baru, %d disegarkan, %d diganti karena PIC lama non-aktif, %d belum cocok.',
            $summary['employees_loaded'],
            $summary['total'],
            $summary['synced'],
            $summary['refreshed'],
            $summary['reassigned_inactive'],
            $summary['unmatched'],
        ));

        return self::SUCCESS;
    }
}
