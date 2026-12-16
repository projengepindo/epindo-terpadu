<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$periods = App\Models\KpiPeriod::orderBy('year')->orderBy('month')->get();
foreach($periods as $p) {
    echo $p->year . '-' . str_pad($p->month, 2, '0', STR_PAD_LEFT) . ' (id:' . $p->id . ')' . PHP_EOL;
}