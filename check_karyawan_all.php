<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

echo "=== karyawan_all columns ===\n";
try {
    $cols = $m->select("DESCRIBE karyawan_all");
    foreach ($cols as $c) {
        echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
    }
    $count = $m->table('karyawan_all')->count();
    echo "Count: $count\n";
    
    if ($count > 0) {
        echo "Sample:\n";
        print_r($m->table('karyawan_all')->limit(5)->get());
    }
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

echo "\n=== Check other HR tables ===\n";
$tables = ['karyawan_all', 'absensi_karyawan', 'mutasi_demosi_promosi'];
foreach ($tables as $t) {
    try {
        $c = $m->table($t)->count();
        echo "$t: $c records\n";
    } catch (\Exception $e) {
        echo "$t: ERROR - " . $e->getMessage() . "\n";
    }
}