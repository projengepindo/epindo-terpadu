<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Models\MarketingRegularPart;

echo "=== SYNC MARKETING/CSO FROM ERP ===\n\n";

if (! (bool) env('EPINDO_MASTER_ENABLED', true)
    || empty(config('database.connections.epindo_master.host'))
    || empty(config('database.connections.epindo_master.database'))
    || empty(config('database.connections.epindo_master.username'))) {
    echo "ERROR: Koneksi epindo_master belum aktif.\n";
    exit(1);
}

$m = DB::connection('epindo_master');
$minDate = (string) config('epindo.sync_start_date', '2026-01-01');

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

echo "Syncing Marketing for date >= {$minDate}...\n\n";

// 1. Sync Trial Parts (print_incoming_trial)
echo "[1/2] Syncing Trial Parts (New Parts)...\n";
$npCreated = 0;
$trialRows = $m->table('print_incoming_trial as pt')
    ->leftJoin('incoming as i', 'i.id', '=', 'pt.id_incoming')
    ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
    ->whereDate('pt.tgl_print', '>=', $minDate)
    ->orderByDesc('pt.id')
    ->limit(200)
    ->get([
        'pt.id', 'pt.tgl_print', 'pt.lot', 'p.partname', 'p.color1',
        'p.mikron', 'p.wide', 'p.processline1', 'c.cus_code', 'c.cus_name',
    ]);

foreach ($trialRows as $tr) {
    $code = 'NP-ERP-'.$tr->id;
    if (MarketingNewPart::where('code', $code)->exists()) continue;
    
    $np = MarketingNewPart::create([
        'code' => $code,
        'customer_code' => $tr->cus_code ? substr(trim((string) $tr->cus_code), 0, 40) : null,
        'customer_name' => substr(trim((string) ($tr->cus_name ?: $tr->cus_code ?: 'Customer ERP')), 0, 150),
        'part_name' => substr(trim((string) ($tr->partname ?: 'Part Trial #'.$tr->id)), 0, 255),
        'warna' => $tr->color1 ? substr(trim((string) $tr->color1), 0, 60) : null,
        'mikron' => max(0.1, (float) ($tr->mikron ?? 8)),
        'luas_dm2' => max(0, (float) ($tr->wide ?? 0)),
        'standar_line' => $normalizeLine($tr->processline1 ?? 'PZ6'),
        'tgl_terima_gambar' => $tr->tgl_print ?: now()->toDateString(),
        'hasil_trial_engineering' => 'pending',
        'tgl_trial' => $tr->tgl_print ?: now()->toDateString(),
        'stage' => 'engineering_trial',
    ]);
    MarketingNewPartLog::create([
        'marketing_new_part_id' => $np->id,
        'stage' => 'engineering_trial',
        'pic_name' => 'ERP Sync',
        'notes' => 'Sinkron dari epindo_master.print_incoming_trial #'.$tr->id,
    ]);
    $npCreated++;
}
echo "  New Parts created: {$npCreated}\n";

// 2. Sync Regular Parts (part_all active)
echo "[2/2] Syncing Regular Parts...\n";
$regCreated = 0;
$partRows = $m->table('part_all as p')
    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
    ->where(function ($q) {
        $q->whereNull('p.partstatus')->orWhere('p.partstatus', '!=', 'Discontinue');
    })
    ->orderByDesc('p.part_id')
    ->limit(500)
    ->get([
        'p.part_id', 'p.partname', 'p.color1', 'p.mikron', 'p.wide',
        'p.processline1', 'p.pricetotal', 'c.cus_code', 'c.cus_name',
    ]);

foreach ($partRows as $pr) {
    $pCode = 'REG-ERP-'.$pr->part_id;
    $reg = MarketingRegularPart::firstOrCreate(
        ['part_code' => $pCode],
        [
            'customer_code' => $pr->cus_code ? substr(trim((string) $pr->cus_code), 0, 40) : null,
            'customer_name' => substr(trim((string) ($pr->cus_name ?: $pr->cus_code ?: 'Customer ERP')), 0, 150),
            'part_name' => substr(trim((string) ($pr->partname ?: 'Part #'.$pr->part_id)), 0, 255),
            'warna' => $pr->color1 ? substr(trim((string) $pr->color1), 0, 60) : null,
            'mikron' => max(0.1, (float) ($pr->mikron ?? 8)),
            'luas_dm2' => max(0, (float) ($pr->wide ?? 0)),
            'standar_line' => $normalizeLine($pr->processline1 ?? 'PZ6'),
            'harga_jual' => (float) ($pr->pricetotal ?? 0),
            'status' => 'active',
        ]
    );
    if ($reg->wasRecentlyCreated) $regCreated++;
}
echo "  Regular Parts created: {$regCreated}\n";

echo "\n=== DONE ===\n";