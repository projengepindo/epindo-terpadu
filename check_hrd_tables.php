<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

// Check if there are HRD tables in local DB
$tables = [
    'users',
    'absensi_karyawan',
    'cuti_izin_lembur',
    'mutasi_demosi_promosi',
    'penilaian_karyawan',
    'training_karyawan',
];

foreach ($tables as $table) {
    try {
        $count = DB::table($table)->count();
        echo "✅ $table: $count records\n";
    } catch (\Exception $e) {
        echo "❌ $table: " . $e->getMessage() . "\n";
    }
}

// Check migrations for HRD
echo "\n=== HRD Migrations ===\n";
$migrations = DB::table('migrations')->where('migration', 'LIKE', '%hrd%')->orWhere('migration', 'LIKE', '%karyawan%')->orWhere('migration', 'LIKE', '%absensi%')->orWhere('migration', 'LIKE', '%mutasi%')->orWhere('migration', 'LIKE', '%cuti%')->orWhere('migration', 'LIKE', '%training%')->get();
foreach ($migrations as $m) {
    echo $m->migration . "\n";
}