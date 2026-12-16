<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\KpiPeriod;
use App\Enums\PeriodStatus;

for ($month = 1; $month <= 6; $month++) {
    $exists = KpiPeriod::where('year', 2026)->where('month', $month)->exists();
    if (!$exists) {
        $period = KpiPeriod::create([
            'year' => 2026,
            'month' => $month,
            'status' => PeriodStatus::Open,
            'note' => 'Auto-generated untuk sinkronisasi historis',
        ]);
        echo "Created: 2026-" . str_pad($month, 2, '0', STR_PAD_LEFT) . " (id: {$period->id})" . PHP_EOL;
    } else {
        echo "Exists: 2026-" . str_pad($month, 2, '0', STR_PAD_LEFT) . PHP_EOL;
    }
}
echo "Done!" . PHP_EOL;