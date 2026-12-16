<?php

namespace App\Console\Commands;

use App\Services\OpacAggregationService;
use Illuminate\Console\Command;

class SyncOpacMasterCommand extends Command
{
    protected $signature = 'opac:sync-master
        {year? : Tahun OPAC yang disinkronkan (default tahun berjalan)}';

    protected $description = 'Sinkronkan data master OPAC (produktivitas, NG, maintenance, headcount) dari replika ERP (read-only)';

    public function handle(OpacAggregationService $aggregation): int
    {
        $year = (int) ($this->argument('year') ?? now()->year);

        $result = $aggregation->aggregate($year);

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        $this->error($result['message']);

        return self::FAILURE;
    }
}
