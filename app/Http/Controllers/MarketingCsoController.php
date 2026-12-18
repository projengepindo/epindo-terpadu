<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Models\MarketingRegularPart;
use App\Policies\NewPartPolicy;
use App\Services\AuditLogger;
use App\Services\NewPartEngineeringService;
use App\Services\NewPartWorkflowService;
use App\Support\MasterReplica;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MarketingCsoController extends Controller
{
    public function __construct(
        private readonly NewPartEngineeringService $engService,
        private readonly NewPartWorkflowService $workflow,
        private readonly NewPartPolicy $policy,
    ) {}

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
        $stageFilter = strtolower(trim((string) $request->query('stage', 'all')));

        $allNewPartsForMetrics = MarketingNewPart::with('logs')
            ->latest('id')
            ->get();

        $engineeringSummaries = [];
        $negotiationSummaries = [];
        foreach ($allNewPartsForMetrics as $npItem) {
            $engineeringSummaries[$npItem->id] = $this->engService->getSummary($npItem);
            $negotiationSummaries[$npItem->id] = $this->workflow->getNegotiationSummary($npItem);
        }

        $newPartMetrics = $this->workflow->dashboardMetrics($allNewPartsForMetrics, $engineeringSummaries);

        $newParts = $allNewPartsForMetrics
            ->filter(function (MarketingNewPart $np) use ($search, $lineFilter, $stageFilter, $engineeringSummaries) {
                if ($search !== '') {
                    $hay = strtolower("{$np->code} {$np->part_name} {$np->customer_name} {$np->part_no}");
                    if (! str_contains($hay, strtolower($search))) {
                        return false;
                    }
                }
                if ($lineFilter !== '' && strtoupper((string) $np->standar_line) !== $lineFilter) {
                    return false;
                }
                $eSum = $engineeringSummaries[$np->id] ?? [];

                return match ($stageFilter) {
                    'active' => ! in_array($np->stage, ['promoted_regular', 'cancelled'], true),
                    'waiting_cbd' => ! in_array($np->stage, ['promoted_regular', 'cancelled'], true)
                        && ($np->stage === 'received_drawing' || ! $np->harga_hitung || (float) $np->harga_hitung <= 0),
                    'trial_qc' => ! in_array($np->stage, ['promoted_regular', 'cancelled'], true)
                        && (empty($eSum['fully_approved']) || empty($eSum['quality_signed'])),
                    'approved' => $np->approval_customer === 'approved' && $np->stage !== 'promoted_regular',
                    'promoted' => $np->stage === 'promoted_regular',
                    'cancelled' => $np->stage === 'cancelled',
                    default => true,
                };
            })
            ->values();

        $promotedParts = MarketingRegularPart::latest('id')->get();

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

        $m = MasterReplica::connection();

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
        }

        try {
            $forecastCountMonth = (int) $m->table('forecast')
                ->where('forecast_thn', $year)
                ->where('forecast_bln', $month)
                ->count();
        } catch (\Throwable $e) {
            \Log::warning('MarketingCso: forecast count failed: '.$e->getMessage());
        }

        try {
            $csoReportCount = (int) $m->table('laporan_cso')
                ->whereYear('tgl_laporan', $year)
                ->whereMonth('tgl_laporan', $month)
                ->count();
        } catch (\Throwable $e) {
            \Log::warning('MarketingCso: laporan_cso count failed: '.$e->getMessage());
        }

        try {
            $sjCountMonth = (int) $m->table('surat_jalan')
                ->whereNull('deleted_at')
                ->whereYear('tgl_terbit', $year)
                ->whereMonth('tgl_terbit', $month)
                ->count();
        } catch (\Throwable $e) {
            \Log::warning('MarketingCso: surat_jalan count failed: '.$e->getMessage());
        }

        try {
            $planningCountMonth = (int) $m->table('planning_produksi')
                ->whereYear('tgl_shift', $year)
                ->whereMonth('tgl_shift', $month)
                ->count();
        } catch (\Throwable $e) {
            \Log::warning('MarketingCso: planning_produksi count failed: '.$e->getMessage());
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
            }
        }

        $newPartPending = $newParts->whereNotIn('stage', ['promoted_regular', 'cancelled'])->count();
        $analysis = [];
        if ($newPartPending > 0) {
            $analysis[] = "Terdapat {$newPartPending} New Part aktif dalam pipeline (terima gambar → hitung harga → penawaran → trial engineering → approval customer → master regular).";
        }
        if ($poCountMonth > 0 || $forecastCountMonth > 0) {
            $analysis[] = "Periode {$month}/{$year} tercatat {$poCountMonth} PO Customer dan {$forecastCountMonth} Forecast Regular, dikontrol oleh {$csoReportCount} laporan CSO & {$planningCountMonth} planning produksi.";
        }
        if (empty($analysis)) {
            $analysis[] = 'Alur Marketing (Part Regular & New Part) dan Kontrol CSO berjalan normal.';
        }

        $user = $request->user();
        $canViewCbdPrice = $user ? $this->policy->viewCbdAndPrice($user) : false;
        $canCancelNewPart = $user ? $this->policy->cancel($user) : false;

        return view('marketing-cso.index', compact(
            'tab', 'year', 'month', 'search', 'lineFilter', 'stageFilter',
            'newParts', 'promotedParts', 'engineeringSummaries', 'negotiationSummaries', 'newPartMetrics',
            'poCountMonth', 'forecastCountMonth', 'csoReportCount', 'sjCountMonth', 'planningCountMonth',
            'poItems', 'forecastItems', 'csoIncoming', 'csoShipments', 'csoPlannings',
            'masterParts', 'erpCustomers', 'analysis', 'canViewCbdPrice', 'canCancelNewPart'
        ));
    }

    /** Halaman terpisah khusus Pipeline New Part (Tahap b s/d f) */
    public function newPartPipeline(Request $request): View
    {
        $selectedId = (int) $request->query('part', 0);
        $search = trim((string) $request->query('q', ''));

        $allNewParts = MarketingNewPart::with('logs')
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('part_name', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->latest('id')
            ->get();

        $newParts = $selectedId > 0
            ? $allNewParts->where('id', $selectedId)->values()
            : $allNewParts;

        $engineeringSummaries = [];
        $negotiationSummaries = [];
        foreach ($newParts as $npItem) {
            $engineeringSummaries[$npItem->id] = $this->engService->getSummary($npItem);
            $negotiationSummaries[$npItem->id] = $this->workflow->getNegotiationSummary($npItem);
        }

        $user = $request->user();

        return view('marketing-cso.new-part-pipeline', [
            'newParts' => $newParts,
            'allNewParts' => $allNewParts,
            'selectedId' => $selectedId,
            'search' => $search,
            'engineeringSummaries' => $engineeringSummaries,
            'negotiationSummaries' => $negotiationSummaries,
            'canViewCbdPrice' => $user ? $this->policy->viewCbdAndPrice($user) : false,
            'canUnlockApproved' => $user ? $this->policy->unlockApproved($user) : false,
            'canCancelNewPart' => $user ? $this->policy->cancel($user) : false,
        ]);
    }

    /** Halaman Baru: Form 2a Terima Gambar / Sample New Part */
    public function createNewPart(Request $request): View
    {
        abort_unless(
            $request->user() && $this->policy->editMarketing($request->user()),
            403,
            'Akses ditolak: Hanya divisi Marketing / Super Admin yang dapat menambah New Part.'
        );

        $colorsByLine = [
            'PZ6' => ['Blue', 'Black', 'Yellow', 'No Chrome'],
            'PZIR' => ['Black', 'Black Iron', 'Blue', 'Yellow', 'Yellow Iron'],
            'PN1' => ['Chrome', 'No Chrome'],
            'PBR' => ['Blue', 'Black', 'Yellow', 'No Chrome'],
            'PHC' => ['Hard Chrome', 'Hard Chrome 10', 'Hard Chrome 15', 'Hard Chrome 30', 'Hard Chrome 35', 'Hard Chrome 40', 'Hard Chrome 50'],
            'PEN' => ['Hessonic', 'Nimuden'],
        ];

        if ((bool) config('epindo_master.enabled', false)) {
            try {
                $erpColors = DB::connection('epindo_master')
                    ->table('part_all')
                    ->selectRaw('UPPER(processline1) as line_code, TRIM(color1) as color_name')
                    ->whereNotNull('processline1')
                    ->where('processline1', '!=', '')
                    ->whereNotNull('color1')
                    ->where('color1', '!=', '')
                    ->distinct()
                    ->orderBy('color_name')
                    ->get();

                $lineAliases = ['PHC1' => 'PHC'];
                foreach ($erpColors as $row) {
                    $ln = strtoupper(trim((string) $row->line_code));
                    $ln = $lineAliases[$ln] ?? $ln;
                    $clr = trim((string) $row->color_name);
                    if ($clr === '' || strtolower($clr) === 'null' || ! isset($colorsByLine[$ln])) {
                        continue;
                    }
                    if (! in_array($clr, $colorsByLine[$ln], true)) {
                        $colorsByLine[$ln][] = $clr;
                    }
                }
            } catch (\Throwable) {
                // Gunakan default warna per line
            }
        }

        return view('marketing-cso.new-part-create', [
            'colorsByLine' => $colorsByLine,
        ]);
    }

    /** 2a. Terima Gambar / Sample Part Baru oleh Staff Marketing */
    public function storeNewPart(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user() && $this->policy->editMarketing($request->user()),
            403,
            'Akses ditolak: Hanya divisi Marketing / Super Admin yang dapat mencatat New Part.'
        );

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
            'part_image' => ['required', 'image', 'max:5120'],
        ], [
            'part_image.required' => 'Wajib melampirkan gambar atau foto part sebelum menyimpan.',
            'part_image.image' => 'Lampiran harus berupa file gambar/foto (JPG, PNG, WEBP).',
            'part_image.max' => 'Ukuran gambar/foto maksimal 5 MB.',
        ]);

        $imageFile = $request->file('part_image');
        unset($validated['part_image']);

        $np = MarketingNewPart::create([
            ...$validated,
            'code' => $this->workflow->nextNewPartCode($validated['tgl_terima_gambar']),
            'stage' => 'received_drawing',
            'created_by' => $request->user()?->id,
        ]);

        if ($imageFile) {
            $dir = public_path('uploads/new-part-drawings');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $ext = strtolower($imageFile->getClientOriginalExtension() ?: 'jpg');
            $filename = "np-{$np->id}-".time().".{$ext}";
            $imageFile->move($dir, $filename);
            $relPath = 'uploads/new-part-drawings/'.$filename;

            $engPayload = $this->engService->loadOrInitialize($np);
            $engPayload['trial']['drawing_image'] = $relPath;
            $this->engService->save($np, $engPayload);

            if (empty(trim((string) $np->drawing_ref))) {
                $np->update(['drawing_ref' => $relPath]);
            }
        }

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $np->id,
            'stage' => 'received_drawing',
            'pic_name' => $request->user()?->name ?? 'Staff Marketing',
            'notes' => 'Gambar / sample part diterima dari customer '.$np->customer_name,
        ]);

        AuditLogger::log('create', $np, "New Part {$np->code}: gambar/part diterima ({$np->part_name})");

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "New Part {$np->code} ({$np->part_name}) dicatat. Lanjutkan ke tahap b: Hitung Harga.")
            ->with('new_part_id', $np->id);
    }

    /** 2b. Hitung Harga Berdasarkan Spesifikasi */
    public function calculatePrice(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        abort_unless(
            $request->user() && $this->policy->viewCbdAndPrice($request->user()),
            403,
            'Akses ditolak: Hanya Staff Marketing, Ka. Divisi Marketing, Ka. Divisi Engineering, Ka. Divisi Produksi, atau Super Admin yang dapat mengakses harga part.'
        );

        if ($this->workflow->isCustomerApprovedOrPromoted($newPart)) {
            return back()->with('error', "Data {$newPart->code} sudah di-approval dan terkunci.");
        }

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
        abort_unless(
            $request->user() && $this->policy->editMarketing($request->user()),
            403,
            'Akses ditolak: Hanya divisi Marketing / Super Admin yang dapat mengirim penawaran.'
        );

        if ($this->workflow->isCustomerApprovedOrPromoted($newPart)) {
            return back()->with('error', "Data {$newPart->code} sudah di-approval dan terkunci.");
        }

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

    /** 2e. Approval Harga oleh Customer */
    public function customerApproval(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        abort_unless(
            $request->user() && $this->policy->viewCbdAndPrice($request->user()),
            403,
            'Akses ditolak: Tidak memiliki hak akses untuk mengubah approval harga customer.'
        );

        if ($this->workflow->isCustomerApprovedOrPromoted($newPart)) {
            return back()->with('error', "Approval Customer {$newPart->code} sudah disetujui dan terkunci. Gunakan tombol Buka Kunci (Revisi) jika perlu revisi.");
        }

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

    /** Buka Kunci Approval Customer (khusus Super Admin / Ka.Div) */
    public function unlockCustomerApproval(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->unlockApproved($user), 403, 'Akses ditolak: Hanya Super Admin / Kepala Divisi yang dapat membuka kunci Approval Customer.');

        if ($newPart->stage === 'promoted_regular') {
            return back()->with('error', "Part {$newPart->code} sudah masuk Master Part Regular sehingga tidak dapat dibuka kuncinya.");
        }

        $newPart->update([
            'approval_customer' => null,
            'stage' => $newPart->hasil_trial_engineering === 'ok' ? 'engineering_trial' : 'quotation_sent',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name,
            'notes' => "Kunci Approval Customer dibuka untuk revisi oleh {$user->name}",
        ]);

        AuditLogger::log('unlock', $newPart, "Unlock Approval Customer {$newPart->code} ({$user->name})");

        return back()->with('success', "Kunci Approval Customer untuk {$newPart->code} berhasil dibuka untuk revisi.");
    }

    /** Batalkan / Arsipkan New Part yang ditolak atau batal */
    public function cancelNewPart(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->cancel($user, $newPart), 403, 'Akses ditolak.');

        $reason = trim((string) $request->input('cancel_reason', 'Dibatalkan / tidak lanjut oleh customer'));

        $newPart->update([
            'stage' => 'cancelled',
            'approval_customer' => $newPart->approval_customer ?: 'rejected',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'cancelled',
            'pic_name' => $user->name,
            'notes' => "New Part dibatalkan oleh {$user->name}: {$reason}",
        ]);

        AuditLogger::log('cancel', $newPart, "Batalkan New Part {$newPart->code}: {$reason}");

        return back()->with('success', "New Part {$newPart->code} ({$newPart->part_name}) ditandai BATAL / ARSIP.");
    }

    /** Aktifkan kembali New Part yang sebelumnya dibatalkan */
    public function restoreNewPart(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->cancel($user, $newPart), 403, 'Akses ditolak.');

        $restoredStage = $newPart->harga_hitung > 0 ? 'costing' : 'received_drawing';
        $newPart->update([
            'stage' => $restoredStage,
            'approval_customer' => null,
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $restoredStage,
            'pic_name' => $user->name,
            'notes' => "New Part diaktifkan kembali oleh {$user->name}",
        ]);

        AuditLogger::log('restore', $newPart, "Aktifkan kembali New Part {$newPart->code}");

        return back()->with('success', "New Part {$newPart->code} ({$newPart->part_name}) berhasil diaktifkan kembali.");
    }

    /** 2f. Masuk ke Data Master sebagai Part Regular */
    public function promoteToRegular(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        abort_unless(
            $request->user() && ($this->policy->editMarketing($request->user()) || $this->policy->unlockApproved($request->user())),
            403,
            'Akses ditolak: Hanya divisi Marketing / Kepala Divisi / Super Admin yang dapat mempromosikan ke Master Part Regular.'
        );

        $engSum = $this->engService->getSummary($newPart);
        if ($newPart->hasil_trial_engineering !== 'ok' || $newPart->approval_customer !== 'approved') {
            return back()->with('error', 'New Part hanya bisa masuk ke Master Part Regular jika Trial Engineering = OK dan Approval Harga Customer = Approved.');
        }

        if (! $engSum['fully_approved'] || ! $engSum['quality_signed'] || strtoupper((string) $engSum['quality_judgement']) !== 'OK') {
            return back()->with('error', 'New Part belum dapat dipromosikan: Trial Report & QCPC harus sudah di-approval Kepala Engineering dan QUALITY CHECK bertanda tangan digital SPV Quality (OK).');
        }

        $cbdMeta = is_array($engSum['cbd_meta'] ?? null) ? $engSum['cbd_meta'] : [];
        $jigReq = is_array($engSum['jig_request'] ?? null) ? $engSum['jig_request'] : [];
        if (($cbdMeta['jig_need'] ?? '') === 'Perlu' && ($jigReq['status'] ?? 'draft') !== 'closed') {
            return back()->with('error', 'Part ini memerlukan Investasi Jig. Selesaikan dan lakukan CLOSING pada Form Permintaan Pembuatan Jig terlebih dahulu sebelum masuk Master Part Regular.');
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

    /** Ekspor CSV Master Part Regular (format siap handoff/impor ke ERP project_epindo.part_all) */
    public function exportRegularPartsErp(Request $request)
    {
        $canPrice = $request->user() && $this->policy->viewCbdAndPrice($request->user());
        $rows = MarketingRegularPart::latest('id')->get();
        $filename = 'master-part-regular-erp-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows, $canPrice) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel Indonesia membaca karakter µm & koma dengan benar
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'part_code', 'cus_code', 'cus_name', 'partname', 'part_no',
                'processline1', 'color1', 'mikron', 'wide_dm2', 'harga_regular', 'created_at',
            ]);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->part_code,
                    $r->customer_code ?: '-',
                    $r->customer_name,
                    $r->part_name,
                    $r->part_no ?: '-',
                    $r->standar_line,
                    $r->warna ?: '-',
                    $r->mikron,
                    $r->luas_dm2,
                    $canPrice ? $r->harga_regular : 'TERBATAS',
                    $r->created_at?->format('Y-m-d H:i:s') ?? '',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
