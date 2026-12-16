<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$m = DB::connection('epindo_master');
echo "Testing connection...\n";
try {
    $tables = $m->select('SHOW TABLES LIKE "%mtc%"');
    echo "Tables matching %mtc%:\n";
    print_r($tables);
    
    $count1 = $m->table('listmesin_mtc')->count();
    echo "listmesin_mtc count: " . $count1 . "\n";
    
    $count2 = $m->table('mtc_mesin')->count();
    echo "mtc_mesin count: " . $count2 . "\n";
    
    // Sample data
    if ($count1 > 0) {
        echo "Sample listmesin_mtc:\n";
        print_r($m->table('listmesin_mtc')->limit(3)->get());
    }
    if ($count2 > 0) {
        echo "Sample mtc_mesin:\n";
        print_r($m->table('mtc_mesin')->limit(3)->get());
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}