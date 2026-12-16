<?php

namespace App\Console\Commands;

use App\Services\QaScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class QaGenerateScheduleCommand extends Command
{
    protected $signature = 'qa:generate-schedule
                            {--date= : Tanggal generate jadwal harian (format Y-m-d, default hari ini)}
                            {--month= : Bulan generate jadwal CASS (format Y-m, default bulan ini)}
                            {--cass : Hanya generate jadwal CASS bulanan}';

    protected $description = 'Generate jadwal uji QA (SST harian, Thickness harian, CASS bulanan)';

    public function handle(QaScheduleService $scheduleService): int
    {
        $dateOption = $this->option('date');
        $monthOption = $this->option('month');
        $cassOnly = $this->option('cass');

        $date = $dateOption ? Carbon::createFromFormat('Y-m-d', $dateOption) : today();

        if (! $cassOnly) {
            $result = $scheduleService->generateDailySchedules($date);

            $this->info(
                "Jadwal harian {$date->format('Y-m-d')} selesai: " .
                "SST {$result['sst']}, Thickness {$result['thickness']}."
            );
        }

        // Generate CASS bulanan.
        $month = $monthOption ? Carbon::createFromFormat('Y-m', $monthOption) : now();
        $cassCount = $scheduleService->generateCassMonthly((int) $month->year, (int) $month->month);

        $this->info(
            "Jadwal CASS {$month->format('Y-m')} selesai: {$cassCount} schedule."
        );

        return self::SUCCESS;
    }
}
