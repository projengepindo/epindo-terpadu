<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\MaintenanceMachine;
use App\Models\RepairOrder;
use App\Enums\RepairStatus;
use Illuminate\Support\Carbon;

$m = DB::connection('epindo_master');
$machinesCreated = 0;
$machinesUpdated = 0;
$machineMap = [];

foreach ($m->table('listmesin_mtc')->get() as $lm) {
    $code = trim((string) ($lm->no_seri ?: 'ERP-M-'.$lm->id));
    if ($code === '') {
        $code = 'ERP-M-'.$lm->id;
    }
    $code = substr($code, 0, 40);
    $line = strtoupper(trim((string) ($lm->line ?: 'ALL')));
    if ($line === 'PZ5') {
        $line = 'PZ6';
    } elseif ($line === 'PHC1') {
        $line = 'PHC';
    }

    $installedYear = null;
    foreach ([$lm->tgl_pakai ?? null, $lm->tgl_beli ?? null] as $dateCandidate) {
        if ($dateCandidate && preg_match('/^(\d{4})/', (string) $dateCandidate, $ym)) {
            $yr = (int) $ym[1];
            if ($yr >= 1970 && $yr <= 2100) {
                $installedYear = $yr;
                break;
            }
        }
    }

    $machine = MaintenanceMachine::updateOrCreate(
        ['code' => $code],
        [
            'name' => substr(trim((string) ($lm->nama_mesin ?: 'Mesin #'.$lm->id)), 0, 150),
            'line_code' => substr($line, 0, 20),
            'location' => ($loc = trim((string) ($lm->type_mesin ?? ''))) !== '' ? substr($loc, 0, 100) : null,
            'manufacturer' => ($maker = trim((string) ($lm->maker ?? ''))) !== '' ? substr($maker, 0, 100) : null,
            'serial_number' => ($sn = trim((string) ($lm->no_seri ?? ''))) !== '' ? substr($sn, 0, 100) : null,
            'installed_year' => $installedYear,
            'is_active' => true,
        ]
    );
    $machineMap[$lm->id] = $machine;
    if ($machine->wasRecentlyCreated) {
        $machinesCreated++;
    } else {
        $machinesUpdated++;
    }
}

echo "Machines created: $machinesCreated\n";
echo "Machines updated: $machinesUpdated\n";

$minDate = (string) config('epindo.sync_start_date', '2026-01-01');
$breakdownsCreated = 0;
$mtcRows = $m->table('mtc_mesin')
    ->whereDate('tgl', '>=', $minDate)
    ->orderByDesc('id')
    ->get();
foreach ($mtcRows as $r) {
    $nomor = 'ERP-MTC-'.$r->id;
    if (RepairOrder::where('nomor', $nomor)->exists()) {
        continue;
    }

    $mc = $machineMap[$r->id_mesin] ?? null;
    $line = $mc?->line_code ?: 'PZ6';
    $startedAt = ($r->tgl_mulai && $r->jam_mulai) ? "{$r->tgl_mulai} {$r->jam_mulai}" : null;
    $completedAt = ($r->tgl_selesai && $r->jam_selesai) ? "{$r->tgl_selesai} {$r->jam_selesai}" : null;
    $downtimeHours = 0.0;
    if ($startedAt && $completedAt) {
        try {
            $downtimeHours = round(max(0, Carbon::parse($startedAt)->diffInMinutes(Carbon::parse($completedAt)) / 60), 2);
        } catch (\Throwable) {
        }
    }

    $reqDate = $r->tgl ?: now()->toDateString();
    $commitDate = $r->tgl_selesai ?: $reqDate;

    RepairOrder::create([
        'nomor' => $nomor,
        'tanggal_request' => $reqDate,
        'waktu_request' => $r->jam_buat,
        'kepada' => 'Maintenance',
        'dari_line' => $line,
        'nama_alat' => $mc?->name ?: ('Mesin #'.$r->id_mesin),
        'detail' => substr(trim((string) ($r->masalah ?: '-')), 0, 2000),
        'penyebab' => $r->penyebab ? substr(trim((string) $r->penyebab), 0, 1000) : null,
        'tindakan' => $r->perbaikan ? substr(trim((string) $r->perbaikan), 0, 2000) : null,
        'hasil_pekerjaan' => $r->hasil_perbaikan ? substr(trim((string) $r->hasil_perbaikan), 0, 1000) : null,
        'initial_commitment_date' => $commitDate,
        'effective_commitment_date' => $commitDate,
        'started_at' => $startedAt,
        'completed_at' => $completedAt,
        'repair_hours' => $downtimeHours,
        'downtime_hours' => $downtimeHours,
        'status' => $completedAt ? RepairStatus::Completed : RepairStatus::InProgress,
    ]);
    $breakdownsCreated++;
}

echo "Breakdowns created: $breakdownsCreated\n";
echo "Done!\n";