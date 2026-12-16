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
        echo "\n=== $table ===\n";
        $cols = $m->select("DESCRIBE $table");
        foreach ($cols as $c) {
            echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
        }
        $count = $m->table($table)->where('tgl_loading', '>=', '2026-01-01')->count();
        echo "Count (2026+): $count\n";
        if ($count > 0) {
            echo "Sample:\n";
            print_r($m->table($table)->where('tgl_loading', '>=', '2026-01-01')->limit(2)->get());
        }
    } else {
        echo "\n=== $table: NOT EXISTS ===\n";
    }
}

// Also check loading_pz6 structure in detail
echo "\n\n=== DETAILED loading_pz6 (2026) ===\n";
$rows = $m->table('loading_pz6')->where('tgl_loading', '>=', '2026-01-01')->where('tgl_loading', '<', '2027-01-01')->limit(5)->get();
print_r($rows);