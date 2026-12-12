<?php

namespace App\Console\Commands;

use App\Services\AdminAI\ProductionDailyReportService;
use Illuminate\Console\Command;

class ProductionDueNotificationCommand extends Command
{
    protected $signature = 'produksi:check-due';

    protected $description = 'Kirim notifikasi H-1 dan overdue untuk tindak lanjut laporan harian produksi';

    public function handle(ProductionDailyReportService $service): int
    {
        $created = $service->syncDueNotifications();

        $this->info("Notifikasi tindak lanjut produksi dibuat: {$created}");

        return self::SUCCESS;
    }
}
