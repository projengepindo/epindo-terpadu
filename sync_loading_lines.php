<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\LoadingShift;
use App\Models\LoadingItem;
use Carbon\Carbon;

echo "=== SYNC LOADING OTHER LINES FROM ERP (2026) ===\n\n";

if (! (bool) env('EPINDO_MASTER_ENABLED', true)
    || empty(config('database.connections.epindo_master.host'))
    || empty(config('database.connections.epindo_master.database'))
    || empty(config('database.connections.epindo_master.username'))) {
    echo "ERROR: Koneksi epindo_master belum aktif.\n";
    exit(1);
}

$m = DB::connection('epindo_master');

// Lines to sync (excluding PZ6 which is done)
$tableLineMap = [
    'loading_pzir' => 'PZIR',
    'loading_phc' => 'PHC',
    'loading_pen' => 'PEN',
    'loading_nikel' => 'PZ6',  // Already has PZ6 data
    'loading_barrel' => 'PBR',
];

$startDate = '2026-01-01';
$endDate = '2027-01-01';

$totalShiftsCreated = 0;
$totalItemsCreated = 0;

foreach ($tableLineMap as $erpTable => $lineCode) {
    if (! $m->getSchemaBuilder()->hasTable($erpTable)) {
        echo "Table $erpTable not found, skipping\n";
        continue;
    }
    
    echo "\n=== Processing $erpTable (Line: $lineCode) ===\n";
    
    // Get shifts from shift table if exists
    $shiftTable = 'shift_' . str_replace('loading_', '', $erpTable);
    $shifts = [];
    if ($m->getSchemaBuilder()->hasTable($shiftTable)) {
        $shiftRows = $m->table($shiftTable)
            ->where('tgl_shift', '>=', $startDate)
            ->where('tgl_shift', '<', $endDate)
            ->get();
        foreach ($shiftRows as $sr) {
            $shifts[$sr->id_shift] = [
                'date' => $sr->tgl_shift,
                'time' => $sr->jam_shift,
                'leader' => $sr->name_leader ?? '',
                'jam_kerja' => $sr->jam_kerja ?? 8,
                'jumlah_mp' => $sr->jumlah_mp ?? 10,
                'catatan_loading' => $sr->catatan_loading ?? '',
                'catatan_inspeksi' => $sr->catatan_inspeksi ?? '',
            ];
        }
        echo "  Found {$shiftRows->count()} shift records in $shiftTable\n";
    }
    
    // Get loading items grouped by shift - use chunked query
    $loadings = $m->table($erpTable)
        ->where('tgl_input_loading', '>=', $startDate)
        ->where('tgl_input_loading', '<', $endDate)
        ->orderBy('tgl_input_loading')
        ->orderBy('id_shift')
        ->get(['id', 'id_shift', 'tgl_input_loading', 'jam_input_loading', 'id_leader', 'cus_id', 'part_id', 'color', 'qty', 'total_luas_permukaan', 'mikron_loading', 'id_hanger', 'id_tipe_jig', 'tipe_jig', 'no_lot']);
    
    echo "  Found {$loadings->count()} loading items (2026)\n";
    
    if ($loadings->count() === 0) continue;
    
    // Group by id_shift + date
    $grouped = $loadings->groupBy(function($item) {
        return $item->id_shift . '|' . $item->tgl_input_loading;
    });
    
    echo "  Unique shifts: {$grouped->count()}\n";
    
    $shiftsCreated = 0;
    $itemsCreated = 0;
    
    // Prepare batch insert data
    $shiftInserts = [];
    $shiftIdMap = [];
    
    // First pass: collect all shifts to create
    foreach ($grouped as $key => $items) {
        [$shiftCode, $shiftDate] = explode('|', $key);
        $mapKey = "$lineCode|$shiftCode|$shiftDate";
        
        // Check if shift already exists locally
        $existing = LoadingShift::where('line', $lineCode)
            ->where('shift_code', $shiftCode)
            ->where('shift_date', $shiftDate)
            ->first();
        
        if ($existing) {
            $shiftIdMap[$mapKey] = $existing->id;
            continue;
        }
        
        // Get shift info
        $shiftInfo = $shifts[$shiftCode] ?? [
            'date' => $shiftDate,
            'time' => $items->first()->jam_input_loading ?? '06:00:00',
            'leader' => '',
            'jam_kerja' => 8,
            'jumlah_mp' => 10,
            'catatan_loading' => '',
            'catatan_inspeksi' => '',
        ];
        
        // Get leader name
        $leaderId = $items->first()->id_leader ?? 0;
        if ($leaderId) {
            $leader = $m->table('karyawan_all')->where('nik', $leaderId)->first();
            if ($leader) $shiftInfo['leader'] = $leader->nama;
        }
        
        $shiftInserts[] = [
            'line' => $lineCode,
            'shift_code' => $shiftCode,
            'shift_date' => $shiftDate,
            'shift_time' => $shiftInfo['time'],
            'leader_name' => $shiftInfo['leader'],
            'jam_kerja' => $shiftInfo['jam_kerja'],
            'jumlah_mp' => $shiftInfo['jumlah_mp'],
            'catatan_loading' => $shiftInfo['catatan_loading'],
            'catatan_inspeksi' => $shiftInfo['catatan_inspeksi'],
            'status' => 'Selesai',
            'target_hanger' => 200,
            'target_dm' => 28000,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
    
    // Batch insert shifts
    if (!empty($shiftInserts)) {
        $chunkSize = 500;
        foreach (array_chunk($shiftInserts, $chunkSize) as $chunk) {
            DB::table('loading_shifts')->insert($chunk);
            // Get the inserted IDs
            $firstShift = $chunk[0];
            $inserted = DB::table('loading_shifts')
                ->where('line', $firstShift['line'])
                ->where('shift_date', $firstShift['shift_date'])
                ->whereIn('shift_code', array_column($chunk, 'shift_code'))
                ->orderBy('shift_code')
                ->pluck('id', 'shift_code');
            foreach ($chunk as $shift) {
                $mapKey = "{$shift['line']}|{$shift['shift_code']}|{$shift['shift_date']}";
                $shiftIdMap[$mapKey] = $inserted[$shift['shift_code']] ?? null;
            }
            $shiftsCreated += count($chunk);
        }
    }
    
    // Second pass: collect all items
    $itemInserts = [];
    foreach ($grouped as $key => $items) {
        [$shiftCode, $shiftDate] = explode('|', $key);
        $mapKey = "$lineCode|$shiftCode|$shiftDate";
        $shiftId = $shiftIdMap[$mapKey] ?? null;
        
        if (! $shiftId) {
            // Try to find existing
            $existing = LoadingShift::where('line', $lineCode)
                ->where('shift_code', $shiftCode)
                ->where('shift_date', $shiftDate)
                ->first();
            if ($existing) {
                $shiftId = $existing->id;
            }
        }
        if (! $shiftId) continue;
        
        foreach ($items as $item) {
            // Check if item exists
            $existingItem = LoadingItem::where('loading_shift_id', $shiftId)
                ->where('cus_code', (string)$item->cus_id)
                ->where('id_hanger', $item->id_hanger ?? 1)
                ->where('waktu_input_loading', $item->jam_input_loading)
                ->exists();
            
            if ($existingItem) continue;
            
            // Get customer code
            $cusCode = '';
            if ($item->cus_id) {
                $cus = $m->table('mstcustomer')->where('cus_id', $item->cus_id)->first();
                $cusCode = $cus ? $cus->cus_code : (string)$item->cus_id;
            }
            
            // Get part name
            $partName = '';
            if ($item->part_id) {
                $part = $m->table('part_all')->where('part_id', $item->part_id)->first();
                $partName = $part ? $part->partname : "Part #{$item->part_id}";
            }
            
            $itemInserts[] = [
                'loading_shift_id' => $shiftId,
                'line' => $lineCode,
                'material_type' => 'Raw',
                'is_planned' => true,
                'id_hanger' => $item->id_hanger ?? 1,
                'cus_code' => $cusCode,
                'nama_part' => $partName,
                'warna' => $item->color ?? '',
                'mikron' => $item->mikron_loading ?? 8,
                'tipe_jig' => $item->tipe_jig ?? '',
                'id_tipe_jig' => $item->id_tipe_jig ?? '',
                'no_lot' => $item->no_lot ?? null,
                'waktu_input_loading' => $item->jam_input_loading ?? '07:00:00',
                'qty_pcs' => $item->qty ?? 0,
                'luas_dm' => $item->total_luas_permukaan ?? 0,
                'mikron_total' => ($item->mikron_loading ?? 0) * ($item->total_luas_permukaan ?? 0),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
    }
    
    // Batch insert items
    if (!empty($itemInserts)) {
        $chunkSize = 1000;
        foreach (array_chunk($itemInserts, $chunkSize) as $chunk) {
            DB::table('loading_items')->insert($chunk);
            $itemsCreated += count($chunk);
        }
    }
    
    $totalShiftsCreated += $shiftsCreated;
    $totalItemsCreated += $itemsCreated;
    echo "  Created: {$shiftsCreated} shifts, {$itemsCreated} items\n";
}

echo "\n=== SUMMARY ===\n";
echo "Total Shifts Created: $totalShiftsCreated\n";
echo "Total Items Created: $totalItemsCreated\n";
echo "Total Loading Shifts Now: " . LoadingShift::count() . "\n";
echo "Total Loading Items Now: " . LoadingItem::count() . "\n";
echo "\n=== DONE ===\n";