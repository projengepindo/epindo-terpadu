<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

echo "=== inspeksi_incoming_subcon columns ===\n";
$cols = $m->select("DESCRIBE inspeksi_incoming_subcon");
foreach ($cols as $c) {
    echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}

echo "\n=== Sample data ===\n";
$rows = $m->table('inspeksi_incoming_subcon')->limit(3)->get();
print_r($rows);