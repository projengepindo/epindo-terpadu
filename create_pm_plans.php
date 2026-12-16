<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\MaintenanceMachine;
use App\Models\MaintenancePmPlan;
use Illuminate\Support\Facades\DB;

echo "=== Creating PM Plans from Autonomous Maintenance Data ===\n\n";

$m = DB::connection('epindo_master');

// Get all machines from local DB
$machines = MaintenanceMachine::where('is_active', true)->get()->keyBy('id');
echo "Local machines: " . $machines->count() . "\n";

// Get autonomous maintenance data (shift-level checks)
$autoRows = $m->table('autonomous_mtc_line')
    ->whereNull('deleted_at')
    ->get();

echo "Autonomous maintenance records: " . $autoRows->count() . "\n";

// Get itemcheck_mtc for checklist details
$checkItems = $m->table('itemcheck_mtc')->get()->keyBy('id');
echo "Check items: " . $checkItems->count() . "\n";

// Get metode_mtc
$methods = $m->table('metode_mtc')->get()->keyBy('id');
echo "Methods: " . $methods->count() . "\n";

// Get standar_mtc
$standards = $m->table('standar_mtc')->get()->keyBy('id');
echo "Standards: " . $standards->count() . "\n";

// Map ERP line to local line_code
$lineMap = [
    'PZ5' => 'PZ6',
    'PZ6' => 'PZ6',
    'PZIR' => 'PZIR',
    'PN1' => 'PN1',
    'PBR' => 'PBR',
    'PHC' => 'PHC',
    'PHC1' => 'PHC',
    'PEN' => 'PEN',
];

// Group autonomous by line + proses
$grouped = $autoRows->groupBy(function($r) use ($lineMap) {
    $line = $lineMap[strtoupper(trim($r->line))] ?? 'PZ6';
    return $line . '|' . $r->id_proses;
});

$plansCreated = 0;
$plansSkipped = 0;

foreach ($grouped as $key => $items) {
    [$lineCode, $prosesId] = explode('|', $key);
    
    // Find machines for this line
    $lineMachines = $machines->filter(fn($m) => $m->line_code === $lineCode);
    if ($lineMachines->isEmpty()) {
        echo "No machines for line $lineCode, skipping\n";
        continue;
    }
    
    // Use first machine as representative (or create per machine)
    $machine = $lineMachines->first();
    
    // Build checklist from autonomous items
    $checklist = [];
    foreach ($items as $item) {
        $checkItem = $checkItems->get($item->item_check);
        $method = $methods->get($item->metode);
        $standard = $standards->get($item->standar);
        
        $desc = trim($item->item_check);
        if ($checkItem) $desc = $checkItem->item_check;
        if ($method) $desc .= " (Metode: {$method->metode})";
        if ($standard && $standard->standar) $desc .= " | Std: {$standard->standar}";
        if ($standard && $standard->jenis === 'Hitung' && ($standard->min || $standard->max)) {
            $desc .= " | Range: " . ($standard->min ?? '-') . " - " . ($standard->max ?? '-');
        }
        
        $checklist[] = $desc;
    }
    
    // Determine frequency from frekuensi field
    $freqText = $items->first()->frekuensi ?? 'Tiap shift';
    $frequency = 'daily';
    $frequencyDays = 1;
    
    if (stripos($freqText, 'minggu') !== false || stripos($freqText, 'weekly') !== false) {
        $frequency = 'weekly';
        $frequencyDays = 7;
    } elseif (stripos($freqText, 'bulan') !== false || stripos($freqText, 'monthly') !== false) {
        $frequency = 'monthly';
        $frequencyDays = 30;
    } elseif (stripos($freqText, 'tahun') !== false || stripos($freqText, 'yearly') !== false) {
        $frequency = 'yearly';
        $frequencyDays = 365;
    }
    
    // Get proses name
    $proses = $m->table('proses_mtc')->where('id', $prosesId)->first();
    $prosesName = $proses ? $proses->nama_proses : "Proses #$prosesId";
    
    $planName = "AM: $prosesName - $lineCode (Autonomous Maintenance)";
    
    // Check if plan already exists
    $exists = MaintenancePmPlan::where('maintenance_machine_id', $machine->id)
        ->where('name', $planName)
        ->exists();
    
    if ($exists) {
        $plansSkipped++;
        continue;
    }
    
    $plan = MaintenancePmPlan::create([
        'maintenance_machine_id' => $machine->id,
        'name' => $planName,
        'frequency' => $frequency,
        'frequency_days' => $frequencyDays,
        'checklist' => $checklist,
        'pic_name' => null,
        'estimated_hours' => 0.5,
        'notes' => "Auto-generated from autonomous_mtc_line (ERP). Proses: $prosesName, Line: $lineCode, Frekuensi: $freqText",
        'is_active' => true,
    ]);
    
    $plansCreated++;
    echo "Created: {$plan->name} (Machine: {$machine->code}, Freq: $frequency, Items: " . count($checklist) . ")\n";
}

echo "\n=== Creating Standard PM Plans per Machine (Weekly/Monthly/Yearly) ===\n";

// Also create standard PM plans for each machine type
$standardPlans = [
    ['name' => 'PM Harian - Cek Umum', 'frequency' => 'daily', 'frequency_days' => 1, 'checklist' => [
        'Cek kebersihan area mesin',
        'Cek kebocoran oli/air/kimia',
        'Cek suara/ getaran abnormal',
        'Cek indikator/ lampu kontrol',
        'Cek safety guard/ cover',
    ], 'estimated_hours' => 0.5],
    ['name' => 'PM Mingguan - Inspeksi Detail', 'frequency' => 'weekly', 'frequency_days' => 7, 'checklist' => [
        'Cek kondisi belt/ chain/ coupling',
        'Cek level oli/ coolant/ hydraulic',
        'Cek filter udara/ oli',
        'Cek baut/ mur longgar',
        'Cek kondisi kabel/ koneksi listrik',
        'Bersihkan debu/ kotoran pada mesin',
        'Test fungsi emergency stop',
    ], 'estimated_hours' => 1.0],
    ['name' => 'PM Bulanan - Preventif Lengkap', 'frequency' => 'monthly', 'frequency_days' => 30, 'checklist' => [
        'Ganti oli/ coolant sesuai jadwal',
        'Bersihkan/ ganti filter',
        'Cek ketegangan belt/ chain',
        'Inspeksi bearing/ gearbox',
        'Cek kalibrasi sensor/ gauge',
        'Test alarm/ safety system',
        'Cek kondisi sparepart kritis',
        'Isi logbook PM',
    ], 'estimated_hours' => 2.0],
    ['name' => 'PM Tahunan - Overhaul', 'frequency' => 'yearly', 'frequency_days' => 365, 'checklist' => [
        'Bongkar inspeksi internal',
        'Ganti bearing/ seal/ packing',
        'Cek alignment/ balancing',
        'Overhaul komponen kritis',
        'Kalibrasi ulang alat ukur',
        'Update dokumen spesifikasi',
        'Evaluasi umur komponen',
        'Rencana penggantian tahun depan',
    ], 'estimated_hours' => 8.0],
];

$stdCreated = 0;
foreach ($machines as $machine) {
    foreach ($standardPlans as $sp) {
        $planName = $sp['name'] . " - {$machine->code}";
        
        $exists = MaintenancePmPlan::where('maintenance_machine_id', $machine->id)
            ->where('name', $planName)
            ->exists();
        
        if ($exists) continue;
        
        MaintenancePmPlan::create([
            'maintenance_machine_id' => $machine->id,
            'name' => $planName,
            'frequency' => $sp['frequency'],
            'frequency_days' => $sp['frequency_days'],
            'checklist' => $sp['checklist'],
            'pic_name' => null,
            'estimated_hours' => $sp['estimated_hours'],
            'notes' => "Standard PM template untuk {$machine->name} ({$machine->line_code})",
            'is_active' => true,
        ]);
        
        $stdCreated++;
    }
}

echo "\n=== SUMMARY ===\n";
echo "Autonomous Maintenance Plans created: $plansCreated\n";
echo "Autonomous Maintenance Plans skipped (exist): $plansSkipped\n";
echo "Standard PM Plans created: $stdCreated\n";
echo "Total PM Plans: " . MaintenancePmPlan::count() . "\n";
echo "Done!\n";