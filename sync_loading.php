<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\LoadingShift;
use App\Models\LoadingItem;
use Carbon\Carbon;

echo "=== SYNC LOADING SHIFT FROM ERP (2026) ===\n\n";

if (! (bool) env('EPINDO_MASTER_ENABLED', true)
    || empty(config('database.connections.epindo_master.host'))
    || empty(config('database.connections.epindo_master.database'))
    || empty(config('database.connections.epindo_master.username'))) {
    echo "ERROR: Koneksi epindo_master belum aktif.\n";
    exit(1);
}

$m = DB::connection('epindo_master');

// Map ERP table to line code
$tableLineMap = [
    'loading_pz6' => 'PZ6',
    'loading_pzir' => 'PZIR',
    'loading_phc' => 'PHC',
    'loading_pen' => 'PEN',
    'loading_nikel' => 'PZ6',  // Nickel line maps to PZ6
    'loading_barrel' => 'PBR', // Barrel line maps to PBR
    // loading_pn1 doesn't exist, loading_pbr doesn't exist
];

$startDate = '2026-01-01';
$endDate = '2027-01-01'; // up to now (2026 full year)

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
    
    // Get loading items grouped by shift
    $loadings = $m->table($erpTable)
        ->where('tgl_input_loading', '>=', $startDate)
        ->where('tgl_input_loading', '<', $endDate)
        ->orderBy('tgl_input_loading')
        ->orderBy('id_shift')
        ->get();
    
    echo "  Found {$loadings->count()} loading items (2026)\n";
    
    // Group by id_shift + date
    $grouped = $loadings->groupBy(function($item) {
        return $item->id_shift . '|' . $item->tgl_input_loading;
    });
    
    echo "  Unique shifts: {$grouped->count()}\n";
    
    $shiftsCreated = 0;
    $itemsCreated = 0;
    
    foreach ($grouped as $key => $items) {
        [$shiftCode, $shiftDate] = explode('|', $key);
        
        // Check if shift already exists
        $existing = LoadingShift::where('line', $lineCode)
            ->where('shift_code', $shiftCode)
            ->where('shift_date', $shiftDate)
            ->first();
        
        if ($existing) {
            // Update items if needed
            $shift = $existing;
        } else {
            // Get shift info from shift table
            $shiftInfo = $shifts[$shiftCode] ?? [
                'date' => $shiftDate,
                'time' => $items->first()->jam_input_loading ?? '06:00:00',
                'leader' => '',
                'jam_kerja' => 8,
                'jumlah_mp' => 10,
                'catatan_loading' => '',
                'catatan_inspeksi' => '',
            ];
            
            // Get leader name from first item
            $leaderId = $items->first()->id_leader ?? 0;
            if ($leaderId) {
                $leader = $m->table('karyawan_all')->where('nik', $leaderId)->first();
                if ($leader) {
                    $shiftInfo['leader'] = $leader->nama;
                }
            }
            
            $shift = LoadingShift::create([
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
            ]);
            $shiftsCreated++;
        }
        
        // Create loading items
        foreach ($items as $item) {
            $itemKey = $item->id_shift . '|' . $item->id;
            
            $existingItem = LoadingItem::where('loading_shift_id', $shift->id)
                ->where('cus_code', $item->cus_id ? (string)$item->cus_id : '')
                ->where('id_hanger', $item->id_hanger)
                ->where('waktu_input_loading', $item->jam_input_loading)
                ->first();
            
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
            
            // Get color name
            $color = $item->color ?? '';
            
            // Get jig type
            $tipeJig = $item->tipe_jig ?? '';
            $idTipeJig = $item->id_tipe_jig ?? '';
            
            LoadingItem::create([
                'loading_shift_id' => $shift->id,
                'line' => $lineCode,
                'material_type' => 'Raw', // default
                'is_planned' => true,
                'id_hanger' => $item->id_hanger ?? 1,
                'cus_code' => $cusCode,
                'nama_part' => $partName,
                'warna' => $color,
                'mikron' => $item->mikron_loading ?? 8,
                'tipe_jig' => $tipeJig,
                'id_tipe_jig' => $idTipeJig,
                'no_lot' => $item->no_lot ?? null,
                'waktu_input_loading' => $item->jam_input_loading ?? '07:00:00',
                'qty_pcs' => $item->qty ?? 0,
                'luas_dm' => $item->total_luas_permukaan ?? 0,
                'mikron_total' => ($item->mikron_loading ?? 0) * ($item->total_luas_permukaan ?? 0),
            ]);
            $itemsCreated++;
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