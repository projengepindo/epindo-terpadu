<?php

namespace App\Http\Controllers;

use App\Models\ProcurementBudget;
use App\Models\ProcurementBudgetItem;
use App\Models\ProcurementPo;
use App\Models\ProcurementPoItem;
use App\Models\ProcurementPp;
use App\Models\ProcurementPpItem;
use App\Models\ProcurementReceipt;
use App\Models\ProcurementStock;
use App\Models\ProcurementStockMovement;
use App\Models\ProcurementSupplier;
use App\Services\AuditLogger;
use App\Support\MasterReplica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProcurementController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'budget');
        if (! in_array($tab, ['budget', 'pp', 'po', 'receiving', 'stock', 'erp-ref'], true)) {
            $tab = 'budget';
        }

        $deptFilter = trim((string) $request->query('departemen', ''));
        $search = trim((string) $request->query('q', ''));
        $erpYear = (int) $request->query('erp_year', 2026);
        $erpMonth = (int) $request->query('erp_month', 12);

        $budgets = ProcurementBudget::with('items')
            ->when($deptFilter !== '', fn ($q) => $q->where('departemen', $deptFilter))
            ->latest('periode_tahun')
            ->latest('periode_bulan')
            ->latest('id')
            ->get();

        $approvedBudgets = ProcurementBudget::with('items')
            ->where('status', 'approved')
            ->orderByDesc('id')
            ->get();

        $pps = ProcurementPp::with(['items.budgetItem', 'budget'])
            ->when($deptFilter !== '', fn ($q) => $q->where('departemen', $deptFilter))
            ->latest('tanggal_pp')
            ->latest('id')
            ->get();

        // Item PP yang masih punya sisa qty belum dibuatkan PO (untuk form Split/Merge PO)
        $openPpItems = ProcurementPpItem::with('pp')
            ->whereRaw('qty_pp > qty_po')
            ->orderBy('tanggal_pemakaian')
            ->get();

        $pos = ProcurementPo::with(['items.ppItem.pp', 'supplier', 'receipts'])
            ->latest('tanggal_po')
            ->latest('id')
            ->get();

        $openPosForWarehouse = ProcurementPo::with('items')
            ->whereIn('status', ['issued', 'partial_received'])
            ->orderBy('tanggal_kedatangan')
            ->get();

        $receipts = ProcurementReceipt::with(['po', 'items'])
            ->latest('tanggal_terima_gudang')
            ->latest('id')
            ->get();

        $stocks = ProcurementStock::with(['movements' => fn ($q) => $q->latest('tanggal')->latest('id')->limit(5)])
            ->when($deptFilter !== '', fn ($q) => $q->where('departemen', $deptFilter))
            ->when($search !== '', fn ($q) => $q->where('nama_barang', 'like', "%{$search}%"))
            ->orderBy('nama_barang')
            ->get();

        $stockMovements = ProcurementStockMovement::with('stock')
            ->latest('tanggal')
            ->latest('id')
            ->limit(40)
            ->get();

        $suppliers = ProcurementSupplier::where('is_active', true)->orderBy('name')->get();

        // KPI Summary
        $kpiBudgetTotal = $budgets->count();
        $kpiBudgetPending = $budgets->whereIn('status', ['draft', 'signed_maker', 'signed_divhead'])->count();
        $kpiPpOpen = $pps->whereIn('status', ['open', 'partial_po'])->count();
        $kpiPoOpen = $pos->whereIn('status', ['issued', 'partial_received'])->count();
        $kpiWaitingUser = $receipts->where('status', 'waiting_user_check')->count();
        $kpiStockCount = $stocks->count();

        // ERP reference
        $erpDepts = collect();
        $erpBudgets = collect();
        $erpCatalog = collect();

        try {
            $m = MasterReplica::connection();
            $erpDepts = $m->table('departemen_purch')->whereNull('deleted_at')->orderBy('departemen')->pluck('departemen');

            if ($tab === 'erp-ref') {
                $erpBudgets = $m->table('item_budget_purch as ib')
                    ->join('budget_purch as bp', 'bp.id', '=', 'ib.id_budget_purch')
                    ->whereNull('ib.deleted_at')
                    ->whereNull('bp.deleted_at')
                    ->where('bp.tahun', $erpYear)
                    ->where('bp.bulan', $erpMonth)
                    ->when($deptFilter !== '', fn ($q) => $q->where('bp.departemen', $deptFilter))
                    ->orderByDesc('bp.tgl_input')
                    ->limit(80)
                    ->get([
                        'bp.tgl_input', 'bp.departemen', 'bp.keterangan as jenis_budget', 'bp.status as header_status',
                        'ib.item', 'ib.merk', 'ib.satuan', 'ib.qty_acc', 'ib.qty_blm_pp', 'ib.total_harga_acc',
                    ]);

                $erpCatalog = $m->table('harga_purch')
                    ->whereNull('deleted_at')
                    ->when($search !== '', fn ($q) => $q->where('item', 'like', "%{$search}%"))
                    ->orderByDesc('id')
                    ->limit(60)
                    ->get(['id', 'item', 'merk', 'model', 'ukuran', 'satuan', 'harga']);
            }
        } catch (\Throwable) {
        }

        $departments = collect(['Produksi Plating', 'Maintenance', 'QA / QC', 'Engineering & WWTP', 'PPIC', 'GA', 'HRD', 'IT', 'Warehouse'])
            ->merge($erpDepts)
            ->merge($budgets->pluck('departemen'))
            ->filter()->unique()->sort()->values();

        // Default periode bulan depan untuk form Budget (aturan: sebelum bulan berjalan)
        $nextMonthDate = now()->addMonth();
        $defaultBudgetMonth = (int) $nextMonthDate->month;
        $defaultBudgetYear = (int) $nextMonthDate->year;

        // Analisa & Saran Workflow
        $analysis = [];
        if ($kpiBudgetPending > 0) {
            $analysis[] = "Ada {$kpiBudgetPending} Budget departemen yang menunggu TTD berjenjang (Pembuat → Kepala Divisi → Direksi) sebelum PP dapat dibuat.";
        }
        if ($openPpItems->count() > 0) {
            $analysis[] = "Terdapat {$openPpItems->count()} item PP siap diproses Purchasing menjadi PO (bisa dibagi ke banyak supplier atau digabung ke 1 PO).";
        }
        if ($kpiWaitingUser > 0) {
            $analysis[] = "Ada {$kpiWaitingUser} penerimaan barang dari Gudang yang menunggu pemeriksaan & konfirmasi User pembuat PP agar masuk menjadi Stok.";
        }
        if (empty($analysis)) {
            $analysis[] = 'Alur pengadaan Non-Chemical (Budget → PP → PO → Gudang → User → Stok) berjalan normal.';
        }

        return view('procurement.index', compact(
            'tab', 'deptFilter', 'search', 'erpYear', 'erpMonth',
            'budgets', 'approvedBudgets', 'pps', 'openPpItems', 'pos',
            'openPosForWarehouse', 'receipts', 'stocks', 'stockMovements', 'suppliers',
            'kpiBudgetTotal', 'kpiBudgetPending', 'kpiPpOpen', 'kpiPoOpen', 'kpiWaitingUser', 'kpiStockCount',
            'erpBudgets', 'erpCatalog', 'departments',
            'defaultBudgetMonth', 'defaultBudgetYear', 'analysis'
        ));
    }

    /** 1. Buat Tabel Budget Departemen (wajib sebelum bulan berjalan) */
    public function storeBudget(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'departemen' => ['required', 'string', 'max:80'],
            'periode_bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'periode_tahun' => ['required', 'integer', 'min:2024', 'max:2035'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.spesifikasi' => ['nullable', 'string', 'max:255'],
            'items.*.satuan' => ['required', 'string', 'max:30'],
            'items.*.qty_budget' => ['required', 'numeric', 'min:0.01'],
            'items.*.harga_estimasi' => ['nullable', 'numeric', 'min:0'],
        ]);

        $curYear = (int) now()->year;
        $curMonth = (int) now()->month;
        $pYear = (int) $validated['periode_tahun'];
        $pMonth = (int) $validated['periode_bulan'];

        if ($pYear < $curYear || ($pYear === $curYear && $pMonth <= $curMonth)) {
            return back()->withInput()->with('error', "Budget harus dibuat sebelum bulan berjalan (periode {$pMonth}/{$pYear} sudah berjalan/lewat; minimal bulan ".now()->addMonth()->format('m/Y').').');
        }

        $budget = DB::transaction(function () use ($validated, $pYear, $pMonth, $request) {
            $prefix = 'BDG-'.substr((string) $pYear, 2).str_pad((string) $pMonth, 2, '0', STR_PAD_LEFT).'-';
            $seq = ProcurementBudget::where('budget_number', 'like', $prefix.'%')->count() + 1;

            $total = 0.0;
            $rows = [];
            foreach ($validated['items'] as $it) {
                $qty = (float) $it['qty_budget'];
                $harga = (float) ($it['harga_estimasi'] ?? 0);
                $sub = round($qty * $harga, 2);
                $total += $sub;
                $rows[] = [
                    'nama_barang' => $it['nama_barang'],
                    'spesifikasi' => $it['spesifikasi'] ?? null,
                    'satuan' => $it['satuan'],
                    'qty_budget' => $qty,
                    'harga_estimasi' => $harga,
                    'subtotal' => $sub,
                ];
            }

            $user = $request->user();
            $budget = ProcurementBudget::create([
                'budget_number' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'departemen' => $validated['departemen'],
                'periode_bulan' => $pMonth,
                'periode_tahun' => $pYear,
                'status' => 'signed_maker', // langsung TTD pembuat saat diajukan
                'total_budget' => round($total, 2),
                'created_by' => $user?->id,
                'maker_name' => $user?->name ?? 'Pembuat Budget',
                'maker_signed_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($rows as $r) {
                $budget->items()->create($r);
            }

            AuditLogger::log('create', $budget, "Buat Budget {$budget->budget_number} ({$budget->departemen})");

            return $budget;
        });

        return redirect()->route('procurement.index', ['tab' => 'budget'])
            ->with('success', "Budget {$budget->budget_number} dibuat & ditandatangani Pembuat. Menunggu TTD Kepala Divisi → Direksi.");
    }

    /** TTD Berjenjang Budget: Pembuat -> Kepala Divisi -> Direksi */
    public function signBudget(Request $request, ProcurementBudget $budget): RedirectResponse
    {
        $validated = $request->validate([
            'stage' => ['required', 'in:maker,divhead,director,reject'],
        ]);

        $user = $request->user();
        $stage = $validated['stage'];

        if ($stage === 'reject') {
            $budget->update(['status' => 'rejected']);

            return back()->with('success', "Budget {$budget->budget_number} ditolak.");
        }

        if ($stage === 'maker' && $budget->status === 'draft') {
            $budget->update([
                'status' => 'signed_maker',
                'maker_name' => $user?->name ?? 'Pembuat Budget',
                'maker_signed_at' => now(),
            ]);
        } elseif ($stage === 'divhead' && $budget->status === 'signed_maker') {
            $budget->update([
                'status' => 'signed_divhead',
                'divhead_by' => $user?->id,
                'divhead_name' => $user?->name ?? 'Kepala Divisi',
                'divhead_signed_at' => now(),
            ]);
        } elseif ($stage === 'director' && $budget->status === 'signed_divhead') {
            $budget->update([
                'status' => 'approved',
                'director_by' => $user?->id,
                'director_name' => $user?->name ?? 'Direksi',
                'director_signed_at' => now(),
            ]);
        } else {
            return back()->with('error', 'Urutan tanda tangan berjenjang harus: Pembuat → Kepala Divisi → Direksi.');
        }

        AuditLogger::log('update', $budget, "TTD Budget {$budget->budget_number} tahap {$stage}");

        return back()->with('success', "Tanda tangan {$stage} pada {$budget->budget_number} berhasil.");
    }

    /** 2. Buat Permintaan Pembelian (PP) dari Budget yang Sudah Approved */
    public function storePp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'procurement_budget_id' => ['required', 'integer', 'exists:procurement_budgets,id'],
            'tanggal_pemakaian' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.budget_item_id' => ['required', 'integer', 'exists:procurement_budget_items,id'],
            'items.*.qty_pp' => ['nullable', 'numeric', 'min:0'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $budget = ProcurementBudget::findOrFail($validated['procurement_budget_id']);
        if ($budget->status !== 'approved') {
            return back()->with('error', 'PP hanya dapat dibuat setelah Budget ditandatangani lengkap hingga Direksi (Approved).');
        }

        $pp = DB::transaction(function () use ($validated, $budget, $request) {
            $prefix = 'PP-'.now()->format('ym').'-';
            $seq = ProcurementPp::where('pp_number', 'like', $prefix.'%')->count() + 1;
            $user = $request->user();

            $pp = ProcurementPp::create([
                'pp_number' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'procurement_budget_id' => $budget->id,
                'departemen' => $budget->departemen,
                'tanggal_pp' => now()->toDateString(),
                'tanggal_pemakaian' => $validated['tanggal_pemakaian'],
                'status' => 'open',
                'created_by' => $user?->id,
                'requester_name' => $user?->name ?? 'User',
                'notes' => $validated['notes'] ?? null,
            ]);

            $createdItems = 0;
            foreach ($validated['items'] as $row) {
                $qtyPp = (float) ($row['qty_pp'] ?? 0);
                if ($qtyPp <= 0) {
                    continue;
                }
                $bItem = ProcurementBudgetItem::lockForUpdate()->findOrFail($row['budget_item_id']);
                $rem = $bItem->remainingQty();
                if ($qtyPp > $rem) {
                    throw new \RuntimeException("Qty PP {$bItem->nama_barang} ({$qtyPp}) melebihi sisa budget ({$rem}).");
                }

                $bItem->update(['qty_used_pp' => round((float) $bItem->qty_used_pp + $qtyPp, 2)]);

                $pp->items()->create([
                    'procurement_budget_item_id' => $bItem->id,
                    'nama_barang' => $bItem->nama_barang,
                    'spesifikasi' => $bItem->spesifikasi,
                    'satuan' => $bItem->satuan,
                    'qty_pp' => $qtyPp,
                    'qty_po' => 0,
                    'harga_estimasi' => $bItem->harga_estimasi,
                    'tanggal_pemakaian' => $validated['tanggal_pemakaian'],
                    'keterangan' => $row['keterangan'] ?? null,
                ]);
                $createdItems++;
            }

            if ($createdItems === 0) {
                throw new \RuntimeException('Minimal 1 item PP harus memiliki Qty > 0.');
            }

            AuditLogger::log('create', $pp, "Buat PP {$pp->pp_number} dari Budget {$budget->budget_number}");

            return $pp;
        });

        return redirect()->route('procurement.index', ['tab' => 'pp'])
            ->with('success', "Permintaan Pembelian {$pp->pp_number} (Tgl Pakai: {$pp->tanggal_pemakaian->format('d/m/Y')}) diteruskan ke Purchasing.");
    }

    /** 3-4. Terbitkan PO oleh Purchasing (mendukung Split 1 PP ke banyak Supplier & Merge banyak PP ke 1 PO) */
    public function storePo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'integer', 'exists:procurement_suppliers,id'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'tanggal_po' => ['required', 'date'],
            'tanggal_kedatangan' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.selected' => ['nullable'],
            'items.*.pp_item_id' => ['required', 'integer', 'exists:procurement_pp_items,id'],
            'items.*.qty_po' => ['nullable', 'numeric', 'min:0'],
            'items.*.spesifikasi' => ['nullable', 'string', 'max:255'],
            'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0'],
        ]);

        $supplierName = trim((string) ($validated['supplier_name'] ?? ''));
        if (! empty($validated['supplier_id'])) {
            $supplierName = ProcurementSupplier::find($validated['supplier_id'])?->name ?? $supplierName;
        }
        if ($supplierName === '') {
            return back()->with('error', 'Pilih Supplier atau isi nama Supplier.');
        }

        $po = DB::transaction(function () use ($validated, $supplierName, $request) {
            $prefix = 'PO-'.date('ym', strtotime($validated['tanggal_po'])).'-';
            $seq = ProcurementPo::where('po_number', 'like', $prefix.'%')->count() + 1;

            $po = ProcurementPo::create([
                'po_number' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'supplier_id' => $validated['supplier_id'] ?? null,
                'supplier_name' => $supplierName,
                'tanggal_po' => $validated['tanggal_po'],
                'tanggal_kedatangan' => $validated['tanggal_kedatangan'],
                'status' => 'issued',
                'total_po' => 0,
                'created_by' => $request->user()?->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            $totalPo = 0.0;
            $touchedPpIds = [];
            $count = 0;

            foreach ($validated['items'] as $row) {
                if (empty($row['selected'])) {
                    continue;
                }
                $qtyPo = (float) ($row['qty_po'] ?? 0);
                if ($qtyPo <= 0) {
                    continue;
                }

                $ppItem = ProcurementPpItem::lockForUpdate()->findOrFail($row['pp_item_id']);
                $rem = $ppItem->remainingToPo();
                if ($qtyPo > $rem) {
                    throw new \RuntimeException("Qty PO {$ppItem->nama_barang} ({$qtyPo}) melebihi sisa PP ({$rem}).");
                }

                $harga = (float) ($row['harga_satuan'] ?? $ppItem->harga_estimasi);
                $sub = round($qtyPo * $harga, 2);
                $totalPo += $sub;

                $po->items()->create([
                    'procurement_pp_item_id' => $ppItem->id,
                    'nama_barang' => $ppItem->nama_barang,
                    'spesifikasi' => trim((string) ($row['spesifikasi'] ?? '')) ?: $ppItem->spesifikasi,
                    'satuan' => $ppItem->satuan,
                    'qty_po' => $qtyPo,
                    'harga_satuan' => $harga,
                    'subtotal' => $sub,
                    'tanggal_kedatangan' => $validated['tanggal_kedatangan'],
                ]);

                $ppItem->update(['qty_po' => round((float) $ppItem->qty_po + $qtyPo, 2)]);
                $touchedPpIds[$ppItem->procurement_pp_id] = true;
                $count++;
            }

            if ($count === 0) {
                throw new \RuntimeException('Centang minimal 1 item PP dengan Qty PO > 0.');
            }

            $po->update(['total_po' => round($totalPo, 2)]);

            foreach (array_keys($touchedPpIds) as $ppId) {
                $pp = ProcurementPp::with('items')->find($ppId);
                if ($pp) {
                    $allDone = $pp->items->every(fn ($i) => $i->remainingToPo() <= 0);
                    $pp->update(['status' => $allDone ? 'full_po' : 'partial_po']);
                }
            }

            AuditLogger::log('create', $po, "Terbitkan PO {$po->po_number} ke {$supplierName}");

            return $po;
        });

        return redirect()->route('procurement.index', ['tab' => 'po'])
            ->with('success', "PO {$po->po_number} berhasil diterbitkan ke {$po->supplier_name} (ETA: {$po->tanggal_kedatangan->format('d/m/Y')}).");
    }

    /** 5. Input Kedatangan Barang oleh Gudang Penerimaan */
    public function storeReceipt(Request $request, ProcurementPo $po): RedirectResponse
    {
        $validated = $request->validate([
            'no_sj_supplier' => ['nullable', 'string', 'max:100'],
            'tanggal_terima_gudang' => ['required', 'date'],
            'catatan_gudang' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.po_item_id' => ['required', 'integer', 'exists:procurement_po_items,id'],
            'items.*.qty_diterima' => ['nullable', 'numeric', 'min:0'],
        ]);

        $receipt = DB::transaction(function () use ($validated, $po, $request) {
            $prefix = 'GRN-'.now()->format('ym').'-';
            $seq = ProcurementReceipt::where('receipt_number', 'like', $prefix.'%')->count() + 1;
            $user = $request->user();

            $receipt = ProcurementReceipt::create([
                'receipt_number' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
                'procurement_po_id' => $po->id,
                'no_sj_supplier' => $validated['no_sj_supplier'] ?? null,
                'tanggal_terima_gudang' => $validated['tanggal_terima_gudang'],
                'status' => 'waiting_user_check',
                'warehouse_by' => $user?->id,
                'warehouse_pic' => $user?->name ?? 'Gudang Penerimaan',
                'catatan_gudang' => $validated['catatan_gudang'] ?? null,
            ]);

            $cnt = 0;
            foreach ($validated['items'] as $row) {
                $qtyIn = (float) ($row['qty_diterima'] ?? 0);
                if ($qtyIn <= 0) {
                    continue;
                }
                $poItem = ProcurementPoItem::lockForUpdate()->findOrFail($row['po_item_id']);
                $rem = $poItem->remainingToReceive();
                if ($qtyIn > $rem) {
                    throw new \RuntimeException("Qty terima {$poItem->nama_barang} ({$qtyIn}) melebihi sisa PO ({$rem}).");
                }

                $poItem->update(['qty_received_warehouse' => round((float) $poItem->qty_received_warehouse + $qtyIn, 2)]);
                $receipt->items()->create([
                    'procurement_po_item_id' => $poItem->id,
                    'nama_barang' => $poItem->nama_barang,
                    'spesifikasi' => $poItem->spesifikasi,
                    'satuan' => $poItem->satuan,
                    'qty_diterima' => $qtyIn,
                    'hasil_cek_user' => 'pending',
                ]);
                $cnt++;
            }

            if ($cnt === 0) {
                throw new \RuntimeException('Minimal 1 item harus memiliki Qty Diterima > 0.');
            }

            $po->load('items');
            $allReceived = $po->items->every(fn ($i) => $i->remainingToReceive() <= 0);
            $po->update(['status' => $allReceived ? 'received_warehouse' : 'partial_received']);

            AuditLogger::log('create', $receipt, "Gudang terima barang {$receipt->receipt_number} untuk PO {$po->po_number}");

            return $receipt;
        });

        return redirect()->route('procurement.index', ['tab' => 'receiving'])
            ->with('success', "Kedatangan barang {$receipt->receipt_number} dicatat oleh Gudang. Menunggu pemeriksaan User pembuat PP.");
    }

    /** 6. Pemeriksaan & Serah Terima oleh User Pembuat PP -> Masuk Jadi Stok Barang */
    public function userCheckReceipt(Request $request, ProcurementReceipt $receipt): RedirectResponse
    {
        if ($receipt->status !== 'waiting_user_check') {
            return back()->with('error', 'Penerimaan ini sudah diperiksa sebelumnya.');
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'catatan_user' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($receipt, $validated, $user) {
            $receipt->load(['items.poItem.ppItem.pp', 'po']);

            if ($validated['decision'] === 'accept') {
                foreach ($receipt->items as $rItem) {
                    $rItem->update(['hasil_cek_user' => 'sesuai']);
                    $poItem = $rItem->poItem;
                    $poItem->update(['qty_accepted_user' => round((float) $poItem->qty_accepted_user + (float) $rItem->qty_diterima, 2)]);

                    // Masuk menjadi Stok Barang Non-Chemical!
                    $dept = $poItem->ppItem?->pp?->departemen ?? 'Umum';
                    $stock = ProcurementStock::where('nama_barang', $rItem->nama_barang)
                        ->where('departemen', $dept)
                        ->lockForUpdate()
                        ->first();

                    if (! $stock) {
                        $seq = ProcurementStock::count() + 1;
                        $stock = ProcurementStock::create([
                            'kode_barang' => 'STK-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                            'nama_barang' => $rItem->nama_barang,
                            'spesifikasi' => $rItem->spesifikasi,
                            'departemen' => $dept,
                            'satuan' => $rItem->satuan,
                            'stok_aktual' => 0,
                            'qty_min' => 1,
                            'harga_terakhir' => $poItem->harga_satuan,
                        ]);
                    }

                    $before = (float) $stock->stok_aktual;
                    $qty = (float) $rItem->qty_diterima;
                    $after = round($before + $qty, 2);
                    $stock->update([
                        'stok_aktual' => $after,
                        'harga_terakhir' => $poItem->harga_satuan ?: $stock->harga_terakhir,
                    ]);

                    ProcurementStockMovement::create([
                        'procurement_stock_id' => $stock->id,
                        'type' => 'in',
                        'qty' => $qty,
                        'stok_sebelum' => $before,
                        'stok_sesudah' => $after,
                        'tanggal' => now()->toDateString(),
                        'reference_no' => $receipt->receipt_number.' / '.$receipt->po?->po_number,
                        'pemakai' => $user?->name ?? 'User PP',
                        'keterangan' => 'Barang sesuai PP diterima user & masuk stok',
                        'created_by' => $user?->id,
                    ]);
                }

                $receipt->update([
                    'status' => 'accepted_by_user',
                    'user_checked_by' => $user?->id,
                    'user_checker_name' => $user?->name ?? 'User Pembuat PP',
                    'user_checked_at' => now(),
                    'catatan_user' => $validated['catatan_user'] ?? 'Barang sesuai PP',
                ]);

                $po = $receipt->po;
                $po->load('items');
                if ($po->items->every(fn ($i) => (float) $i->qty_accepted_user >= (float) $i->qty_po)) {
                    $po->update(['status' => 'completed']);
                }
            } else {
                foreach ($receipt->items as $rItem) {
                    $rItem->update(['hasil_cek_user' => 'tidak_sesuai']);
                    $poItem = $rItem->poItem;
                    $poItem->update([
                        'qty_received_warehouse' => max(0.0, round((float) $poItem->qty_received_warehouse - (float) $rItem->qty_diterima, 2)),
                    ]);
                }
                $receipt->update([
                    'status' => 'rejected_by_user',
                    'user_checked_by' => $user?->id,
                    'user_checker_name' => $user?->name ?? 'User Pembuat PP',
                    'user_checked_at' => now(),
                    'catatan_user' => $validated['catatan_user'] ?? 'Tidak sesuai PP',
                ]);
                $receipt->po->update(['status' => 'issued']);
            }
        });

        $msg = $validated['decision'] === 'accept'
            ? "Barang pada {$receipt->receipt_number} dinyatakan SESUAI oleh User dan otomatis masuk ke Stok Barang."
            : "Barang pada {$receipt->receipt_number} DITOLAK oleh User karena tidak sesuai PP.";

        return redirect()->route('procurement.index', ['tab' => $validated['decision'] === 'accept' ? 'stock' : 'receiving'])
            ->with('success', $msg);
    }

    /** 7. Pemakaian Barang (Stok berkurang setelah digunakan) */
    public function storeStockUsage(Request $request, ProcurementStock $stock): RedirectResponse
    {
        $validated = $request->validate([
            'qty' => ['required', 'numeric', 'min:0.01'],
            'tanggal' => ['required', 'date'],
            'pemakai' => ['nullable', 'string', 'max:120'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($stock, $validated, $request) {
            $locked = ProcurementStock::lockForUpdate()->findOrFail($stock->id);
            $before = (float) $locked->stok_aktual;
            $qty = (float) $validated['qty'];
            if ($qty > $before) {
                throw new \RuntimeException("Qty pemakaian ({$qty}) melebihi stok tersedia ({$before}).");
            }
            $after = round($before - $qty, 2);
            $locked->update(['stok_aktual' => $after]);

            ProcurementStockMovement::create([
                'procurement_stock_id' => $locked->id,
                'type' => 'out',
                'qty' => $qty,
                'stok_sebelum' => $before,
                'stok_sesudah' => $after,
                'tanggal' => $validated['tanggal'],
                'reference_no' => 'PAKAI-'.now()->format('ymd'),
                'pemakai' => $validated['pemakai'] ?? $request->user()?->name,
                'keterangan' => $validated['keterangan'] ?? 'Pemakaian operasional',
                'created_by' => $request->user()?->id,
            ]);
        });

        return redirect()->route('procurement.index', ['tab' => 'stock'])
            ->with('success', "Pemakaian {$stock->nama_barang} dicatat; stok berkurang menjadi {$stock->fresh()->stok_aktual} {$stock->satuan}.");
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:procurement_suppliers,code'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:80'],
            'pic_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:60'],
        ]);

        $sup = ProcurementSupplier::create($validated);

        return redirect()->route('procurement.index', ['tab' => 'erp-ref'])
            ->with('success', "Supplier {$sup->name} ditambahkan.");
    }
}
