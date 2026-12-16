<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$m = DB::connection('epindo_master');

echo "=== STRUCTURE: mesin_mtc ===\n";
$cols = $m->select("DESCRIBE mesin_mtc");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('mesin_mtc')->count() . "\n";
echo "Sample:\n";
print_r($m->table('mesin_mtc')->limit(5)->get());

echo "\n=== STRUCTURE: proses_mtc ===\n";
$cols = $m->select("DESCRIBE proses_mtc");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('proses_mtc')->count() . "\n";
echo "Sample:\n";
print_r($m->table('proses_mtc')->limit(10)->get());

echo "\n=== STRUCTURE: metode_mtc ===\n";
$cols = $m->select("DESCRIBE metode_mtc");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('metode_mtc')->count() . "\n";
echo "Sample:\n";
print_r($m->table('metode_mtc')->limit(10)->get());

echo "\n=== STRUCTURE: pic_mtc ===\n";
$cols = $m->select("DESCRIBE pic_mtc");
foreach ($cols as $c) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}
echo "\nCount: " . $m->table('pic_mtc')->count() . "\n";
echo "Sample:\n";
print_r($m->table('pic_mtc')->limit(10)->get());

echo "\n=== List all MTC-related tables ===\n";
$tables = $m->select("SHOW TABLES LIKE '%mtc%'");
foreach ($tables as $t) {
    $tableName = array_values((array)$t)[0];
    $count = $m->table($tableName)->count();
    echo "$tableName: $count records\n";
}