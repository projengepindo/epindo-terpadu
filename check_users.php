<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$users = App\Models\User::all();
foreach($users as $u) {
    $role = $u->role instanceof \BackedEnum ? $u->role->value : (string)$u->role;
    echo $u->email . ' | ' . $role . ' | div:' . ($u->division_id ?? 'null') . ' | dept:' . ($u->department_id ?? 'null') . PHP_EOL;
}