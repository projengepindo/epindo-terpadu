<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

$tables = ['karyawan', 'absensi_karyawan', 'cuti_izin_lembur', 'mutasi_demosi_promosi'];

foreach ($tables as $table) {
    echo "=== $table columns ===\n";
    try {
        $cols = $m->select("DESCRIBE $table");
        foreach ($cols as $c) {
            echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
        }
        $count = $m->table($table)->count();
        echo "Count: $count\n";
        
        if ($count > 0) {
            echo "Sample:\n";
            print_r($m->table($table)->limit(3)->get());
        }
    } catch (\Exception $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
    echo "\n";
}