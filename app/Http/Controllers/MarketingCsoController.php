<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Models\MarketingRegularPart;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MarketingCsoController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'regular-po');
        if (! in_array($tab, ['regular-po', 'cso-control', 'new-part', 'master-regular'], true)) {
            $tab = 'regular-po';
        }

        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $minYear = (int) date('Y', strtotime($minDate));
        $year = max($minYear, (int) $request->query('year', 2026));
        $month = max(1, min(12, (int) $request->query('month', 12)));
        $search = trim((string) $request->query('q', ''));
        $lineFilter = strtoupper(trim((string) $request->query('line', '')));

        $erpEnabled = $this->isErpMasterEnabled();

        // Data New Part & Promoted Regular Parts (lokal)
        $newParts = MarketingNewPart::with('logs')
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('part_name', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->latest('id')
            ->get();

        $promotedParts = MarketingRegularPart::latest('id')->get();

        // Live ERP data (po_customer, forecast, laporan_cso, surat_jalan, planning_produksi, part_all)
        $poCountMonth = 0;
        $forecastCountMonth = 0;
        $csoReportCount = 0;
        $sjCountMonth = 0;
        $planningCountMonth = 0;

        $poItems = collect();
        $forecastItems = collect();
        $csoIncoming = collect();
        $csoShipments = collect();
        $csoPlannings = collect();
        $masterParts = collect();
        $erpCustomers = collect();

        if ($erpEnabled) {
            $m = DB::connection('epindo_master');

            try {
                $erpCustomers = $m->table('mstcustomer')->orderBy('cus_code')->get(['cus_id', 'cus_code', 'cus_name']);
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: mstcustomer query failed: '.$e->getMessage());
            }

            try {
                $poCountMonth = (int) $m->table('po_customer')
                    ->whereNull('deleted_at')
                    ->where('po_thn', $year)
                    ->where('po_bln', $month)
                    ->count();
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: po_customer count failed: '.$e->getMessage());
                $poCountMonth = 0;
            }

            try {
                $forecastCountMonth = (int) $m->table('forecast')
                    ->where('forecast_thn', $year)
                    ->where('forecast_bln', $month)
                    ->count();
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: forecast count failed: '.$e->getMessage());
                $forecastCountMonth = 0;
            }

            try {
                $csoReportCount = (int) $m->table('laporan_cso')
                    ->whereYear('tgl_laporan', $year)
                    ->whereMonth('tgl_laporan', $month)
                    ->count();
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: laporan_cso count failed: '.$e->getMessage());
                $csoReportCount = 0;
            }

            try {
                $sjCountMonth = (int) $m->table('surat_jalan')
                    ->whereNull('deleted_at')
                    ->whereYear('tgl_terbit', $year)
                    ->whereMonth('tgl_terbit', $month)
                    ->count();
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: surat_jalan count failed: '.$e->getMessage());
                $sjCountMonth = 0;
            }

            try {
                $planningCountMonth = (int) $m->table('planning_produksi')
                    ->whereYear('tgl_shift', $year)
                    ->whereMonth('tgl_shift', $month)
                    ->count();
            } catch (\Throwable $e) {
                \Log::warning('MarketingCso: planning_produksi count failed: '.$e->getMessage());
                $planningCountMonth = 0;
            }

            if ($tab === 'regular-po') {
                try {
                    $poItems = $m->table('item_po_customer as ipc')
                        ->join('po_customer as pc', 'pc.id', '=', 'ipc.po_id')
                        ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'pc.cus_id')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'ipc.part_id')
                        ->whereNull('ipc.deleted_at')
                        ->whereNull('pc.deleted_at')
                        ->where('pc.po_thn', $year)
                        ->where('pc.po_bln', $month)
                        ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                            $w->where('pc.no_po', 'like', "%{$search}%")
                                ->orWhere('c.cus_code', 'like', "%{$search}%")
                                ->orWhere('p.partname', 'like', "%{$search}%");
                        }))
                        ->orderByDesc('pc.id')
                        ->limit(100)
                        ->get([
                            'pc.no_po', 'pc.po_bln', 'pc.po_thn', 'pc.close_po',
                            'c.cus_code', 'c.cus_name', 'p.partname', 'p.processline1',
                            'ipc.qty_po', 'ipc.sisa_qty', 'ipc.price_part', 'ipc.price_total',
                        ]);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: item_po_customer query failed: '.$e->getMessage());
                    $poItems = collect();
                }

                try {
                    $forecastItems = $m->table('item_forecast as ifc')
                        ->join('forecast as f', 'f.id', '=', 'ifc.id_forecast')
                        ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'ifc.cus_id')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'ifc.part_id')
                        ->whereNull('ifc.deleted_at')
                        ->where('f.forecast_thn', $year)
                        ->where('f.forecast_bln', $month)
                        ->when($lineFilter !== '', fn ($q) => $q->whereRaw('UPPER(f.line) = ?', [$lineFilter]))
                        ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                            $w->where('c.cus_code', 'like', "%{$search}%")
                                ->orWhere('p.partname', 'like', "%{$search}%");
                        }))
                        ->orderByDesc('ifc.id')
                        ->limit(80)
                        ->get([
                            'f.line', 'f.revisi_ke', 'c.cus_code', 'p.partname',
                            'ifc.qty', 'ifc.pricetotal', 'ifc.keterangan',
                        ]);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: item_forecast query failed: '.$e->getMessage());
                    $forecastItems = collect();
                }
            }

            if ($tab === 'cso-control') {
                try {
                    $csoIncoming = $m->table('incoming_laporan_cso as ic')
                        ->join('laporan_cso as lc', 'lc.id', '=', 'ic.id_laporan_cso')
                        ->whereYear('lc.tgl_laporan', $year)
                        ->whereMonth('lc.tgl_laporan', $month)
                        ->when($lineFilter !== '', fn ($q) => $q->whereRaw('UPPER(ic.line) = ?', [$lineFilter]))
                        ->orderByDesc('lc.tgl_laporan')
                        ->limit(60)
                        ->get([
                            'lc.tgl_laporan', 'lc.pic_cso', 'ic.line', 'ic.akumulasi_plan_prod',
                            'ic.target_akumulasi_harian', 'ic.aktual_pencapaian_akumulasi_harian', 'ic.persentase_pencapaian',
                        ]);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: incoming_laporan_cso query failed: '.$e->getMessage());
                    $csoIncoming = collect();
                }

                try {
                    $csoShipments = $m->table('surat_jalan as sj')
                        ->whereNull('sj.deleted_at')
                        ->whereYear('sj.tgl_terbit', $year)
                        ->whereMonth('sj.tgl_terbit', $month)
                        ->when($search !== '', fn ($q) => $q->where('sj.no_surat_jalan', 'like', "%{$search}%"))
                        ->orderByDesc('sj.id')
                        ->limit(60)
                        ->get(['sj.id', 'sj.no_surat_jalan', 'sj.tgl_terbit', 'sj.no_po_epindo', 'sj.jns_material', 'sj.status']);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: surat_jalan query failed: '.$e->getMessage());
                    $csoShipments = collect();
                }

                try {
                    $csoPlannings = $m->table('planning_produksi as pp')
                        ->leftJoin('part_all as p', 'p.part_id', '=', 'pp.id_part')
                        ->leftJoin('karyawan_all as k', 'k.id', '=', 'pp.id_leader')
                        ->whereYear('pp.tgl_shift', $year)
                        ->whereMonth('pp.tgl_shift', $month)
                        ->when($lineFilter !== '', fn ($q) => $q->whereRaw('UPPER(p.processline1) = ?', [$lineFilter]))
                        ->orderByDesc('pp.tgl_shift')
                        ->orderByDesc('pp.id')
                        ->limit(60)
                        ->get([
                            'pp.id', 'pp.tgl_shift', 'pp.jam_shift',
                            'p.processline1 as line', 'k.nama as name_leader',
                            'pp.keterangan_stok as status',
                        ]);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: planning_produksi query failed: '.$e->getMessage());
                    $csoPlannings = collect();
                }
            }

            if ($tab === 'master-regular') {
                try {
                    $masterParts = $m->table('part_all as p')
                        ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
                        ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                            $w->where('p.partname', 'like', "%{$search}%")
                                ->orWhere('c.cus_code', 'like', "%{$search}%");
                        }))
                        ->orderByDesc('p.part_id')
                        ->limit(100)
                        ->get(['p.part_id', 'c.cus_code', 'c.cus_name', 'p.partname', 'p.color1', 'p.mikron', 'p.wide', 'p.processline1', 'p.partstatus']);
                } catch (\Throwable $e) {
                    \Log::warning('MarketingCso: part_all query failed: '.$e->getMessage());
                    $masterParts = collect();
                }
            }
        }

        // Analisa & Saran Marketing & CSO
        $newPartPending = $newParts->where('stage', '!=', 'promoted_regular')->count();
        $analysis = [];
        if ($newPartPending > 0) {
            $analysis[] = "Terdapat {$newPartPending} New Part dalam pipeline (terima gambar → hitung harga → penawaran → trial engineering → approval customer → master regular).";
        }
        if ($poCountMonth > 0 || $forecastCountMonth > 0) {
            $analysis[] = "Periode {$month}/{$year} tercatat {$poCountMonth} PO Customer dan {$forecastCountMonth} Forecast Regular, dikontrol oleh {$csoReportCount} laporan CSO & {$planningCountMonth} planning produksi.";
        }
        if (empty($analysis)) {
            $analysis[] = 'Alur Marketing (Part Regular & New Part) dan Kontrol CSO berjalan normal.';
        }

        return view('marketing-cso.index', compact(
            'tab', 'year', 'month', 'search', 'lineFilter', 'erpEnabled',
            'newParts', 'promotedParts',
            'poCountMonth', 'forecastCountMonth', 'csoReportCount', 'sjCountMonth', 'planningCountMonth',
            'poItems', 'forecastItems', 'csoIncoming', 'csoShipments', 'csoPlannings',
            'masterParts', 'erpCustomers', 'analysis'
        ));
    }

    /** 2a. Terima Gambar / Sample Part Baru oleh Staff Marketing */
    public function storeNewPart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_code' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['required', 'string', 'max:150'],
            'part_name' => ['required', 'string', 'max:255'],
            'part_no' => ['nullable', 'string', 'max:100'],
            'spesifikasi' => ['nullable', 'string', 'max:255'],
            'warna' => ['nullable', 'string', 'max:60'],
            'mikron' => ['required', 'numeric', 'min:0.1'],
            'luas_dm2' => ['required', 'numeric', 'min:0'],
            'standar_line' => ['required', 'in:PZ6,PZIR,PN1,PBR,PHC,PEN'],
            'drawing_ref' => ['nullable', 'string', 'max:150'],
            'tgl_terima_gambar' => ['required', 'date'],
        ]);

        $prefix = 'NP-'.date('ym', strtotime($validated['tgl_terima_gambar'])).'-';
        $seq = MarketingNewPart::where('code', 'like', $prefix.'%')->count() + 1;

        $np = MarketingNewPart::create([
            ...$validated,
            'code' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'stage' => 'received_drawing',
            'created_by' => $request->user()?->id,
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $np->id,
            'stage' => 'received_drawing',
            'pic_name' => $request->user()?->name ?? 'Staff Marketing',
            'notes' => 'Gambar / sample part diterima dari customer '.$np->customer_name,
        ]);

        AuditLogger::log('create', $np, "New Part {$np->code}: gambar/part diterima ({$np->part_name})");

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "New Part {$np->code} ({$np->part_name}) dicatat. Lanjutkan ke tahap b: Hitung Harga.");
    }

    /** 2b. Hitung Harga Berdasarkan Spesifikasi */
    public function calculatePrice(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $validated = $request->validate([
            'harga_hitung' => ['required', 'numeric', 'min:1'],
            'spesifikasi' => ['nullable', 'string', 'max:255'],
        ]);

        $newPart->update([
            'harga_hitung' => (float) $validated['harga_hitung'],
            'spesifikasi' => $validated['spesifikasi'] ?? $newPart->spesifikasi,
            'stage' => 'costing',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'costing',
            'pic_name' => $request->user()?->name ?? 'Staff Marketing',
            'notes' => 'Harga dihitung berdasarkan spesifikasi: Rp '.number_format((float) $validated['harga_hitung'], 0, ',', '.'),
        ]);

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "Harga {$newPart->code} tersimpan. Lanjutkan ke tahap c: Kirim Penawaran.");
    }

    /** 2c. Kirim Penawaran ke Customer */
    public function sendQuotation(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $validated = $request->validate([
            'no_penawaran' => ['required', 'string', 'max:100'],
            'tgl_penawaran' => ['required', 'date'],
        ]);

        $newPart->update([
            'no_penawaran' => $validated['no_penawaran'],
            'tgl_penawaran' => $validated['tgl_penawaran'],
            'stage' => 'quotation_sent',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'quotation_sent',
            'pic_name' => $request->user()?->name ?? 'Staff Marketing',
            'notes' => "Penawaran {$validated['no_penawaran']} dikirim ke customer",
        ]);

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "Penawaran {$validated['no_penawaran']} terkirim. Lanjutkan ke tahap d: Trial Engineering.");
    }

    /** 2d. Trial & Tes Engineering (OK / NG) */
    public function recordTrial(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $validated = $request->validate([
            'hasil_trial_engineering' => ['required', 'in:ok,ng'],
            'tgl_trial' => ['required', 'date'],
            'catatan_engineering' => ['nullable', 'string', 'max:255'],
        ]);

        $newPart->update([
            'hasil_trial_engineering' => $validated['hasil_trial_engineering'],
            'tgl_trial' => $validated['tgl_trial'],
            'catatan_engineering' => $validated['catatan_engineering'] ?? null,
            'stage' => 'engineering_trial',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'engineering_trial',
            'pic_name' => $request->user()?->name ?? 'Engineering',
            'notes' => 'Hasil trial & tes Engineering: '.strtoupper($validated['hasil_trial_engineering']).' — '.($validated['catatan_engineering'] ?? ''),
        ]);

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "Hasil trial Engineering ({$newPart->code}): ".strtoupper($validated['hasil_trial_engineering']).'.');
    }

    /** 2e. Approval Harga oleh Customer */
    public function customerApproval(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $validated = $request->validate([
            'approval_customer' => ['required', 'in:approved,rejected'],
            'harga_approved' => ['required_if:approval_customer,approved', 'nullable', 'numeric', 'min:0'],
            'tgl_approval_customer' => ['required', 'date'],
        ]);

        $newPart->update([
            'approval_customer' => $validated['approval_customer'],
            'harga_approved' => $validated['harga_approved'] ?? $newPart->harga_hitung,
            'tgl_approval_customer' => $validated['tgl_approval_customer'],
            'stage' => 'customer_approval',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'customer_approval',
            'pic_name' => $request->user()?->name ?? 'Marketing',
            'notes' => 'Approval harga customer: '.strtoupper($validated['approval_customer']),
        ]);

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "Approval harga customer ({$newPart->code}): ".strtoupper($validated['approval_customer']).'.');
    }

    /** 2f. Masuk ke Data Master sebagai Part Regular */
    public function promoteToRegular(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        if ($newPart->hasil_trial_engineering !== 'ok' || $newPart->approval_customer !== 'approved') {
            return back()->with('error', 'New Part hanya bisa masuk ke Master Part Regular jika Trial Engineering = OK dan Approval Harga Customer = Approved.');
        }

        if ($newPart->stage === 'promoted_regular') {
            return back()->with('success', "{$newPart->part_name} sudah terdaftar sebagai Part Regular.");
        }

        DB::transaction(function () use ($newPart, $request) {
            $seq = MarketingRegularPart::count() + 1;
            MarketingRegularPart::create([
                'marketing_new_part_id' => $newPart->id,
                'part_code' => 'REG-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'customer_code' => $newPart->customer_code,
                'customer_name' => $newPart->customer_name,
                'part_name' => $newPart->part_name,
                'part_no' => $newPart->part_no,
                'warna' => $newPart->warna,
                'mikron' => $newPart->mikron,
                'luas_dm2' => $newPart->luas_dm2,
                'standar_line' => $newPart->standar_line,
                'harga_regular' => (float) ($newPart->harga_approved ?: $newPart->harga_hitung ?: 0),
                'is_active' => true,
            ]);

            $newPart->update([
                'stage' => 'promoted_regular',
                'promoted_at' => now(),
            ]);

            MarketingNewPartLog::create([
                'marketing_new_part_id' => $newPart->id,
                'stage' => 'promoted_regular',
                'pic_name' => $request->user()?->name ?? 'Marketing & CSO',
                'notes' => 'Resmi masuk ke Data Master sebagai Part Regular (siap PO / Forecast & Kontrol CSO)',
            ]);
        });

        AuditLogger::log('update', $newPart, "Promosi New Part {$newPart->code} -> Master Part Regular");

        return redirect()->route('marketing-cso.index', ['tab' => 'master-regular'])
            ->with('success', "New Part {$newPart->part_name} berhasil masuk ke Data Master sebagai Part Regular.");
    }

    private function isErpMasterEnabled(): bool
    {
        return (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));
    }

    /** Sinkronisasi Master Part Regular (part_all) & Trial New Part (print_incoming_trial >= 2026-01-01). */
    public function syncFromErp(): RedirectResponse
    {
        if (! $this->isErpMasterEnabled()) {
            return back()->with('error', 'Koneksi epindo_master belum aktif.');
        }

        $m = DB::connection('epindo_master');
        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');

        $normalizeLine = function (?string $raw): string {
            $u = strtoupper(trim((string) $raw));
            if ($u === '' || str_contains($u, 'PZ5') || str_contains($u, 'PZ6')) {
                return 'PZ6';
            }
            if (str_contains($u, 'PZIR')) {
                return 'PZIR';
            }
            if (str_contains($u, 'PN1') || str_contains($u, 'NIKEL') || str_contains($u, 'NICKEL')) {
                return 'PN1';
            }
            if (str_contains($u, 'PBR') || str_contains($u, 'BARREL')) {
                return 'PBR';
            }
            if (str_contains($u, 'PHC')) {
                return 'PHC';
            }
            if (str_contains($u, 'PEN')) {
                return 'PEN';
            }

            return 'PZ6';
        };

        // 1. Sync Trial Parts (print_incoming_trial >= 2026-01-01) -> marketing_new_parts
        $npCreated = 0;
        $trialRows = $m->table('print_incoming_trial as pt')
            ->leftJoin('incoming as i', 'i.id', '=', 'pt.id_incoming')
            ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
            ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
            ->whereDate('pt.tgl_print', '>=', $minDate)
            ->orderByDesc('pt.id')
            ->limit(100)
            ->get([
                'pt.id', 'pt.tgl_print', 'pt.lot', 'p.partname', 'p.color1',
                'p.mikron', 'p.wide', 'p.processline1', 'c.cus_code', 'c.cus_name',
            ]);

        foreach ($trialRows as $tr) {
            $code = 'NP-ERP-'.$tr->id;
            if (MarketingNewPart::where('code', $code)->exists()) {
                continue;
            }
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

        // 2. Sync Active Regular Parts (part_all terbaru) -> marketing_regular_parts
        $regCreated = 0;
        $partRows = $m->table('part_all as p')
            ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
            ->where(function ($q) {
                $q->whereNull('p.partstatus')->orWhere('p.partstatus', '!=', 'Discontinue');
            })
            ->orderByDesc('p.part_id')
            ->limit(200)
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
                    'customer_name' => substr(trim((string) ($pr->cus_name ?: $pr->cus_code ?: 'Customer')), 0, 150),
                    'part_name' => substr(trim((string) ($pr->partname ?: 'Part #'.$pr->part_id)), 0, 255),
                    'warna' => $pr->color1 ? substr(trim((string) $pr->color1), 0, 60) : null,
                    'mikron' => max(0.1, (float) ($pr->mikron ?? 8)),
                    'luas_dm2' => max(0, (float) ($pr->wide ?? 0)),
                    'standar_line' => $normalizeLine($pr->processline1 ?? 'PZ6'),
                    'harga_regular' => max(0, (float) ($pr->pricetotal ?? 0)),
                    'is_active' => true,
                ]
            );
            if ($reg->wasRecentlyCreated) {
                $regCreated++;
            }
        }

        AuditLogger::log('sync', null, "Sinkron Marketing & CSO ERP: {$npCreated} New Part Trial, {$regCreated} Part Regular");

        return back()->with('success', "Sinkronisasi Marketing & CSO selesai: {$npCreated} New Part Trial & {$regCreated} Part Regular ditambahkan.");
    }
}
