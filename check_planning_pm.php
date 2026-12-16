<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$m = DB::connection('epindo_master');

echo "=== STRUCTURE: planning_preventive_mtc ===\n";
$columns = $m->select("DESCRIBE planning_preventive_mtc");
foreach ($columns as $col) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", 
        $col->Field, $col->Type, $col->Null, $col->Key, $col->Default, $col->Extra);
}

echo "\n=== SAMPLE DATA (5 rows) ===\n";
$rows = $m->table('planning_preventive_mtc')->limit(5)->get();
print_r($rows);

echo "\n=== COUNT ===\n";
echo $m->table('planning_preventive_mtc')->count() . " records\n";

echo "\n=== STRUCTURE: itemcheck_mtc (checklist items) ===\n";
$columns2 = $m->select("DESCRIBE itemcheck_mtc");
foreach ($columns2 as $col) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", 
        $col->Field, $col->Type, $col->Null, $col->Key, $col->Default, $col->Extra);
}

echo "\n=== SAMPLE itemcheck_mtc (5 rows) ===\n";
$rows2 = $m->table('itemcheck_mtc')->limit(5)->get();
print_r($rows2);

echo "\n=== STRUCTURE: standar_mtc (standards) ===\n";
$columns3 = $m->select("DESCRIBE standar_mtc");
foreach ($columns3 as $col) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", 
        $col->Field, $col->Type, $col->Null, $col->Key, $col->Default, $col->Extra);
}

echo "\n=== SAMPLE standar_mtc (5 rows) ===\n";
$rows3 = $m->table('standar_mtc')->limit(5)->get();
print_r($rows3);

echo "\n=== STRUCTURE: actual_preventive_mtc (realisasi) ===\n";
$columns4 = $m->select("DESCRIBE actual_preventive_mtc");
foreach ($columns4 as $col) {
    echo sprintf("%-25s %-20s %-10s %-10s %-10s %s\n", 
        $col->Field, $col->Type, $col->Null, $col->Key, $col->Default, $col->Extra);
}

echo "\n=== SAMPLE actual_preventive_mtc (5 rows) ===\n";
$rows4 = $m->table('actual_preventive_mtc')->limit(5)->get();
print_r($rows4);