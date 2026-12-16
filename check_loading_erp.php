<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

// Check for loading-related tables
$tables = $m->select("SHOW TABLES LIKE '%load%'");
echo "=== Tables LIKE '%load%' ===\n";
foreach ($tables as $t) {
    $name = array_values((array)$t)[0];
    echo "$name\n";
}

$tables = $m->select("SHOW TABLES LIKE '%shift%'");
echo "\n=== Tables LIKE '%shift%' ===\n";
foreach ($tables as $t) {
    $name = array_values((array)$t)[0];
    echo "$name\n";
}

$tables = $m->select("SHOW TABLES LIKE '%laporan_spv%'");
echo "\n=== Tables LIKE '%laporan_spv%' ===\n";
foreach ($tables as $t) {
    $name = array_values((array)$t)[0];
    echo "$name\n";
}

$tables = $m->select("SHOW TABLES LIKE '%isi_laporan_spv%'");
echo "\n=== Tables LIKE '%isi_laporan_spv%' ===\n";
foreach ($tables as $t) {
    $name = array_values((array)$t)[0];
    echo "$name\n";
}

// Check isi_laporan_spv structure (used for productivity data)
if ($m->getSchemaBuilder()->hasTable('isi_laporan_spv')) {
    echo "\n=== isi_laporan_spv columns ===\n";
    $cols = $m->select("DESCRIBE isi_laporan_spv");
    foreach ($cols as $c) {
        echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
    }
    echo "\nCount: " . $m->table('isi_laporan_spv')->count() . "\n";
    echo "Sample:\n";
    print_r($m->table('isi_laporan_spv')->limit(3)->get());
}

if ($m->getSchemaBuilder()->hasTable('laporan_spv')) {
    echo "\n=== laporan_spv columns ===\n";
    $cols = $m->select("DESCRIBE laporan_spv");
    foreach ($cols as $c) {
        echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
    }
    echo "\nCount: " . $m->table('laporan_spv')->count() . "\n";
    echo "Sample:\n";
    print_r($m->table('laporan_spv')->limit(3)->get());
}