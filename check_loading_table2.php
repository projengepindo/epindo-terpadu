<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

// Check loading tables per line
$lines = ['loading_pz6', 'loading_pzir', 'loading_pn1', 'loading_pbr', 'loading_phc', 'loading_pen', 'loading_nikel', 'loading_barrel'];

foreach ($lines as $table) {
    if ($m->getSchemaBuilder()->hasTable($table)) {
        $count = $m->table($table)->where('tgl_input_loading', '>=', '2026-01-01')->count();
        echo "$table: $count records (2026+)\n";
    } else {
        echo "$table: NOT EXISTS\n";
    }
}

// Check loading_pz6 detail for 2026
echo "\n=== loading_pz6 2026 detail ===\n";
$rows = $m->table('loading_pz6')
    ->where('tgl_input_loading', '>=', '2026-01-01')
    ->where('tgl_input_loading', '<', '2027-01-01')
    ->limit(3)
    ->get();
print_r($rows);

// Check all 2026 counts per line
echo "\n=== 2026 Counts by Line ===\n";
foreach ($lines as $table) {
    if ($m->getSchemaBuilder()->hasTable($table)) {
        $count = $m->table($table)->where('tgl_input_loading', '>=', '2026-01-01')->where('tgl_input_loading', '<', '2027-01-01')->count();
        echo "$table: $count\n";
    }
}

// Check shift table structure
echo "\n=== shift_pz6 structure ===\n";
if ($m->getSchemaBuilder()->hasTable('shift_pz6')) {
    $cols = $m->select("DESCRIBE shift_pz6");
    foreach ($cols as $c) {
        echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
    }
    $count = $m->table('shift_pz6')->count();
    echo "Count: $count\n";
}