<?php

namespace App\Console\Commands;

use App\Services\EpindoMasterSyncService;
use Illuminate\Console\Command;

class SyncEpindoMasterCommand extends Command
{
    protected $signature = 'epindo:sync {year=2026 : Tahun OPAC yang disinkronkan}';

    protected $description = 'Sinkronisasi data aktual OPAC & OEE dari database server induk project_epindo (192.168.1.121)';

    public function handle(EpindoMasterSyncService $syncService): int
    {
        $year = (int) $this->argument('year');
        $result = $syncService->syncFromMaster($year);

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->warn($result['message']);

        return self::SUCCESS;
    }
}
