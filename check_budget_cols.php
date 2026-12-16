<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

echo "=== budget_purch columns ===\n";
$cols = $m->select("DESCRIBE budget_purch");
foreach ($cols as $c) {
    echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}

echo "\n=== item_budget_purch columns ===\n";
$cols = $m->select("DESCRIBE item_budget_purch");
foreach ($cols as $c) {
    echo sprintf("%-30s %-20s %-10s %-10s %-10s %s\n", $c->Field, $c->Type, $c->Null, $c->Key, $c->Default, $c->Extra);
}

echo "\n=== Sample item_budget_purch ===\n";
$rows = $m->table('item_budget_purch')->limit(3)->get();
print_r($rows);