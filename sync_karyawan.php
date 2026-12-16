<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Division;
use App\Models\Department;
use App\Enums\Role;
use App\Enums\UserLevel;

echo "=== SYNC KARYAWAN FROM ERP (karyawan_all) ===\n\n";

if (! (bool) env('EPINDO_MASTER_ENABLED', true)
    || empty(config('database.connections.epindo_master.host'))
    || empty(config('database.connections.epindo_master.database'))
    || empty(config('database.connections.epindo_master.username'))) {
    echo "ERROR: Koneksi epindo_master belum aktif.\n";
    exit(1);
}

$m = DB::connection('epindo_master');

// Get local divisions & departments for mapping
$divisions = Division::pluck('id', 'code');
$departments = Department::pluck('id', 'code');

echo "Local Divisions: " . $divisions->count() . "\n";
echo "Local Departments: " . $departments->count() . "\n";

// Map ERP divisi to local division codes
$divisiMap = [
    'PRODUKSI' => 'PROD',
    'PRODUCTION' => 'PROD',
    'MAINTENANCE' => 'MNT',
    'MARKETING, CSO' => 'MKT-CSO',
    'MARKETING' => 'MKT-CSO',
    'CSO' => 'MKT-CSO',
    'ADMINISTRASI' => 'ADM',
    'ADMINISTRATION' => 'ADM',
    'QA, QC, WAREHOUSE' => 'MSQA',
    'QA, QC' => 'MSQA',
    'WAREHOUSE' => 'MSQA',
    'HRD' => 'HRGA',
    'HRGA' => 'HRGA',
    'GA' => 'HRGA',
    'SHE' => 'HRGA',
    'K3' => 'HRGA',
    'HCM' => 'HRGA',
];

// Map ERP sub_departemen to local department codes
$deptMap = [
    'PZ6' => 'PRD',
    'PZIR' => 'PRD',
    'PN1' => 'PRD',
    'PBR' => 'PRD',
    'PHC' => 'PRD',
    'PEN' => 'PRD',
    'PRD' => 'PRD',
    'ENG' => 'ENG',
    'MNT' => 'MNT',
    'IFD' => 'IFD',
    'MKT' => 'MKT',
    'CSO' => 'CSO',
    'QA' => 'QA',
    'PUR' => 'PUR',
    'FIN' => 'FIN',
    'IT' => 'IT',
    'HRD' => 'HRD',
    'GA' => 'HRD',
    'SHE' => 'SHE',
    'K3' => 'SHE',
];

// Map jabatan to role (using enum values)
$jabatanRoleMap = [
    'DIREKTUR' => Role::Management->value,
    'MANAGER' => Role::DepartmentHead->value,
    'KADIV' => Role::DivisionHead->value,
    'KADEP' => Role::DepartmentHead->value,
    'KASI' => Role::DepartmentHead->value,
    'SUPERVISOR' => Role::DepartmentHead->value,
    'SPV' => Role::DepartmentHead->value,
    'LEADER' => Role::DepartmentHead->value,
    'STAFF' => Role::Staff->value,
    'OPERATOR' => Role::Staff->value,
    'ADMIN' => Role::Staff->value,
    'ASISTEN' => Role::Staff->value,
];

// Map level from role
$levelMap = [
    Role::SuperAdmin->value => UserLevel::AdminIso,
    Role::Management->value => UserLevel::ReceiverSpk,
    Role::DivisionHead->value => UserLevel::Examiner,
    Role::DepartmentHead->value => UserLevel::Examiner,
    Role::Staff->value => UserLevel::Requester,
    Role::Viewer->value => UserLevel::Requester,
];

// Get ERP employees
$erpEmployees = $m->table('karyawan_all')
    ->where('keterangan', 'AKTIF')
    ->orderBy('divisi')
    ->orderBy('sub_departemen')
    ->orderBy('nama')
    ->get([
        'id', 'nik', 'nama', 'no_hp', 'tgl_lahir', 'divisi', 'sub_departemen', 'jabatan', 'posisi',
        'lane', 'status', 'keterangan', 'waktu_bergabung', 'tgl_mulai_kontrak', 'tgl_berakhir_kontrak',
        'cuti_total', 'cuti_terpakai', 'cuti_sisa',
    ]);

echo "ERP Active Employees: {$erpEmployees->count()}\n\n";

$created = 0;
$updated = 0;
$skipped = 0;
$errors = 0;

foreach ($erpEmployees as $emp) {
    try {
        // Map division
        $erpDivisi = strtoupper(trim((string) ($emp->divisi ?? '')));
        $localDivCode = $divisiMap[$erpDivisi] ?? null;
        $divisionId = $localDivCode ? ($divisions[$localDivCode] ?? null) : null;
        
        // Map department
        $erpDept = strtoupper(trim((string) ($emp->sub_departemen ?? $emp->lane ?? $emp->posisi ?? '')));
        $localDeptCode = $deptMap[$erpDept] ?? null;
        $departmentId = $localDeptCode ? ($departments[$localDeptCode] ?? null) : null;
        
        // Determine role from jabatan
        $erpJabatan = strtoupper(trim((string) ($emp->jabatan ?? '')));
        $roleValue = Role::Staff->value; // default
        foreach ($jabatanRoleMap as $key => $r) {
            if (str_contains($erpJabatan, $key)) {
                $roleValue = $r;
                break;
            }
        }
        $role = Role::tryFrom($roleValue) ?? Role::Staff;
        
        $level = $levelMap[$roleValue] ?? UserLevel::Requester;
        
        // Generate email from NIK
        $email = 'emp' . $emp->nik . '@epindo.local';
        
        // Check if user exists (by email or NIK in name)
        $existing = User::where('email', $email)->first();
        
        if (! $existing) {
            // Try find by NIK in name field (from demo seeders)
            $existing = User::whereRaw("name LIKE ?", ["%({$emp->nik})%"])->first();
        }
        
        if (! $existing) {
            // Try find by similar name
            $existing = User::where('name', 'LIKE', '%' . $emp->nama . '%')->first();
        }
        
        $jobTitle = $emp->jabatan ?: 'Karyawan';
        if ($emp->posisi) {
            $jobTitle .= ' - ' . $emp->posisi;
        }
        
        $deptLabel = $emp->sub_departemen;
        if ($emp->lane) {
            $deptLabel .= ' - ' . $emp->lane;
        }
        
        $data = [
            'name' => $emp->nama . ' (' . $emp->nik . ')',
            'email' => $email,
            'role' => $role,
            'job_title' => $jobTitle,
            'division_id' => $divisionId,
            'department_id' => $departmentId,
            'department_label' => $deptLabel ?: $jobTitle,
            'role_title' => $jobTitle,
            'level' => $level,
            'is_active' => true,
            'password' => Hash::make('password'), // default password
        ];
        
        if ($existing) {
            $existing->update($data);
            $updated++;
        } else {
            User::create($data);
            $created++;
        }
        
    } catch (\Exception $e) {
        $errors++;
        echo "Error for {$emp->nama} ({$emp->nik}): " . $e->getMessage() . "\n";
    }
}

echo "\n=== SUMMARY ===\n";
echo "Created: $created\n";
echo "Updated: $updated\n";
echo "Skipped: $skipped\n";
echo "Errors: $errors\n";
echo "Total Users Now: " . User::count() . "\n";

// Show division/department distribution
echo "\n=== Users by Division ===\n";
$byDiv = User::with('division:id,name')->get()->groupBy('division.name');
foreach ($byDiv as $divName => $users) {
    echo "  $divName: " . $users->count() . "\n";
}

echo "\n=== Users by Department ===\n";
$byDept = User::with('department:id,name')->get()->groupBy('department.name');
foreach ($byDept as $deptName => $users) {
    echo "  $deptName: " . $users->count() . "\n";
}

echo "\n=== Users by Role ===\n";
$byRole = User::get()->groupBy('role');
foreach ($byRole as $role => $users) {
    echo "  $role: " . $users->count() . "\n";
}

echo "\n=== DONE ===\n";