<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$m = DB::connection('epindo_master');

$emps = $m->table('karyawan_all')
    ->where('keterangan', 'AKTIF')
    ->whereNull('jabatan')
    ->orWhere('jabatan', '')
    ->get(['id', 'nik', 'nama', 'jabatan', 'posisi', 'divisi', 'sub_departemen']);

echo "Employees with empty jabatan:\n";
foreach ($emps as $e) {
    echo "  NIK: {$e->nik}, Nama: {$e->nama}, Jabatan: '{$e->jabatan}', Posisi: '{$e->posisi}', Divisi: {$e->divisi}, Sub: {$e->sub_departemen}\n";
}