<?php

namespace App\Console\Commands;

use App\Services\InstrumentCalibrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckCalibrationDueCommand extends Command
{
    protected $signature = 'qa-calibration:check-due';

    protected $description = 'Tandai jadwal kalibrasi/verifikasi yang melewati due date sebagai overdue & laporkan alat jatuh tempo H-7/H-30';

    public function handle(InstrumentCalibrationService $service): int
    {
        $summary = $service->markOverdueAndSummarizeDue();

        $msg = sprintf(
            'Cek jatuh tempo kalibrasi/verifikasi: %d jadwal ditandai overdue, %d alat sudah overdue, %d jatuh tempo ≤7 hari, %d jatuh tempo 8–30 hari.',
            $summary['marked_overdue'],
            $summary['overdue_instruments'],
            $summary['due_7d'],
            $summary['due_30d'],
        );

        $this->info($msg);
        Log::info('QaCalibration: '.$msg);

        return self::SUCCESS;
    }
}
