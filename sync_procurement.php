<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\ProcurementSupplier;
use App\Models\ProcurementStock;
use App\Models\ProcurementBudget;
use App\Models\ProcurementBudgetItem;
use App\Models\ProcurementPp;
use App\Models\ProcurementPo;
use App\Models\ProcurementReceipt;

echo "=== SYNC PROCUREMENT FROM ERP ===\n\n";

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
$year = max($minYear, 2026);
$month = 12;

echo "Syncing Procurement for {$year}-{$month}...\n\n";

// 1. Sync Suppliers
echo "[1/4] Syncing Suppliers...\n";
$supCount = 0;
foreach ($m->table('supplier')->get() as $s) {
    $sup = ProcurementSupplier::firstOrCreate(
        ['code' => 'ERP-SUP-'.$s->id],
        [
            'name' => trim((string) $s->nama),
            'category' => 'ERP Existing',
            'phone' => trim((string) ($s->no_hp ?? '')) ?: null,
            'address' => trim((string) ($s->alamat ?? '')) ?: null,
            'is_active' => true,
        ]
    );
    if ($sup->wasRecentlyCreated) $supCount++;
}
echo "  Suppliers created: {$supCount}\n";

// 2. Sync Non-Chemical Stocks
echo "[2/4] Syncing Stocks...\n";
$stkCount = 0;
foreach ($m->table('nonchemical_and_stok')->get() as $nc) {
    $code = 'STK-ERP-'.str_pad((string) $nc->id, 4, '0', STR_PAD_LEFT);
    $stock = ProcurementStock::updateOrCreate(
        ['kode_barang' => $code],
        [
            'nama_barang' => substr(trim((string) $nc->nama_barang), 0, 255),
            'spesifikasi' => 'Stok Min: '.$nc->min_stok.' / Aman: '.$nc->stok_aman.' / Max: '.$nc->max_stok,
            'departemen' => 'Produksi Plating',
            'satuan' => substr(trim((string) ($nc->satuan_harga ?: 'PCS')), 0, 30),
            'stok_aktual' => (float) ($nc->stok ?? 0),
            'qty_min' => (float) ($nc->min_stok ?? 0),
            'harga_terakhir' => (float) ($nc->harga ?? 0),
        ]
    );
    if ($stock->wasRecentlyCreated) $stkCount++;
}
echo "  Stocks created: {$stkCount}\n";

// 3. Sync Budgets & Items
echo "[3/4] Syncing Budgets...\n";
$bdgCount = 0;
$itemCount = 0;
$headers = $m->table('budget_purch')
    ->whereNull('deleted_at')
    ->where('tahun', $year)
    ->where('bulan', $month)
    ->whereDate('tgl_input', '>=', $minDate)
    ->orderByDesc('id')
    ->get();

foreach ($headers as $bp) {
    $bdgNum = 'BDG-ERP-'.$bp->id;
    $items = $m->table('item_budget_purch')
        ->whereNull('deleted_at')
        ->where('id_budget_purch', $bp->id)
        ->get();

    if ($items->isEmpty()) continue;

    $stRaw = strtolower((string) ($bp->status ?? ''));
    $isApproved = str_contains($stRaw, 'approve');
    
    $budget = ProcurementBudget::firstOrCreate(
        ['budget_number' => $bdgNum],
        [
            'departemen' => substr(trim((string) ($bp->departemen ?: 'Umum')), 0, 80),
            'periode_bulan' => (int) $bp->bulan,
            'periode_tahun' => (int) $bp->tahun,
            'status' => $isApproved ? 'approved' : 'signed_maker',
            'total_budget' => round((float) $items->sum(fn ($i) => (float) ($i->total_harga_acc ?: $i->total_harga ?: 0)), 2),
            'maker_name' => 'ERP Existing',
            'maker_signed_at' => $bp->tgl_input ?: now(),
            'divhead_name' => $isApproved ? 'Manager / Kadiv' : null,
            'divhead_signed_at' => $isApproved ? ($bp->tgl_input ?: now()) : null,
            'director_name' => $isApproved ? 'Direksi' : null,
            'director_signed_at' => $isApproved ? ($bp->tgl_input ?: now()) : null,
            'notes' => 'Sinkron epindo_master.budget_purch #'.$bp->id.' ('.$bp->keterangan.')',
        ]
    );
    
    if ($budget->wasRecentlyCreated) $bdgCount++;

    foreach ($items as $bi) {
        $bItem = ProcurementBudgetItem::firstOrCreate(
            ['procurement_budget_id' => $budget->id, 'kode_barang' => 'BI-ERP-'.$bi->id],
            [
                'nama_barang' => substr(trim((string) ($bi->item ?? $bi->nama_barang ?? 'Barang ERP #'.$bi->id)), 0, 255),
                'spesifikasi' => $bi->keterangan ? substr(trim((string) $bi->keterangan), 0, 500) : null,
                'qty_budget' => (float) ($bi->qty ?? 0),
                'satuan' => substr(trim((string) ($bi->satuan ?? 'PCS')), 0, 30),
                'harga_estimasi' => (float) ($bi->harga ?? 0),
                'subtotal' => (float) ($bi->total_harga ?? 0),
                'keterangan' => $bi->keterangan ? substr(trim((string) $bi->keterangan), 0, 500) : null,
            ]
        );
        if ($bItem->wasRecentlyCreated) $itemCount++;
    }
}
echo "  Budgets created: {$bdgCount}\n";
echo "  Budget Items created: {$itemCount}\n";

// 4. Sync PP (Purchase Plans) - optional, from budget items
echo "[4/4] Syncing PPs (from budget items)...\n";
$ppCount = 0;
$budgets = ProcurementBudget::where('status', 'approved')->get();
foreach ($budgets as $budget) {
    $items = $budget->items;
    foreach ($items as $bi) {
        if ($bi->qty <= 0) continue;
        $pp = ProcurementPp::firstOrCreate(
            ['pp_number' => 'PP-ERP-'.$bi->id],
            [
                'procurement_budget_id' => $budget->id,
                'procurement_budget_item_id' => $bi->id,
                'tgl_pp' => now()->toDateString(),
                'qty_diminta' => $bi->qty,
                'satuan' => $bi->satuan,
                'harga_estimasi' => $bi->harga_satuan,
                'total_estimasi' => $bi->total_harga,
                'status' => 'draft',
                'catatan' => 'Auto-generated from ERP budget item',
            ]
        );
        if ($pp->wasRecentlyCreated) $ppCount++;
    }
}
echo "  PPs created: {$ppCount}\n";

echo "\n=== DONE ===\n";