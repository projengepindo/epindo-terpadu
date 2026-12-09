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

        // ERP Master reference
        $erpMasterEnabled = $this->isErpMasterEnabled();
        $erpDepts = collect();
        $erpBudgets = collect();
        $erpCatalog = collect();

        if ($erpMasterEnabled) {
            try {
                $m = DB::connection('epindo_master');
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
            'erpMasterEnabled', 'erpBudgets', 'erpCatalog', 'departments',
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

    public function syncFromErp(Request $request): RedirectResponse
    {
        if (! $this->isErpMasterEnabled()) {
            return back()->with('error', 'Koneksi epindo_master belum aktif.');
        }

        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $minYear = (int) date('Y', strtotime($minDate));
        $year = max($minYear, (int) $request->input('erp_year', 2026));
        $month = (int) $request->input('erp_month', 12);
        $m = DB::connection('epindo_master');

        // 1. Sync Suppliers (epindo_master.supplier)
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
            if ($sup->wasRecentlyCreated) {
                $supCount++;
            }
        }

        // 2. Sync Non-Chemical Stocks (epindo_master.nonchemical_and_stok)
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
            if ($stock->wasRecentlyCreated) {
                $stkCount++;
            }
        }

        // 3. Sync Budgets (budget_purch + item_budget_purch for selected year/month)
        $bdgCount = 0;
        $budgetItemMap = []; // erp_item_budget_id => ProcurementBudgetItem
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

            if ($items->isEmpty()) {
                continue;
            }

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
            if ($budget->wasRecentlyCreated) {
                $bdgCount++;
                foreach ($items as $it) {
                    $qty = (float) ($it->qty_acc ?: $it->qty ?: 1);
                    $qtyBlm = (float) ($it->qty_blm_pp ?? $qty);
                    $qtyUsed = max(0.0, round($qty - $qtyBlm, 2));
                    $spek = trim(($it->merk ?? '').' '.($it->model ?? '').' '.($it->ukuran ?? ''));
                    $bi = $budget->items()->create([
                        'nama_barang' => substr(trim((string) $it->item), 0, 255),
                        'spesifikasi' => $spek !== '' ? substr($spek, 0, 255) : null,
                        'satuan' => substr(trim((string) ($it->satuan ?: 'Pcs')), 0, 30),
                        'qty_budget' => $qty,
                        'qty_used_pp' => $qtyUsed,
                        'harga_estimasi' => (float) ($it->harga ?? 0),
                        'subtotal' => (float) ($it->total_harga_acc ?: $it->total_harga ?: 0),
                        'keterangan' => $it->keterangan ? substr(trim((string) $it->keterangan), 0, 255) : null,
                    ]);
                    $budgetItemMap[$it->id] = $bi;
                }
            } else {
                // Map existing items for PP linkage
                foreach ($budget->items as $idx => $bi) {
                    if (isset($items[$idx])) {
                        $budgetItemMap[$items[$idx]->id] = $bi;
                    }
                }
            }
        }

        // 4. Sync PP (item_pp for selected year/month)
        $ppCount = 0;
        $ppItemMap = []; // erp_item_pp_id => ProcurementPpItem
        $erpPpRows = $m->table('item_pp')
            ->whereNull('deleted_at')
            ->whereDate('waktu_pp', '>=', $minDate)
            ->whereYear('waktu_pp', $year)
            ->whereMonth('waktu_pp', $month)
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->groupBy('id_pp');

        foreach ($erpPpRows as $erpPpId => $group) {
            $first = $group->first();
            $ppNum = 'PP-ERP-'.$erpPpId;
            $linkedBudgetItem = $budgetItemMap[$first->id_item_budget] ?? null;
            if (! $linkedBudgetItem) {
                $fallbackBudget = ProcurementBudget::first();
                if (! $fallbackBudget) {
                    continue;
                }
                $linkedBudgetItem = $fallbackBudget->items()->first();
                if (! $linkedBudgetItem) {
                    continue;
                }
            }

            $allFullPo = $group->every(fn ($r) => (float) ($r->qty_sisa ?? 0) <= 0);
            $anyPo = $group->some(fn ($r) => (float) ($r->qty_pp ?? 0) > (float) ($r->qty_sisa ?? 0));

            $pp = ProcurementPp::firstOrCreate(
                ['pp_number' => $ppNum],
                [
                    'procurement_budget_id' => $linkedBudgetItem->procurement_budget_id,
                    'departemen' => substr(trim((string) ($first->departemen_dituju ?: $linkedBudgetItem->budget->departemen ?? 'Umum')), 0, 80),
                    'tanggal_pp' => substr((string) ($first->waktu_pp ?: now()->toDateString()), 0, 10),
                    'tanggal_pemakaian' => $first->tgl_pemakaian ?: now()->toDateString(),
                    'status' => $allFullPo ? 'full_po' : ($anyPo ? 'partial_po' : 'open'),
                    'requester_name' => 'ERP User',
                    'notes' => 'Sinkron epindo_master.item_pp #'.$erpPpId,
                ]
            );

            if ($pp->wasRecentlyCreated) {
                $ppCount++;
                foreach ($group as $r) {
                    $bItem = $budgetItemMap[$r->id_item_budget] ?? $linkedBudgetItem;
                    $qtyPp = (float) ($r->qty_pp ?: 1);
                    $qtySisa = (float) ($r->qty_sisa ?? 0);
                    $qtyPo = max(0.0, round($qtyPp - $qtySisa, 2));
                    $spek = trim(($r->merk ?? '').' '.($r->model ?? '').' '.($r->ukuran ?? ''));
                    $pi = $pp->items()->create([
                        'procurement_budget_item_id' => $bItem->id,
                        'nama_barang' => substr(trim((string) $r->item), 0, 255),
                        'spesifikasi' => $spek !== '' ? substr($spek, 0, 255) : null,
                        'satuan' => substr(trim((string) ($r->satuan ?: 'Pcs')), 0, 30),
                        'qty_pp' => $qtyPp,
                        'qty_po' => $qtyPo,
                        'harga_estimasi' => (float) ($r->harga ?? 0),
                        'tanggal_pemakaian' => $r->tgl_pemakaian ?: $pp->tanggal_pemakaian,
                        'keterangan' => $r->keterangan ? substr(trim((string) $r->keterangan), 0, 255) : null,
                    ]);
                    $ppItemMap[$r->id] = $pi;
                }
            } else {
                foreach ($pp->items as $idx => $pi) {
                    if (isset($group[$idx])) {
                        $ppItemMap[$group[$idx]->id] = $pi;
                    }
                }
            }
        }

        // 5. Sync PO & Receipts (transaksi_pp for selected year/month)
        $poCount = 0;
        $rcCount = 0;
        $erpPoRows = $m->table('transaksi_pp')
            ->whereNull('deleted_at')
            ->whereNotNull('no_po')
            ->where('no_po', '!=', '')
            ->whereDate('waktu_po', '>=', $minDate)
            ->whereYear('waktu_po', $year)
            ->whereMonth('waktu_po', $month)
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->groupBy('no_po');

        foreach ($erpPoRows as $poNo => $group) {
            $first = $group->first();
            $poNumber = substr(trim((string) $poNo), 0, 60);
            $fallbackPpItem = ProcurementPpItem::first();
            if (! $fallbackPpItem) {
                continue;
            }

            $allAccepted = $group->every(fn ($r) => ! empty($r->waktu_terima));
            $allArrived = $group->every(fn ($r) => ! empty($r->waktu_datang) || ! empty($r->waktu_terima));
            $poStatus = $allAccepted ? 'completed' : ($allArrived ? 'received_warehouse' : 'issued');

            $po = ProcurementPo::firstOrCreate(
                ['po_number' => $poNumber],
                [
                    'supplier_name' => substr(trim((string) ($first->supplier ?: 'Supplier ERP')), 0, 150),
                    'tanggal_po' => substr((string) ($first->waktu_po ?: now()->toDateString()), 0, 10),
                    'tanggal_kedatangan' => substr((string) ($first->waktu_datang ?: ($first->waktu_po ?: now()->toDateString())), 0, 10),
                    'status' => $poStatus,
                    'total_po' => round((float) $group->sum('total_harga_transaksi'), 2),
                    'notes' => 'Sinkron epindo_master.transaksi_pp',
                ]
            );

            if ($po->wasRecentlyCreated) {
                $poCount++;
                $createdPoItems = [];
                foreach ($group as $tr) {
                    $ppItem = $ppItemMap[$tr->id_item_pp] ?? $fallbackPpItem;
                    $qtyTr = (float) ($tr->qty_transaksi ?: 1);
                    $spek = trim(($tr->merk ?? '').' '.($tr->model ?? '').' '.($tr->ukuran ?? ''));
                    $poi = $po->items()->create([
                        'procurement_pp_item_id' => $ppItem->id,
                        'nama_barang' => substr(trim((string) $tr->item), 0, 255),
                        'spesifikasi' => $spek !== '' ? substr($spek, 0, 255) : null,
                        'satuan' => substr(trim((string) ($tr->satuan ?: 'Pcs')), 0, 30),
                        'qty_po' => $qtyTr,
                        'qty_received_warehouse' => (! empty($tr->waktu_datang) || ! empty($tr->waktu_terima)) ? $qtyTr : 0,
                        'qty_accepted_user' => ! empty($tr->waktu_terima) ? $qtyTr : 0,
                        'harga_satuan' => (float) ($tr->harga ?? 0),
                        'subtotal' => (float) ($tr->total_harga_transaksi ?? 0),
                        'tanggal_kedatangan' => substr((string) ($tr->waktu_datang ?: ($tr->waktu_po ?: now()->toDateString())), 0, 10),
                    ]);
                    $createdPoItems[] = [$poi, $tr];
                }

                // Jika sudah ada waktu_datang atau waktu_terima, buat record penerimaan Gudang & Cek User
                if ($allArrived && ! empty($createdPoItems)) {
                    $grnNum = 'GRN-ERP-'.$first->id;
                    $rc = ProcurementReceipt::firstOrCreate(
                        ['receipt_number' => $grnNum],
                        [
                            'procurement_po_id' => $po->id,
                            'no_sj_supplier' => $po->po_number,
                            'tanggal_terima_gudang' => substr((string) ($first->waktu_datang ?: $first->waktu_terima), 0, 10),
                            'status' => $allAccepted ? 'accepted_by_user' : 'waiting_user_check',
                            'warehouse_pic' => 'Gudang ERP',
                            'user_checker_name' => $allAccepted ? 'User PP ERP' : null,
                            'user_checked_at' => $allAccepted ? ($first->waktu_terima ?: now()) : null,
                            'catatan_gudang' => 'Sinkron kedatangan ERP',
                        ]
                    );
                    if ($rc->wasRecentlyCreated) {
                        $rcCount++;
                        foreach ($createdPoItems as [$poi, $tr]) {
                            $rc->items()->create([
                                'procurement_po_item_id' => $poi->id,
                                'nama_barang' => $poi->nama_barang,
                                'spesifikasi' => $poi->spesifikasi,
                                'satuan' => $poi->satuan,
                                'qty_diterima' => $poi->qty_po,
                                'hasil_cek_user' => ! empty($tr->waktu_terima) ? 'sesuai' : 'pending',
                            ]);
                        }
                    }
                }
            }
        }

        AuditLogger::log('sync', null, "Sinkron ERP Pengadaan {$month}/{$year}: {$supCount} supplier, {$stkCount} stok, {$bdgCount} budget, {$ppCount} PP, {$poCount} PO");

        return back()->with('success', "Sinkronisasi ERP {$month}/{$year} selesai: {$bdgCount} Budget, {$ppCount} PP, {$poCount} PO, {$rcCount} Penerimaan, {$stkCount} Stok Non-Chemical, {$supCount} Supplier.");
    }

    private function isErpMasterEnabled(): bool
    {
        return (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));
    }
}
