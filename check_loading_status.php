<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\LoadingShift;
use App\Models\LoadingItem;

echo "Loading Shifts: " . LoadingShift::count() . "\n";
echo "Loading Items: " . LoadingItem::count() . "\n";
echo "By Line:\n";
foreach(LoadingShift::select('line', DB::raw('count(*) as c'))->groupBy('line')->get() as $s) {
    echo "  {$s->line}: {$s->c}\n";
}