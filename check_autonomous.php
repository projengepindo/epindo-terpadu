<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$m = DB::connection('epindo_master');

echo "=== STRUCTURE: autonomous_mtc_line ===\n";
$cols = $m->select("DESCRIBE autonomous_mtc_line");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('autonomous_mtc_line')->count() . "\n";
echo "Sample (10 rows):\n";
print_r($m->table('autonomous_mtc_line')->limit(10)->get());

echo "\n=== STRUCTURE: jadwal_mtc_kendaraan ===\n";
$cols = $m->select("DESCRIBE jadwal_mtc_kendaraan");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('jadwal_mtc_kendaraan')->count() . "\n";
echo "Sample:\n";
print_r($m->table('jadwal_mtc_kendaraan')->limit(5)->get());