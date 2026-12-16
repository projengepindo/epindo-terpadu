<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\IncomingReceipt;
use App\Models\IncomingCheckCard;
use App\Models\IncomingBuffingLog;
use Carbon\Carbon;

echo "=== SYNC INCOMING FROM ERP ===\n\n";

if (! (bool) env('EPINDO_MASTER_ENABLED', true)
    || empty(config('database.connections.epindo_master.host'))
    || empty(config('database.connections.epindo_master.database'))
    || empty(config('database.connections.epindo_master.username'))) {
    echo "ERROR: Koneksi epindo_master belum aktif.\n";
    exit(1);
}

$m = DB::connection('epindo_master');
$minDate = (string) config('epindo.sync_start_date', '2026-01-01');
$minYear = (int) date('Y', strtotime($minDate));
$year = max($minYear, (int) now()->year);
$month = (int) now()->month;

$normalizeLine = function (?string $raw): string {
    $u = strtoupper(trim((string) $raw));
    if ($u === '' || str_contains($u, 'PZ5') || str_contains($u, 'PZ6')) return 'PZ6';
    if (str_contains($u, 'PZIR')) return 'PZIR';
    if (str_contains($u, 'PN1') || str_contains($u, 'NIKEL') || str_contains($u, 'NICKEL')) return 'PN1';
    if (str_contains($u, 'PBR') || str_contains($u, 'BARREL')) return 'PBR';
    if (str_contains($u, 'PHC')) return 'PHC';
    if (str_contains($u, 'PEN')) return 'PEN';
    return 'PZ6';
};

$countWorkdays = function (string $from, string $to): int {
    try {
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        if ($start > $end) return 0;
        $days = 0;
        $current = clone $start;
        while ($current <= $end) {
            if ($current->isWeekday()) $days++;
            $current->addDay();
        }
        return max(0, $days - 1);
    } catch (\Throwable) {
        return 0;
    }
};

echo "Syncing Incoming for {$year}-{$month} (since {$minDate})...\n";

$incCreated = 0;
$rows = $m->table('incoming as i')
    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
    ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
    ->whereNull('i.deleted_at')
    ->whereDate('i.tgl_input', '>=', $minDate)
    ->whereYear('i.tgl_input', $year)
    ->whereMonth('i.tgl_input', $month)
    ->orderByDesc('i.id')
    ->limit(500)
    ->get([
        'i.id', 'i.tgl_sj_customer', 'i.tgl_input', 'i.no_sj_customer', 'i.no_po_customer',
        'c.cus_code', 'p.partname', 'p.processline1', 'i.qty_sj', 'i.qty_aktual', 'i.tipe_qty', 'i.jenis_part', 'i.pic',
    ]);

echo "Found {$rows->count()} rows from ERP.\n";

foreach ($rows as $r) {
    $num = 'INC-ERP-'.$r->id;
    if (IncomingReceipt::where('incoming_number', $num)->exists()) continue;
    
    $tglSj = $r->tgl_sj_customer ?: ($r->tgl_input ?: now()->toDateString());
    $tglIn = $r->tgl_input ?: now()->toDateString();
    $delay = $countWorkdays((string) $tglSj, (string) $tglIn);
    $line = $normalizeLine($r->processline1 ?? 'PZ6');
    $qtySj = (float) ($r->qty_sj ?? 0);
    $qtyAkt = $r->qty_aktual !== null ? (float) $r->qty_aktual : null;
    $hasAkt = $qtyAkt !== null && $qtyAkt > 0;

    $rc = IncomingReceipt::create([
        'incoming_number' => $num,
        'no_sj_customer' => substr(trim((string) ($r->no_sj_customer ?: '-')), 0, 100),
        'tgl_sj_customer' => $tglSj,
        'tgl_input' => $tglIn,
        'input_delay_workdays' => $delay,
        'is_late_input' => $delay > 1,
        'no_po_customer' => $r->no_po_customer ? substr(trim((string) $r->no_po_customer), 0, 100) : null,
        'customer' => substr(trim((string) ($r->cus_code ?: 'CUST')), 0, 150),
        'nama_part' => substr(trim((string) ($r->partname ?: 'Part')), 0, 255),
        'standar_line' => $line,
        'qty_sj' => $qtySj,
        'qty_aktual' => $qtyAkt,
        'tipe_qty' => $hasAkt ? 'aktual' : 'sj',
        'jenis_part' => $r->jenis_part ? substr(trim((string) $r->jenis_part), 0, 50) : 'Regular',
        'perlu_buffing' => false,
        'status' => 'verified',
        'pic_input' => $r->pic ? substr(trim((string) $r->pic), 0, 100) : 'ERP Sync',
    ]);
    $incCreated++;
}

echo "Incoming Receipts created: {$incCreated}\n";

// Sync Check Cards (inspeksi_incoming_subcon)
echo "\nSyncing Check Cards...\n";
$cardCreated = 0;
$cardRows = $m->table('inspeksi_incoming_subcon as ics')
    ->leftJoin('incoming as i', 'i.id', '=', 'ics.id_kedatangan')
    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
    ->leftJoin('part_all as p', 'p.part_id', '=', 'ics.part_id')
    ->whereNull('ics.deleted_at')
    ->whereDate('ics.tgl_sj', '>=', $minDate)
    ->whereYear('ics.tgl_sj', $year)
    ->whereMonth('ics.tgl_sj', $month)
    ->orderByDesc('ics.id')
    ->limit(200)
    ->get([
        'ics.id', 'ics.tgl_sj', 'ics.no_sj', 'ics.id_kedatangan', 'ics.qty_sj', 'ics.jml_ng',
        'ics.jns_ng as ket_ng', 'ics.status_print as status', 'c.cus_code', 'p.partname', 'p.processline1',
    ]);

foreach ($cardRows as $cr) {
    // Find receipt by incoming id (id_kedatangan links to incoming.id)
    $receipt = null;
    if ($cr->id_kedatangan) {
        $receipt = IncomingReceipt::where('incoming_number', 'INC-ERP-'.$cr->id_kedatangan)->first();
    }
    if (! $receipt) {
        // fallback: match by SJ number
        $receipt = IncomingReceipt::where('no_sj_customer', $cr->no_sj)->first();
    }
    if (! $receipt) continue;
    
    $cardNum = 'CARD-ERP-'.$cr->id;
    if (IncomingCheckCard::where('card_number', $cardNum)->exists()) continue;
    
    $cardType = 'OK';
    if (($cr->jml_ng ?? 0) > 0) {
        $cardType = stripos((string)($cr->ket_ng ?? ''), 'material') !== false ? 'NG_MATERIAL' : 'NG';
    }
    
    IncomingCheckCard::create([
        'incoming_receipt_id' => $receipt->id,
        'card_number' => $cardNum,
        'card_type' => $cardType,
        'tgl_cek' => $cr->tgl_sj ?: now()->toDateString(),
        'qty_cek' => (float) ($cr->qty_sj ?? 0),
        'jml_ng' => (int) ($cr->jml_ng ?? 0),
        'ket_ng' => $cr->ket_ng ? substr(trim((string) $cr->ket_ng), 0, 500) : null,
        'line_code' => $normalizeLine($cr->processline1 ?? 'PZ6'),
        'status' => $cr->status ? substr(trim((string) $cr->status), 0, 50) : 'done',
        'pic_cek' => 'ERP Sync',
    ]);
    $cardCreated++;
}

echo "Check Cards created: {$cardCreated}\n";
echo "\n=== DONE ===\n";