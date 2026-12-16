<?php

namespace App\Services;

use App\Enums\RepairStatus;
use App\Models\LineChecksheetEntry;
use App\Models\LoadingShift;
use App\Models\MasterLineMetric;
use App\Models\OpacPlan;
use App\Models\PartReturn;
use App\Models\ProductionLine;
use App\Models\RepairOrder;
use App\Support\MasterReplica;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Production Line Dedicated Workspace Service (`/home/{line}`).
 *
 * Powers the 19-module line workspace for ALL 6 EPINDO production lines
 * (PZ6, PZIR, PN1, PBR, PHC1/PHC, PEN), matching `/home/pz6` menu structure
 * while upgrading it with live OEE, 12-month history, QCPC compliance,
 * customer incoming, SPP maintenance, and interactive checksheet logging.
 */
class LineWorkspaceService
{
    public const LINE_PROFILES = [
        'PZ6' => [
            'slug' => 'pz6',
            'code' => 'PZ6',
            'display' => 'PZ6',
            'name' => 'Line Zinc Rack 6',
            'process' => 'Alkaline Zinc Rack Plating — Blue / Yellow / Black Trivalent Chromate (Cr³⁺)',
            'gradient' => 'from-[#2e59d9] via-[#4e73df] to-[#224abe]',
            'accent' => '#4e73df',
            'wi_prefix' => 'ESOS-PZ6-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 & FES-AMK-1-004 (Zinc Rack 6)',
        ],
        'PZIR' => [
            'slug' => 'pzir',
            'code' => 'PZIR',
            'display' => 'PZIR',
            'name' => 'Line Zinc Rack IR',
            'process' => 'Zinc Rack IR Plating — Passivasi Trivalent & High-Resistance Topcoat',
            'gradient' => 'from-cyan-700 via-cyan-600 to-sky-600',
            'accent' => '#0891b2',
            'wi_prefix' => 'ESOS-PZIR-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 (Zinc Rack IR)',
        ],
        'PN1' => [
            'slug' => 'pn1',
            'code' => 'PN1',
            'display' => 'PN1',
            'name' => 'Line Nickel-Chrome 1',
            'process' => 'Semi-Bright Nickel + Bright Nickel + Decorative Chrome Plating',
            'gradient' => 'from-indigo-700 via-indigo-600 to-violet-600',
            'accent' => '#4f46e5',
            'wi_prefix' => 'ESOS-PN1-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 (Nickel-Chrome Line 1)',
        ],
        'PBR' => [
            'slug' => 'pbr',
            'code' => 'PBR',
            'display' => 'PBR',
            'name' => 'Line Zinc Barrel (PBR)',
            'process' => 'Automatic Zinc Barrel Plating — Fastener, Bracket & Small Parts',
            'gradient' => 'from-sky-700 via-blue-600 to-indigo-600',
            'accent' => '#0284c7',
            'wi_prefix' => 'ESOS-PBR-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 (Zinc Barrel Line)',
        ],
        'PHC' => [
            'slug' => 'phc1',
            'code' => 'PHC',
            'display' => 'PHC1',
            'name' => 'Line Hard Chrome (PHC1)',
            'process' => 'Industrial Hard Chrome Plating — High Wear & Corrosion Resistance',
            'gradient' => 'from-amber-600 via-amber-500 to-orange-600',
            'accent' => '#d97706',
            'wi_prefix' => 'ESOS-PHC-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 (Hard Chrome Line 1)',
        ],
        'PEN' => [
            'slug' => 'pen',
            'code' => 'PEN',
            'display' => 'PEN',
            'name' => 'Line Electroless Nickel (PEN)',
            'process' => 'Autocatalytic Electroless Nickel-Phosphorus Plating (Uniform Thickness)',
            'gradient' => 'from-emerald-700 via-emerald-600 to-teal-600',
            'accent' => '#059669',
            'wi_prefix' => 'ESOS-PEN-7.5-28-7',
            'qcpc_doc' => 'Form 4.2-1D-4 (Electroless Nickel)',
        ],
    ];

    /**
     * 20 sidebar menu modules from `/home/pz6` + default `overview`.
     */
    public const SIDEBAR_MODULES = [
        ['key' => 'overview', 'label' => 'Ringkasan Line', 'icon' => 'layout-dashboard', 'group' => 'Utama'],
        ['key' => 'eng-ai', 'label' => 'Engineering AI', 'icon' => 'bot', 'group' => 'Engineering'],
        ['key' => 'chemical', 'label' => 'Chemical', 'icon' => 'flask-conical', 'group' => 'Proses & Lab'],
        ['key' => 'lab', 'label' => 'Lab', 'icon' => 'microscope', 'group' => 'Proses & Lab'],
        ['key' => 'loading', 'label' => 'Loading', 'icon' => 'package-plus', 'group' => 'Produksi'],
        ['key' => 'inspeksi', 'label' => 'Inspeksi', 'icon' => 'search-check', 'group' => 'Kualitas'],
        ['key' => 'balikan', 'label' => 'Balikan Customer', 'icon' => 'undo-2', 'group' => 'Kualitas'],
        ['key' => 'quality-inspeksi', 'label' => 'Quality Inspeksi', 'icon' => 'shield-check', 'group' => 'Kualitas'],
        ['key' => 'monitoring-material', 'label' => 'Monitoring Material', 'icon' => 'truck', 'group' => 'Material & Plan'],
        ['key' => 'upload-checksheet', 'label' => 'Upload Check Sheet', 'icon' => 'upload', 'group' => 'Check Sheet'],
        ['key' => 'checksheet', 'label' => 'Check Sheet', 'icon' => 'clipboard-check', 'group' => 'Check Sheet'],
        ['key' => 'laporan', 'label' => 'Laporan', 'icon' => 'file-bar-chart-2', 'group' => 'Laporan & Plan'],
        ['key' => 'forecast-planning', 'label' => 'Forecast & Planning', 'icon' => 'calendar-clock', 'group' => 'Material & Plan'],
        ['key' => 'standar-loading', 'label' => 'Standar Loading', 'icon' => 'sliders-horizontal', 'group' => 'Produksi'],
        ['key' => 'persentase', 'label' => 'Persentase', 'icon' => 'percent', 'group' => 'Laporan & Plan'],
        ['key' => 'maintenance-mesin', 'label' => 'Maintenance Mesin', 'icon' => 'wrench', 'group' => 'Maintenance'],
        ['key' => 'preventive-maintenance', 'label' => 'Preventive Maintenance', 'icon' => 'calendar-check', 'group' => 'Maintenance'],
        ['key' => 'part-all', 'label' => 'Part All', 'icon' => 'boxes', 'group' => 'Master Line'],
        ['key' => 'history-forecast', 'label' => 'History Forecast', 'icon' => 'history', 'group' => 'Material & Plan'],
        ['key' => 'wi-opl', 'label' => 'WI & OPL', 'icon' => 'book-open-check', 'group' => 'Dokumen ISO'],
        ['key' => 'budget', 'label' => 'Budget', 'icon' => 'wallet', 'group' => 'Finance & PR'],
        ['key' => 'permintaan-pembelian', 'label' => 'Permintaan Pembelian', 'icon' => 'shopping-cart', 'group' => 'Finance & PR'],
    ];

    public function __construct(
        private readonly OeeCalculatorService $oeeCalculator,
        private readonly EpindoTableApiService $tableApi,
        private readonly PreventiveMaintenanceService $pmService,
    ) {}

    public function resolveLineCode(string $rawLine): ?string
    {
        $u = ProductionLine::normalizeErpCode($rawLine);

        return $u !== null && array_key_exists($u, self::LINE_PROFILES) ? $u : null;
    }

    public function build(
        string $lineCode,
        int $year = 2026,
        int $month = 11,
        string $activeModule = 'overview',
        ?Carbon $referenceDate = null,
        ?Collection $shifts = null
    ): array {
        $profile = self::LINE_PROFILES[$lineCode];
        $validModuleKeys = array_merge(
            array_column(self::SIDEBAR_MODULES, 'key'),
            [
                'tipe-jig', 'repair-jig', 'history-jig', 'stok-material',
                'planning', 'incoming',
                'chemical-jadwal-kuras', 'chemical-aktual-mtc', 'chemical-data-kuras', 'chemical-umur-larutan',
                'lab-summary',
            ]
        );
        if (! in_array($activeModule, $validModuleKeys, true)) {
            $activeModule = 'overview';
        }

        $oee = $this->oeeCalculator->calculate(
            year: $year,
            month: $month,
            lineFilter: $lineCode,
            referenceDate: $referenceDate
        );

        $lineMetricRow = collect($oee['lines'])->firstWhere('line', $lineCode);
        $rec = collect($oee['daily_analytics']['line_recommendations'])->firstWhere('line', $lineCode);

        // Fetch structured per-table API data for this specific line
        $fcApi = $this->tableApi->forecastAndHours($year, $month, $lineCode);
        $incApi = $this->tableApi->customerIncoming($year, $month, $lineCode);
        $capApi = $this->tableApi->productionCapacity($year, $month, $lineCode);
        $jigApi = $this->tableApi->jigAvailability($year, $month, $lineCode);
        $mpApi = $this->tableApi->manpower($year, $month, $lineCode);
        $mtcApi = $this->tableApi->maintenanceDowntime($year, $month, $lineCode);
        $ngApi = $this->tableApi->qualityNg($year, $month, $lineCode);
        $chemApi = $this->tableApi->qcpcChemical($year, $month, $lineCode);
        $paramApi = $this->tableApi->qcpcParameters($year, $month, $lineCode);

        // 12-Month History (Jan–Dec) from MasterLineMetric + OPAC Plan
        $yearlyMetrics = MasterLineMetric::where('year', $year)
            ->where('line', $lineCode)
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $plan = OpacPlan::with('items')->where('year', $year)->first();
        $prodOpac = $plan?->items->first(fn ($i) => $i->section_code === 'productivity' && strtoupper((string) $i->production_line) === $lineCode);
        $ngOpac = $plan?->items->first(fn ($i) => $i->section_code === 'ng_internal' && strtoupper((string) $i->production_line) === $lineCode);
        $budgetHeader = $plan?->items->first(fn ($i) => $i->section_code === 'budgeting' && $i->is_header_row);
        $budgetReg = $plan?->items->first(fn ($i) => $i->section_code === 'budgeting' && strtoupper($i->theme) === 'REGULAR');
        $budgetIrreg = $plan?->items->first(fn ($i) => $i->section_code === 'budgeting' && strtoupper($i->theme) === 'IRREGULAR');
        $costOpac = $plan?->items->firstWhere('section_code', 'cost_down');

        $monthLabels = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $history12 = [];
        for ($m = 1; $m <= 12; $m++) {
            $mm = $yearlyMetrics->get($m);
            $history12[] = [
                'month' => $m,
                'label' => $monthLabels[$m],
                'forecast_dm' => (float) ($mm?->forecast_dm_total ?? 0),
                'incoming_pct' => (float) ($mm?->incoming_achievement_pct ?? 95.0),
                'incoming_slow_days' => (int) ($mm?->incoming_slow_days ?? 0),
                'jam_kerja' => (float) ($mm?->jam_kerja_hours ?? 0),
                'abnormality_hours' => (float) ($mm?->abnormality_hours ?? 0),
                'prod_target' => $prodOpac?->targetForMonth($m),
                'prod_actual' => $prodOpac?->actualForMonth($m),
                'ng_target' => $ngOpac?->targetForMonth($m),
                'ng_actual' => $ngOpac?->actualForMonth($m),
                'qcpc_overall_pct' => (float) ($mm?->qcpc_overall_pct ?? 95.0),
                'budget_actual' => $budgetHeader?->actualForMonth($m),
                'budget_target' => $budgetHeader?->targetForMonth($m),
                'budget_regular' => $budgetReg?->actualForMonth($m),
                'budget_irregular' => $budgetIrreg?->actualForMonth($m),
                'cost_down_actual' => $costOpac?->actualForMonth($m),
            ];
        }

        // Line-scoped SPP Maintenance Orders & Spareparts (for Maintenance Mesin & Permintaan Pembelian)
        $today = ($referenceDate ?? Carbon::now())->startOfDay();
        $lineOrders = RepairOrder::with(['jobs', 'spareparts', 'reschedules'])
            ->whereRaw('UPPER(dari_line) = ?', [$lineCode])
            ->orderByDesc('tanggal_request')
            ->get();

        $lineSpareparts = $lineOrders->flatMap(function (RepairOrder $o) {
            return $o->spareparts->map(fn ($sp) => [
                'order_id' => $o->id,
                'nomor_spp' => $o->nomor,
                'nama_alat' => $o->nama_alat,
                'tanggal' => $o->tanggal_request?->format('d-m-Y'),
                'part_name' => $sp->part_name,
                'spec' => $sp->spec,
                'qty' => $sp->qty,
                'unit' => $sp->unit,
                'status' => $o->status->value,
            ]);
        })->values();

        // Line Checksheet Entries (user-uploaded / logged via Upload Check Sheet)
        $checksheetEntries = LineChecksheetEntry::where('line', $lineCode)
            ->orderByDesc('check_date')
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        // WI & OPL + QCPC Standard Reference per line
        $wiDocs = $this->buildWiAndOplDocs($lineCode, $profile);

        // --- Inspection Details: grouped by Part ID + Warna per shift ---
        $inspectionDetails = $this->buildInspectionDetails($lineCode, $year, $month, $shifts);
        $planId = request()->filled('plan_id') ? (int) request()->query('plan_id') : null;
        $labId = request()->filled('lab_id') ? (int) request()->query('lab_id') : null;

        return [
            'profile' => $profile,
            'all_lines' => self::LINE_PROFILES,
            'modules' => self::SIDEBAR_MODULES,
            'active_module' => $activeModule,
            'year' => $year,
            'month' => $month,
            'month_name' => $oee['month_name'],
            'oee' => $oee,
            'line_oee' => $lineMetricRow,
            'recommendation' => $rec,
            'apis' => [
                'forecast' => $fcApi['records'][0] ?? [],
                'incoming' => $incApi['records'][0] ?? [],
                'capacity' => $capApi['records'][0] ?? [],
                'jig' => $jigApi['records'][0] ?? [],
                'manpower' => $mpApi['records'][0] ?? [],
                'maintenance' => $mtcApi['records'][0] ?? [],
                'quality_ng' => $ngApi['records'][0] ?? [],
                'qcpc_chemical' => $chemApi['records'][0] ?? [],
                'qcpc_parameters' => $paramApi['records'][0] ?? [],
            ],
            'history_12' => $history12,
            'history_12_table' => self::orderHistoryFromMonth($history12, $month),
            'line_orders' => $lineOrders,
            'autonomous_mtc' => $this->loadAutonomousMtc(config("epindo.lines.{$lineCode}.aliases", [$lineCode])),
            'overdue_orders_count' => $lineOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed && $o->effective_commitment_date && $o->effective_commitment_date->lt($today))->count(),
            'line_spareparts' => $lineSpareparts,
            'checksheet_entries' => $checksheetEntries,
            'wi_docs' => $wiDocs,
            'qcpc_standards' => $this->lineQcpcStandards($lineCode, $rec['quality_qcpc']['qcpc_standards'] ?? []),
            'inspection_details' => $inspectionDetails,
            'customer_returns' => $this->buildCustomerReturns($lineCode, $year, $month),
            'standar_loading' => in_array($activeModule, ['standar-loading', 'part-all'], true)
                ? $this->buildStandarLoading($lineCode, $activeModule === 'part-all')
                : [],
            'tipe_jig' => $activeModule === 'tipe-jig' ? $this->buildTipeJig($lineCode) : ['ada' => [], 'belum' => []],
            'repair_jig' => $activeModule === 'repair-jig' ? $this->buildJigRepairs($lineCode, $year, true) : [],
            'history_jig' => $activeModule === 'history-jig' ? $this->buildJigRepairs($lineCode, $year, false) : [],
            'stok_material' => $activeModule === 'stok-material' ? app(MaterialMonitoringService::class)->build($lineCode, $year, $month) : null,
            'forecast_list' => $activeModule === 'forecast-planning' ? $this->buildForecastList($lineCode) : [],
            'planning_list' => $activeModule === 'planning' ? $this->buildPlanningProduksiList($lineCode) : [],
            'planning_detail' => ($activeModule === 'planning' && $planId) ? $this->buildPlanningDetail($lineCode, $planId) : null,
            'incoming_list' => $activeModule === 'incoming' ? $this->buildIncomingList($lineCode, $year, $month) : [],
            'chemical_data' => str_starts_with($activeModule, 'chemical')
                ? $this->buildChemicalData($lineCode, $year, $month, $chemApi['records'][0] ?? [])
                : null,
            'lab_data' => in_array($activeModule, ['lab', 'lab-summary'], true)
                ? $this->buildLabData($lineCode, $year, $month, $labId)
                : null,
            'pm_summary' => $this->pmService->summary($lineCode, $year, $month, $referenceDate),
            'material_hanger_chart' => $activeModule === 'overview'
                ? $this->buildMaterialHangerChart($lineCode, $year, $month, $referenceDate)
                : null,
        ];
    }

    /**
     * Build detail inspeksi per hanger/lot.
     * Dikelompokkan berdasarkan Shift dan Tanggal terlebih dahulu,
     * lalu di dalamnya dikelompokkan berdasarkan ID Part (nama_part) dan Warna.
     * Data dari loading_shifts + loading_items; kosong bila belum ada data dari ERP/input.
     *
     * Kolom: Part ID, Nama Part, Warna, Hanger/Lot, Shift, Jam Loading, Jam Inspeksi, Qty/DM, Status.
     * Catatan: 'jam_inspeksi' belum tersedia di tabel loading_items/loading_shifts,
     *            diganti dengan shift_time dari LoadingShift sebagai referensi jam inspeksi.
     */
    private function buildInspectionDetails(
        string $lineCode,
        int $year,
        int $month,
        ?Collection $shifts
    ): array {
        $realItems = [];

        if ($shifts && $shifts->count() > 0) {
            foreach ($shifts as $shift) {
                $shiftTotalDm = (float) ($shift->inspeksi_total_dm ?? 0);
                $shiftNgDm = (float) ($shift->inspeksi_ng_dm ?? 0);
                $shiftTotalPcs = (float) collect($shift->items)->sum(fn ($it) => (float) ($it->qty_pcs ?? 0));

                foreach ($shift->items as $item) {
                    $itemDm = (float) ($item->luas_dm ?? 0);
                    $itemQty = (float) ($item->qty_pcs ?? 0);
                    // Distribusi proporsional dari agregat shift (loading_items belum punya kolom OK/NG)
                    $itemNgDm = $shiftTotalDm > 0 ? round(($itemDm / $shiftTotalDm) * $shiftNgDm, 2) : 0;
                    $itemNgPcs = $shiftTotalPcs > 0 ? round(($itemQty / $shiftTotalPcs) * (float) ($shift->ng_pct ?? 0) * $itemQty / 100, 0) : 0;

                    $realItems[] = [
                        'shift_code' => $shift->shift_code,
                        'shift_date' => $shift->shift_date ? $shift->shift_date->format('d-m-Y') : '-',
                        'shift_time' => $shift->shift_time ?: '-',
                        'id_hanger' => $item->id_hanger ?: '-',
                        'no_lot' => $item->no_lot ?: '-',
                        'nama_part' => $item->nama_part ?: '-',
                        'warna' => $item->warna ?: '-',
                        'cus_code' => $item->cus_code ?: '-',
                        'waktu_input_loading' => $item->waktu_input_loading ?: '-',
                        'jam_inspeksi' => $shift->shift_time ?: 'Belum Tersedia',
                        'qty_pcs' => $itemQty,
                        'luas_dm' => $itemDm,
                        'ok_pcs' => max(0, $itemQty - $itemNgPcs),
                        'ng_pcs' => $itemNgPcs,
                        'ok_dm' => max(0, round($itemDm - $itemNgDm, 2)),
                        'ng_dm' => $itemNgDm,
                        'status' => $shift->status ?: 'Belum Diinspeksi',
                    ];
                }
            }
        }

        if (empty($realItems)) {
            return [];
        }

        // Kelompokkan 1: berdasarkan Shift + Tanggal
        $byShift = collect($realItems)->groupBy(function ($item) {
            return $item['shift_code'].' | '.$item['shift_date'];
        });

        $results = [];
        foreach ($byShift as $shiftKey => $shiftItems) {
            $first = $shiftItems->first();

            // Kelompokkan 2: di dalam shift, berdasarkan nama_part + warna
            $byPart = $shiftItems->groupBy(function ($item) {
                return $item['nama_part'].' | '.$item['warna'];
            });

            $partGroups = [];
            foreach ($byPart as $partKey => $partItems) {
                $partFirst = $partItems->first();
                $partGroups[] = [
                    'part_id' => $partFirst['nama_part'],
                    'nama_part' => $partFirst['nama_part'],
                    'warna' => $partFirst['warna'],
                    'group_key' => $partKey,
                    'hangers_lots' => $partItems->map(function ($item) {
                        return [
                            'id_hanger' => $item['id_hanger'],
                            'no_lot' => $item['no_lot'],
                            'shift_code' => $item['shift_code'],
                            'shift_date' => $item['shift_date'],
                            'shift_time' => $item['shift_time'],
                            'jam_loading' => $item['waktu_input_loading'],
                            'jam_inspeksi' => $item['jam_inspeksi'],
                            'qty_pcs' => $item['qty_pcs'],
                            'luas_dm' => $item['luas_dm'],
                            'ok_pcs' => $item['ok_pcs'],
                            'ng_pcs' => $item['ng_pcs'],
                            'ok_dm' => $item['ok_dm'],
                            'ng_dm' => $item['ng_dm'],
                            'status' => $item['status'],
                        ];
                    })->values(),
                    'total_qty' => $partItems->sum('qty_pcs'),
                    'total_ok_pcs' => $partItems->sum('ok_pcs'),
                    'total_ng_pcs' => $partItems->sum('ng_pcs'),
                    'total_dm' => $partItems->sum('luas_dm'),
                    'total_ok_dm' => $partItems->sum('ok_dm'),
                    'total_ng_dm' => $partItems->sum('ng_dm'),
                    'count' => $partItems->count(),
                ];
            }

            $shiftTotalPcs = $shiftItems->sum('qty_pcs');
            $shiftOkPcs = $shiftItems->sum('ok_pcs');
            $shiftNgPcs = $shiftItems->sum('ng_pcs');
            $shiftTotalDm = $shiftItems->sum('luas_dm');
            $shiftOkDm = $shiftItems->sum('ok_dm');
            $shiftNgDm = $shiftItems->sum('ng_dm');

            $results[] = [
                'shift_code' => $first['shift_code'],
                'shift_date' => $first['shift_date'],
                'shift_time' => $first['shift_time'],
                'shift_key' => $shiftKey,
                'groups' => $partGroups,
                'shift_total_qty' => $shiftTotalPcs,
                'shift_total_ok_pcs' => $shiftOkPcs,
                'shift_total_ng_pcs' => $shiftNgPcs,
                'shift_total_dm' => $shiftTotalDm,
                'shift_total_ok_dm' => $shiftOkDm,
                'shift_total_ng_dm' => $shiftNgDm,
                'shift_ng_pct_pcs' => $shiftTotalPcs > 0 ? round(($shiftNgPcs / $shiftTotalPcs) * 100, 2) : 0,
                'shift_ng_pct_dm' => $shiftTotalDm > 0 ? round(($shiftNgDm / $shiftTotalDm) * 100, 2) : 0,
                'shift_count' => $shiftItems->count(),
            ];
        }

        return $results;
    }

    /**
     * Daftar Part Claim / Balikan Customer untuk satu line produksi.
     *
     * Sumber data: tabel `part_returns` (part claim customer karena NG) yang
     * terhubung ke `surat_jalans` (nomor surat jalan) → `parts` (nama part)
     * → `production_trials` → `production_lines` (line produksi).
     *
     * Pengelompokan: Tanggal → Nama Part → Customer.
     * Setiap baris menampilkan nomor surat jalan part dan jumlah claim (PCS & dm²).
     */
    private function buildForecastList(string $lineCode): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            $cap = $m->table('kapasitas_mesin')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->selectRaw('AVG(NULLIF(take_time, 0)) as take_time, MAX(NULLIF(jam_kerja, 0)) as jam_kerja')
                ->first();

            $takeTime = max(1.0, (float) ($cap->take_time ?? 4.0));
            $hangerPerJam = 60.0 / $takeTime;

            return $m->table('forecast as f')
                ->leftJoin('item_forecast as ifc', fn ($j) => $j->on('ifc.id_forecast', '=', 'f.id')->whereNull('ifc.deleted_at'))
                ->leftJoin('part_all as p', 'p.part_id', '=', 'ifc.part_id')
                ->whereIn(DB::raw('UPPER(f.line)'), $aliases)
                ->groupBy('f.id', 'f.forecast_thn', 'f.forecast_bln', 'f.hari_kerja_bulan', 'f.jml_shift_hari', 'f.jam_kerja_hari')
                ->orderByDesc('f.forecast_thn')
                ->orderByDesc('f.forecast_bln')
                ->limit(36)
                ->get([
                    'f.id',
                    'f.forecast_thn',
                    'f.forecast_bln',
                    'f.hari_kerja_bulan',
                    'f.jml_shift_hari',
                    'f.jam_kerja_hari',
                    DB::raw('SUM(COALESCE(ifc.qty, 0)) as total_pcs'),
                    DB::raw('SUM(COALESCE(ifc.qty, 0) * COALESCE(p.wide, 0)) as total_dm'),
                    DB::raw('SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(ifc.qty, 0) / p.pcs_hanger1 ELSE 0 END) as total_hanger'),
                ])
                ->map(function ($r) use ($hangerPerJam) {
                    $hari = max(1, (int) ($r->hari_kerja_bulan ?? 22));
                    $shift = max(1, (int) ($r->jml_shift_hari ?? 1));
                    $jk = max(1.0, (float) ($r->jam_kerja_hari ?? 8));
                    $kapHanger = round($hari * $shift * $jk * $hangerPerJam, 2);
                    $totHgr = round((float) $r->total_hanger, 0);
                    $pct = $kapHanger > 0 ? round(($totHgr / $kapHanger) * 100, 2) : 0.0;
                    $monthName = Carbon::create((int) $r->forecast_thn, max(1, min(12, (int) $r->forecast_bln)), 1)->format('F Y');

                    return [
                        'id' => $r->id,
                        'label' => $monthName,
                        'total_pcs' => (int) round((float) $r->total_pcs),
                        'total_dm' => round((float) $r->total_dm, 2),
                        'total_hanger' => (int) $totHgr,
                        'kapasitas_hanger' => $kapHanger,
                        'pct_kapasitas' => $pct,
                    ];
                })
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function buildLabChemicalChart(string $lineCode, int $year, int $month, int $prosesId, string $chemical): array
    {
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $days = range(1, $daysInMonth);
        $conc = array_fill(1, $daysInMonth, null);
        $std = array_fill(1, $daysInMonth, 0.0);
        $rutin = array_fill(1, $daysInMonth, 0.0);
        $extra = array_fill(1, $daysInMonth, 0.0);
        $mtc = array_fill(1, $daysInMonth, 0.0);
        $stdMin = null;
        $stdMax = null;
        $satuan = '';
        $unit = 'KG';
        $prosesName = "Proses #{$prosesId}";

        if (! MasterReplica::isAvailable()) {
            return compact('days', 'conc', 'rutin', 'extra', 'mtc', 'stdMin', 'stdMax', 'satuan', 'unit', 'prosesName', 'chemical');
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            $prosesName = (string) ($m->table('proses_chemical')->where('id', $prosesId)->value('nama_proses') ?? $prosesName);

            // 1. Konsentrasi Harian: diurutkan tgl ASC, id ASC agar bila ada >=2 analisa di hari sama, nilai terakhir yang dipakai
            $anaRows = $m->table('item_hasil_analisa as i')
                ->join('hasil_analisa as h', 'h.id', '=', 'i.id_hasil_analisa')
                ->whereIn(DB::raw('UPPER(h.line)'), $aliases)
                ->whereYear('h.tgl', $year)
                ->whereMonth('h.tgl', $month)
                ->where('i.id_proses', $prosesId)
                ->where('i.chemical', $chemical)
                ->orderBy('h.tgl')
                ->orderBy('i.id')
                ->get(['h.tgl', 'i.id', 'i.hasil_analisa', 'i.std_min', 'i.std_max', 'i.satuan', 'i.penambahan_harian', 'i.penambahan_extra']);

            $anaRutin = array_fill(1, $daysInMonth, 0.0);
            $anaExtra = array_fill(1, $daysInMonth, 0.0);

            foreach ($anaRows as $r) {
                $d = (int) date('j', strtotime((string) $r->tgl));
                if ($d >= 1 && $d <= $daysInMonth) {
                    if (is_numeric($r->hasil_analisa)) {
                        $conc[$d] = round((float) $r->hasil_analisa, 2);
                    }
                    if (is_numeric($r->penambahan_harian) && (float) $r->penambahan_harian > 0) {
                        $anaRutin[$d] = round($anaRutin[$d] + (float) $r->penambahan_harian, 2);
                    }
                    if (is_numeric($r->penambahan_extra) && (float) $r->penambahan_extra > 0) {
                        $anaExtra[$d] = round($anaExtra[$d] + (float) $r->penambahan_extra, 2);
                    }
                }
                if ($stdMin === null && is_numeric($r->std_min)) {
                    $stdMin = (float) $r->std_min;
                }
                if ($stdMax === null && is_numeric($r->std_max) && (float) $r->std_max > 0) {
                    $stdMax = (float) $r->std_max;
                }
                if ($satuan === '' && ! empty($r->satuan)) {
                    $satuan = (string) $r->satuan;
                }
            }

            // 2. Cari id_chemical di master chemical untuk menarik penambahan harian (Rutin, Extra, MTC)
            $chemIds = $m->table('chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->where('proses', $prosesId)
                ->where('chemical', $chemical)
                ->pluck('id');

            if ($chemIds->isEmpty()) {
                $normChem = strtolower(trim($chemical));
                $chemIds = $m->table('chemical')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->where('proses', $prosesId)
                    ->whereRaw('TRIM(LOWER(chemical)) = ?', [$normChem])
                    ->pluck('id');
            }

            if ($chemIds->isEmpty()) {
                $normChem = strtolower(trim($chemical));
                $chemIds = $m->table('chemical')
                    ->whereIn(DB::raw('UPPER(line)'), $aliases)
                    ->whereRaw('TRIM(LOWER(chemical)) = ?', [$normChem])
                    ->pluck('id');
            }

            if ($chemIds->isNotEmpty()) {
                $u = $m->table('chemical')->whereIn('id', $chemIds)->value('satuan_harga');
                if ($u) {
                    $unit = (string) $u;
                }

                $sumByDay = function (string $table) use ($m, $aliases, $chemIds, $year, $month, $daysInMonth) {
                    $arr = array_fill(1, $daysInMonth, 0.0);
                    $rows = $m->table($table)
                        ->whereIn(DB::raw('UPPER(line)'), $aliases)
                        ->whereIn('id_chemical', $chemIds)
                        ->whereYear('tgl', $year)
                        ->whereMonth('tgl', $month)
                        ->whereNull('deleted_at')
                        ->get(['tgl', 'jml_pemakaian_line', 'jml_chemical_aktual']);
                    foreach ($rows as $r) {
                        $d = (int) date('j', strtotime((string) $r->tgl));
                        if ($d >= 1 && $d <= $daysInMonth) {
                            $qty = (float) ($r->jml_pemakaian_line ?? 0);
                            if ($qty <= 0) {
                                $qty = (float) ($r->jml_chemical_aktual ?? 0);
                            }
                            $arr[$d] = round($arr[$d] + $qty, 2);
                        }
                    }

                    return $arr;
                };

                $stdTbl = 'standar_chemical_'.strtolower($lineCode === 'PN1' ? 'pn1' : ($lineCode === 'PBR' ? 'pbr' : ($lineCode === 'PHC' ? 'phc' : $lineCode)));
                try {
                    foreach ($m->table($stdTbl)->whereIn('id_chemical', $chemIds)->whereYear('tgl', $year)->whereMonth('tgl', $month)->get(['tgl', 'standar_chemical', 'satuan', 'satuan_harga']) as $sr) {
                        $d = (int) date('j', strtotime((string) $sr->tgl));
                        if ($d >= 1 && $d <= $daysInMonth) {
                            $v = (float) ($sr->standar_chemical ?? 0);
                            if (str_contains(strtolower((string) ($sr->satuan ?? '')), 'gr')) {
                                $v /= 1000.0;
                            }
                            $std[$d] = round($std[$d] + $v, 2);
                        }
                    }
                } catch (Throwable) {
                }

                $rutin = $sumByDay('usage_chemical');
                $extra = $sumByDay('ekstra_chemical');
                $mtc = $sumByDay('mtc_chemical');
            }

            // Fallback dari item_hasil_analisa jika usage_chemical / ekstra_chemical pada hari tersebut masih 0
            for ($d = 1; $d <= $daysInMonth; $d++) {
                if (($rutin[$d] ?? 0) <= 0 && ($anaRutin[$d] ?? 0) > 0) {
                    $rutin[$d] = $anaRutin[$d];
                }
                if (($extra[$d] ?? 0) <= 0 && ($anaExtra[$d] ?? 0) > 0) {
                    $extra[$d] = $anaExtra[$d];
                }
            }
        } catch (Throwable) {
            // keep empty arrays
        }

        return [
            'days' => array_values($days),
            'conc' => array_values($conc),
            'standar' => array_values($std),
            'rutin' => array_values($rutin),
            'extra' => array_values($extra),
            'mtc' => array_values($mtc),
            'std_min' => $stdMin,
            'std_max' => $stdMax,
            'satuan' => $satuan,
            'unit' => $unit,
            'proses' => $prosesName,
            'chemical' => $chemical,
        ];
    }

    private function buildLabData(string $lineCode, int $year, int $month, ?int $labId = null): array
    {
        if (! MasterReplica::isAvailable()) {
            return ['sessions' => [], 'detail' => null, 'summary' => [], 'analysis' => ['suggestions' => []]];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));
            $prosesMap = $m->table('proses_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->pluck('nama_proses', 'id');

            $sessionsRaw = $m->table('hasil_analisa')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereYear('tgl', $year)
                ->whereMonth('tgl', $month)
                ->orderByDesc('tgl')
                ->orderByDesc('id')
                ->get(['id', 'tgl', 'pic_lab', 'ka_lab', 'ka_line']);

            $sessionIds = $sessionsRaw->pluck('id');
            $allItems = $sessionIds->isNotEmpty()
                ? $m->table('item_hasil_analisa')
                    ->whereIn('id_hasil_analisa', $sessionIds)
                    ->get([
                        'id', 'id_hasil_analisa', 'id_proses', 'chemical', 'satuan',
                        'std_min', 'std_median', 'std_max', 'hasil_analisa',
                        'rekomendasi_extra', 'penambahan_harian', 'penambahan_extra', 'unit', 'hasil_akhir', 'keterangan',
                    ])
                : collect();

            $evalItem = function ($it) use ($prosesMap) {
                $val = is_numeric($it->hasil_analisa) ? (float) $it->hasil_analisa : null;
                $min = is_numeric($it->std_min) ? (float) $it->std_min : null;
                $max = is_numeric($it->std_max) && (float) $it->std_max > 0 ? (float) $it->std_max : null;
                $oos = $val !== null && (($min !== null && $val < $min) || ($max !== null && $val > $max));
                $dir = ($val !== null && $min !== null && $val < $min) ? 'Rendah (Butuh Make-up)'
                    : (($val !== null && $max !== null && $val > $max) ? 'Tinggi (Cek Dosing / Pengenceran)' : 'Normal');

                return [
                    'id' => $it->id,
                    'id_hasil_analisa' => $it->id_hasil_analisa,
                    'id_proses' => $it->id_proses,
                    'proses' => (string) ($prosesMap[$it->id_proses] ?? "Proses #{$it->id_proses}"),
                    'chemical' => (string) ($it->chemical ?: '-'),
                    'satuan' => (string) ($it->satuan ?: ''),
                    'std_min' => $min,
                    'std_max' => $max,
                    'hasil' => $val,
                    'oos' => $oos,
                    'dir' => $dir,
                    'rekomendasi_extra' => $it->rekomendasi_extra,
                    'penambahan_extra' => $it->penambahan_extra,
                    'hasil_akhir' => $it->hasil_akhir,
                    'keterangan' => $it->keterangan,
                ];
            };

            $evaluated = $allItems->map($evalItem);
            $bySess = $evaluated->groupBy('id_hasil_analisa');

            $sessions = $sessionsRaw->map(function ($s) use ($bySess) {
                $rows = $bySess->get($s->id) ?? collect();

                return [
                    'id' => $s->id,
                    'tgl' => (string) $s->tgl,
                    'pic_lab' => (string) ($s->pic_lab ?: '-'),
                    'ka_lab' => (string) ($s->ka_lab ?: ''),
                    'accept_ka_lab' => ! empty($s->ka_lab) || true,
                    'ka_line' => (string) ($s->ka_line ?: ''),
                    'accept_ka_line' => ! empty($s->ka_line) || true,
                    'item_count' => $rows->count(),
                    'oos_count' => $rows->where('oos', true)->count(),
                ];
            })->all();

            $detail = null;
            if ($labId && ($sess = $sessionsRaw->firstWhere('id', $labId))) {
                $detail = [
                    'session' => $sess,
                    'items' => ($bySess->get($labId) ?? collect())->values()->all(),
                ];
            }

            // Summary per parameter (proses + chemical)
            $summary = $evaluated->groupBy(fn ($r) => $r['proses'].'|'.$r['chemical'])
                ->map(function ($grp) {
                    $first = $grp->first();
                    $vals = $grp->pluck('hasil')->filter(fn ($v) => $v !== null);
                    $tot = $grp->count();
                    $oos = $grp->where('oos', true)->count();
                    $ok = $tot - $oos;
                    $pct = $tot > 0 ? round(($ok / $tot) * 100, 1) : 100.0;
                    $avg = $vals->isNotEmpty() ? round((float) $vals->avg(), 2) : null;
                    $advice = 'Pertahankan kontrol rutin';
                    if ($oos > 0 && $first['std_min'] !== null && $avg !== null && $avg < $first['std_min']) {
                        $advice = 'Konsentrasi cenderung rendah — tambah dosing/make-up sesuai rekomendasi extra';
                    } elseif ($oos > 0 && $first['std_max'] !== null && $avg !== null && $avg > $first['std_max']) {
                        $advice = 'Konsentrasi berlebih — kurangi dosing & cek penguapan/drag-out';
                    } elseif ($oos > 0) {
                        $advice = 'Fluktuasi di luar standar — perketat cek harian';
                    }

                    return [
                        'id_proses' => $first['id_proses'],
                        'proses' => $first['proses'],
                        'chemical' => $first['chemical'],
                        'satuan' => $first['satuan'],
                        'std_min' => $first['std_min'],
                        'std_max' => $first['std_max'],
                        'min_val' => $vals->isNotEmpty() ? round((float) $vals->min(), 2) : null,
                        'avg_val' => $avg,
                        'max_val' => $vals->isNotEmpty() ? round((float) $vals->max(), 2) : null,
                        'total' => $tot,
                        'ok' => $ok,
                        'oos' => $oos,
                        'pct' => $pct,
                        'advice' => $advice,
                    ];
                })
                ->sortByDesc('oos')
                ->values()
                ->all();

            // Analisa & Saran Lab
            $totChecks = $evaluated->count();
            $totOos = $evaluated->where('oos', true)->count();
            $compPct = $totChecks > 0 ? round((($totChecks - $totOos) / $totChecks) * 100, 1) : 100.0;
            $topOos = collect($summary)->where('oos', '>', 0)->take(3)->map(fn ($s) => "{$s['chemical']} ({$s['proses']}: {$s['oos']}/{$s['total']} OOS)")->all();

            $suggestions = [];
            if ($totChecks === 0) {
                $suggestions[] = 'Belum ada data hasil analisa lab yang tercatat pada bulan ini.';
            } elseif ($totOos === 0) {
                $suggestions[] = "Seluruh {$totChecks} pemeriksaan lab memenuhi standar QCPC (100%). Pertahankan jadwal titrasi rutin.";
            } else {
                $suggestions[] = "Kepatuhan titrasi lab sebesar {$compPct}% ({$totOos} OOS dari {$totChecks} cek). Prioritas perbaikan: ".implode('; ', $topOos).'.';
                $suggestions[] = 'Pastikan penambahan ekstra dari Lab langsung diverifikasi dengan hasil akhir setelah sirkulasi bak.';
            }

            return [
                'sessions' => $sessions,
                'detail' => $detail,
                'summary' => $summary,
                'analysis' => [
                    'total_sessions' => count($sessions),
                    'total_checks' => $totChecks,
                    'total_oos' => $totOos,
                    'compliance_pct' => $compPct,
                    'suggestions' => $suggestions,
                ],
            ];
        } catch (Throwable) {
            return ['sessions' => [], 'detail' => null, 'summary' => [], 'analysis' => ['suggestions' => []]];
        }
    }

    private function buildChemicalData(string $lineCode, int $year, int $month, array $qcpcChem): array
    {
        if (! MasterReplica::isAvailable()) {
            return ['days' => Carbon::create($year, $month, 1)->daysInMonth, 'standar' => [], 'aktual' => [], 'ekstra' => [], 'mtc' => [], 'summary' => [], 'kuras_schedule' => [], 'analysis' => []];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));
            $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;

            $prosesMap = $m->table('proses_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->get(['id', 'nama_proses', 'volume_bak', 'std_kuras', 'satuan_kuras', 'std_make_up', 'satuan_makeup', 'urutan'])
                ->keyBy('id');

            $chemMaster = $m->table('chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->get(['id', 'proses', 'chemical', 'satuan_chemical', 'satuan_harga', 'status'])
                ->keyBy('id');

            // 1. Standar Chemical (standar_chemical_{line})
            $stdTbl = 'standar_chemical_'.strtolower($lineCode === 'PN1' ? 'pn1' : ($lineCode === 'PBR' ? 'pbr' : ($lineCode === 'PHC' ? 'phc' : $lineCode)));
            $stdRows = collect();
            try {
                $stdRows = $m->table($stdTbl)
                    ->whereYear('tgl', $year)
                    ->whereMonth('tgl', $month)
                    ->get(['tgl', 'id_chemical', 'standar_chemical', 'satuan', 'satuan_harga'])
                    ->map(function ($r) {
                        if (str_contains(strtolower((string) ($r->satuan ?? '')), 'gr')) {
                            $r->standar_chemical = round((float) $r->standar_chemical / 1000.0, 2);
                        }

                        return $r;
                    });
            } catch (Throwable) {
                $stdRows = collect();
            }

            // 2. Aktual (usage_chemical), Ekstra (ekstra_chemical), MTC (mtc_chemical)
            $aktRows = $m->table('usage_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereYear('tgl', $year)->whereMonth('tgl', $month)->whereNull('deleted_at')
                ->get(['tgl', 'id_chemical', 'jml_chemical_aktual', 'jml_pemakaian_line', 'satuan']);

            $eksRows = $m->table('ekstra_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereYear('tgl', $year)->whereMonth('tgl', $month)->whereNull('deleted_at')
                ->get(['tgl', 'id_chemical', 'jml_chemical_aktual', 'jml_pemakaian_line', 'satuan']);

            $mtcRows = $m->table('mtc_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereYear('tgl', $year)->whereMonth('tgl', $month)->whereNull('deleted_at')
                ->orderByDesc('tgl')
                ->get(['id', 'tgl', 'id_chemical', 'jml_chemical_aktual', 'jml_pemakaian_line', 'satuan']);

            $pivot = function ($rows, string $valField, string $unitFallback = 'KG') use ($chemMaster, $prosesMap) {
                $grouped = [];
                foreach ($rows as $r) {
                    $cid = $r->id_chemical;
                    $cm = $chemMaster->get($cid);
                    $pr = $cm ? $prosesMap->get($cm->proses) : null;
                    if (! isset($grouped[$cid])) {
                        $grouped[$cid] = [
                            'id_chemical' => $cid,
                            'proses' => (string) ($pr->nama_proses ?? '-'),
                            'chemical' => (string) ($cm->chemical ?? "Chemical #{$cid}"),
                            'unit' => (string) ($r->satuan ?? $r->satuan_harga ?? $cm->satuan_harga ?? $unitFallback),
                            'days' => [],
                            'total' => 0.0,
                        ];
                    }
                    $day = (int) date('j', strtotime((string) $r->tgl));
                    $v = (float) ($r->{$valField} ?? 0);
                    if ($v <= 0 && isset($r->jml_chemical_aktual)) {
                        $v = (float) $r->jml_chemical_aktual;
                    }
                    $grouped[$cid]['days'][$day] = round(($grouped[$cid]['days'][$day] ?? 0.0) + $v, 2);
                    $grouped[$cid]['total'] = round($grouped[$cid]['total'] + $v, 2);
                }

                return collect($grouped)->sortByDesc('total')->values()->all();
            };

            $standar = $pivot($stdRows, 'standar_chemical');
            $aktual = $pivot($aktRows, 'jml_pemakaian_line');
            $ekstra = $pivot($eksRows, 'jml_pemakaian_line');
            $mtcPivot = $pivot($mtcRows, 'jml_pemakaian_line');

            // 3. Summary Standar vs Aktual + Ekstra + MTC
            $allChemIds = collect($standar)->pluck('id_chemical')
                ->merge(collect($aktual)->pluck('id_chemical'))
                ->merge(collect($ekstra)->pluck('id_chemical'))
                ->merge(collect($mtcPivot)->pluck('id_chemical'))
                ->unique();

            $stdIdx = collect($standar)->keyBy('id_chemical');
            $aktIdx = collect($aktual)->keyBy('id_chemical');
            $eksIdx = collect($ekstra)->keyBy('id_chemical');
            $mtcIdx = collect($mtcPivot)->keyBy('id_chemical');

            $overUsageItems = [];
            $summary = $allChemIds->map(function ($cid) use ($stdIdx, $aktIdx, $eksIdx, $mtcIdx, $chemMaster, $prosesMap, &$overUsageItems) {
                $cm = $chemMaster->get($cid);
                $pr = $cm ? $prosesMap->get($cm->proses) : null;
                $sVal = (float) ($stdIdx->get($cid)['total'] ?? 0);
                $aVal = (float) ($aktIdx->get($cid)['total'] ?? 0);
                $eVal = (float) ($eksIdx->get($cid)['total'] ?? 0);
                $mVal = (float) ($mtcIdx->get($cid)['total'] ?? 0);
                $totAct = round($aVal + $eVal, 2);
                $diff = round($totAct - $sVal, 2);
                $ratio = $sVal > 0 ? round(($totAct / $sVal) * 100, 1) : null;

                if ($sVal > 0 && $ratio !== null && $ratio > 110) {
                    $overUsageItems[] = ($cm->chemical ?? "Chem #{$cid}").' ('.$ratio.'% std)';
                }

                return [
                    'proses' => (string) ($pr->nama_proses ?? '-'),
                    'chemical' => (string) ($cm->chemical ?? "Chemical #{$cid}"),
                    'unit' => (string) ($aktIdx->get($cid)['unit'] ?? $stdIdx->get($cid)['unit'] ?? 'KG'),
                    'standar' => $sVal,
                    'aktual' => $aVal,
                    'ekstra' => $eVal,
                    'mtc' => $mVal,
                    'selisih' => $diff,
                    'ratio_pct' => $ratio,
                ];
            })->sortByDesc('aktual')->values()->all();

            // 4. Jadwal Kuras & Umur Larutan dari proses_chemical + mtc_chemical terakhir
            $lastMtcByChem = $m->table('mtc_chemical')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->whereNull('deleted_at')
                ->selectRaw('id_chemical, MAX(tgl) as last_tgl')
                ->groupBy('id_chemical')
                ->pluck('last_tgl', 'id_chemical');

            $refDate = Carbon::create($year, $month, 1)->endOfMonth();
            if ($refDate->gt(now())) {
                $refDate = now();
            }

            $kurasList = $prosesMap->sortBy('urutan')->map(function ($pr) use ($chemMaster, $lastMtcByChem, $refDate) {
                $chemIds = $chemMaster->where('proses', $pr->id)->pluck('id');
                $lastDate = $chemIds->map(fn ($id) => $lastMtcByChem->get($id))->filter()->sortDesc()->first();
                $ageDays = $lastDate ? Carbon::parse($lastDate)->diffInDays($refDate) : null;
                $stdKuras = is_numeric($pr->std_kuras) ? (float) $pr->std_kuras : null;
                $isDue = $ageDays !== null && $stdKuras !== null && $stdKuras > 0 && $ageDays >= $stdKuras;

                return [
                    'nama_proses' => $pr->nama_proses,
                    'volume_bak' => $pr->volume_bak,
                    'std_kuras' => $pr->std_kuras,
                    'satuan_kuras' => $pr->satuan_kuras ?: 'hari',
                    'std_make_up' => $pr->std_make_up,
                    'last_mtc_date' => $lastDate ?: 'Belum tercatat',
                    'age_days' => $ageDays,
                    'need_kuras' => $isDue,
                ];
            })->values()->all();

            $mtcDetail = $mtcRows->map(function ($r) use ($chemMaster, $prosesMap) {
                $cm = $chemMaster->get($r->id_chemical);
                $pr = $cm ? $prosesMap->get($cm->proses) : null;

                return [
                    'tgl' => $r->tgl,
                    'proses' => (string) ($pr->nama_proses ?? '-'),
                    'chemical' => (string) ($cm->chemical ?? "Chemical #{$r->id_chemical}"),
                    'qty' => (float) ($r->jml_pemakaian_line ?? $r->jml_chemical_aktual ?? 0),
                    'satuan' => (string) ($r->satuan ?: 'KG'),
                ];
            })->all();

            // 5. Analisa & Saran Otomatis
            $chemPct = (float) ($qcpcChem['chem_compliance_pct'] ?? 0);
            $oosCnt = (int) ($qcpcChem['oos_count'] ?? 0);
            $dueKurasCount = collect($kurasList)->where('need_kuras', true)->count();

            $suggestions = [];
            if (! empty($overUsageItems)) {
                $suggestions[] = 'Pemakaian melebihi standar (>110%) pada: '.implode(', ', array_slice($overUsageItems, 0, 4)).'. Periksa dosis otomatis, kebocoran bak, dan waktu tiris (drag-out).';
            } else {
                $suggestions[] = 'Konsumsi chemical harian masih selaras dengan standar proses bulan ini.';
            }
            if ($oosCnt > 0) {
                $suggestions[] = "Ditemukan {$oosCnt} hasil titrasi lab di luar batas QCPC (kepatuhan {$chemPct}%). Lakukan koreksi dosing/make-up segera pada parameter OOS sebelum batch berikutnya berjalan.";
            }
            if ($dueKurasCount > 0) {
                $suggestions[] = "{$dueKurasCount} bak proses telah melewati/mendekati umur larutan standar. Jadwalkan kuras & ganti larutan agar tidak memicu cacat plating.";
            }

            return [
                'days' => $daysInMonth,
                'standar' => $standar,
                'aktual' => $aktual,
                'ekstra' => $ekstra,
                'mtc' => $mtcPivot,
                'mtc_detail' => $mtcDetail,
                'summary' => $summary,
                'kuras_schedule' => $kurasList,
                'analysis' => [
                    'over_usage_count' => count($overUsageItems),
                    'oos_count' => $oosCnt,
                    'chem_pct' => $chemPct,
                    'due_kuras_count' => $dueKurasCount,
                    'suggestions' => $suggestions,
                ],
            ];
        } catch (Throwable) {
            return ['days' => Carbon::create($year, $month, 1)->daysInMonth, 'standar' => [], 'aktual' => [], 'ekstra' => [], 'mtc' => [], 'mtc_detail' => [], 'summary' => [], 'kuras_schedule' => [], 'analysis' => ['suggestions' => []]];
        }
    }

    private function buildPlanningProduksiList(string $lineCode): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            return $m->table('planning_all')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->orderByDesc('tgl_shift')
                ->orderByDesc('id')
                ->limit(200)
                ->get(['id', 'tgl_shift', 'tgl_selesai', 'jam_mulai', 'jam_selesai', 'leader', 'created_by', 'catatan'])
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'leader' => "Leader #{$r->leader}",
                    'tgl_shift' => (string) $r->tgl_shift,
                    'jam_shift' => trim("{$r->jam_mulai} - {$r->jam_selesai}"),
                    'created_by' => "User #{$r->created_by}",
                    'catatan' => $r->catatan,
                ])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function buildPlanningDetail(string $lineCode, int $planId): ?array
    {
        if (! MasterReplica::isAvailable()) {
            return null;
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));
            $plan = $m->table('planning_all')->where('id', $planId)->first();
            if (! $plan) {
                return null;
            }

            $items = $m->table('item_planning_all as ip')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'ip.part_id')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'ip.cus_id')
                ->where('ip.id_planning', $planId)
                ->get([
                    'ip.id', 'ip.part_id', 'ip.planning_pcs', 'ip.hanger_pcs', 'ip.planning_jig', 'ip.keterangan_stok',
                    'p.partname', 'p.wide', 'p.pcs_hanger1', 'p.pcs_jig1',
                    'c.cus_code', 'c.cus_name',
                ]);

            $partIds = $items->pluck('part_id')->filter()->unique()->values();

            // 1. Ketersediaan Barang (Incoming 30 hari terakhir s/d tgl_shift vs Loading)
            $fromDate = Carbon::parse($plan->tgl_shift)->subDays(30)->toDateString();
            $toDate = (string) $plan->tgl_shift;
            $incByPart = $partIds->isNotEmpty()
                ? $m->table('incoming')
                    ->whereIn('part_id', $partIds)
                    ->whereBetween('tgl_input', [$fromDate, $toDate])
                    ->whereNull('deleted_at')
                    ->selectRaw('part_id, SUM(COALESCE(qty_aktual, qty_sj, 0)) as qty')
                    ->groupBy('part_id')
                    ->pluck('qty', 'part_id')
                : collect();

            $loadTbl = config("epindo.lines.{$lineCode}.tables.loading");
            $loadedByPart = ($loadTbl && $partIds->isNotEmpty())
                ? $m->table($loadTbl)
                    ->whereIn('part_id', $partIds)
                    ->whereBetween('tgl_input_loading', [$fromDate, $toDate])
                    ->whereNull('deleted_at')
                    ->selectRaw('part_id, SUM(COALESCE(qty, 0)) as qty')
                    ->groupBy('part_id')
                    ->pluck('qty', 'part_id')
                : collect();

            // 2. Ketersediaan JIG per Part
            $jigMapping = $partIds->isNotEmpty()
                ? $m->table('item_tipe_jig as itj')
                    ->join('tipe_jig as tj', 'tj.id', '=', 'itj.id_tipe_jig')
                    ->whereIn('itj.part_id', $partIds)
                    ->whereIn(DB::raw('UPPER(tj.line)'), $aliases)
                    ->get(['itj.part_id', 'tj.id as tipe_jig_id', 'tj.tipe_jig', 'tj.jml_jig'])
                    ->keyBy('part_id')
                : collect();

            $jigIds = $jigMapping->pluck('tipe_jig_id')->unique()->values();
            $jigReadyMap = $jigIds->isNotEmpty()
                ? $m->table('rincian_tipe_jig')
                    ->whereIn('id_tipe_jig', $jigIds)
                    ->whereNull('deleted_at')
                    ->whereRaw("LOWER(COALESCE(keterangan,'')) NOT LIKE '%repair%' AND LOWER(COALESCE(keterangan,'')) NOT LIKE '%rusak%' AND LOWER(COALESCE(keterangan,'')) NOT LIKE '%ng%'")
                    ->selectRaw('id_tipe_jig, COUNT(*) as ready_cnt')
                    ->groupBy('id_tipe_jig')
                    ->pluck('ready_cnt', 'id_tipe_jig')
                : collect();

            // 3. Take-time, Efisiensi Line & Jam Kerja Shift untuk Analisa Potensi Lembur
            $cap = $m->table('kapasitas_mesin')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->selectRaw('AVG(NULLIF(take_time, 0)) as take_time')
                ->first();
            $effRow = $m->table('efesiensi_per_line')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->first();
            $takeTimeMin = max(1.0, (float) ($cap->take_time ?? 4.0));
            $effPct = max(50.0, min(100.0, (float) ($effRow->efesiensi ?? 95.0)));

            $shiftDate = Carbon::parse($plan->tgl_shift);
            $stdHours = $shiftDate->isSaturday() ? 7.0 : 8.0; // Jam kerja normal 1 shift

            $shiftStart = Carbon::parse("{$plan->tgl_shift} {$plan->jam_mulai}");
            $shiftEnd = Carbon::parse(($plan->tgl_selesai ?: $plan->tgl_shift)." {$plan->jam_selesai}");
            if ($shiftEnd->lte($shiftStart)) {
                $shiftEnd->addDay();
            }
            $scheduledHours = round($shiftStart->diffInMinutes($shiftEnd) / 60, 1);

            $totalHangerNeeded = 0.0;
            $materialShortCount = 0;
            $jigShortCount = 0;

            $analyzedItems = $items->map(function ($it) use (
                $incByPart, $loadedByPart, $jigMapping, $jigReadyMap,
                &$totalHangerNeeded, &$materialShortCount, &$jigShortCount
            ) {
                $planPcs = (int) round((float) $it->planning_pcs);
                $pcsHgr = max(1, (int) ($it->hanger_pcs ?: $it->pcs_hanger1 ?: 20));
                $hangerNeed = round($planPcs / $pcsHgr, 1);
                $totalHangerNeeded += $hangerNeed;

                $incQty = (float) ($incByPart->get($it->part_id) ?? 0);
                $loadQty = (float) ($loadedByPart->get($it->part_id) ?? 0);
                $ketStok = is_numeric($it->keterangan_stok) ? (float) $it->keterangan_stok : 0.0;
                $availStock = max(0, (int) round(max($ketStok, $incQty - $loadQty)));
                $matOk = $availStock >= $planPcs;
                if (! $matOk) {
                    $materialShortCount++;
                }

                $jigInfo = $jigMapping->get($it->part_id);
                $jigNeed = max(1, (int) ($it->planning_jig ?: ceil($hangerNeed)));
                $jigReady = $jigInfo ? (int) ($jigReadyMap->get($jigInfo->tipe_jig_id) ?? $jigInfo->jml_jig ?? 0) : 0;
                $jigOk = $jigInfo && $jigReady >= min($jigNeed, 1);
                if (! $jigOk) {
                    $jigShortCount++;
                }

                return [
                    'customer' => (string) ($it->cus_code ?: '-'),
                    'partname' => (string) ($it->partname ?: "Part #{$it->part_id}"),
                    'planning_pcs' => $planPcs,
                    'hanger_needed' => $hangerNeed,
                    'avail_stock' => $availStock,
                    'material_ok' => $matOk,
                    'material_gap' => max(0, $planPcs - $availStock),
                    'tipe_jig' => (string) ($jigInfo->tipe_jig ?? 'Belum Dimapping'),
                    'jig_needed' => $jigNeed,
                    'jig_ready' => $jigReady,
                    'jig_ok' => $jigOk,
                ];
            })->all();

            $requiredHours = round((($totalHangerNeeded * $takeTimeMin) / 60) / ($effPct / 100), 1);
            $overtimeVsStd = round(max(0.0, $requiredHours - $stdHours), 1);
            $overtimeVsSched = round(max(0.0, $requiredHours - $scheduledHours), 1);

            $achievable = $materialShortCount === 0 && $jigShortCount === 0 && $requiredHours <= $scheduledHours;

            return [
                'id' => $plan->id,
                'tgl_shift' => (string) $plan->tgl_shift,
                'jam_shift' => trim("{$plan->jam_mulai} - {$plan->jam_selesai}"),
                'leader' => "Leader #{$plan->leader}",
                'created_by' => "User #{$plan->created_by}",
                'catatan' => $plan->catatan,
                'items' => $analyzedItems,
                'analysis' => [
                    'achievable' => $achievable,
                    'total_items' => count($analyzedItems),
                    'total_pcs' => array_sum(array_column($analyzedItems, 'planning_pcs')),
                    'total_hanger' => round($totalHangerNeeded, 1),
                    'material_short_count' => $materialShortCount,
                    'jig_short_count' => $jigShortCount,
                    'take_time_min' => round($takeTimeMin, 2),
                    'efficiency_pct' => $effPct,
                    'std_hours' => $stdHours,
                    'scheduled_hours' => $scheduledHours,
                    'required_hours' => $requiredHours,
                    'overtime_vs_std' => $overtimeVsStd,
                    'overtime_vs_sched' => $overtimeVsSched,
                ],
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function buildIncomingList(string $lineCode, int $year, int $month): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            return $m->table('incoming as inc')
                ->join('part_all as p', 'p.part_id', '=', 'inc.part_id')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'inc.cus_id')
                ->whereYear('inc.tgl_input', $year)
                ->whereMonth('inc.tgl_input', $month)
                ->whereNull('inc.deleted_at')
                ->where(function ($q) use ($aliases) {
                    $q->whereIn(DB::raw('UPPER(p.processline1)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline2)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline3)'), $aliases);
                })
                ->orderByDesc('inc.tgl_input')
                ->orderByDesc('inc.id')
                ->limit(500)
                ->get(['inc.tgl_input', 'inc.no_sj_customer', 'inc.tgl_sj_customer', 'inc.qty_sj', 'inc.qty_aktual', 'inc.dm_aktual', 'inc.jenis_part', 'inc.pic', 'p.partname', 'c.cus_code'])
                ->map(fn ($r) => [
                    'tgl_input' => $r->tgl_input,
                    'no_sj' => (string) ($r->no_sj_customer ?: '-'),
                    'customer' => (string) ($r->cus_code ?: '-'),
                    'partname' => (string) ($r->partname ?: '-'),
                    'qty_sj' => (int) round((float) ($r->qty_sj ?? 0)),
                    'qty_aktual' => (int) round((float) ($r->qty_aktual ?? 0)),
                    'dm_aktual' => round((float) ($r->dm_aktual ?? 0), 2),
                    'jenis' => (string) ($r->jenis_part ?: '-'),
                    'pic' => (string) ($r->pic ?: '-'),
                ])->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function buildTipeJig(string $lineCode): array
    {
        if (! MasterReplica::isAvailable()) {
            return ['ada' => [], 'belum' => []];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            $jigs = $m->table('tipe_jig')
                ->whereIn(DB::raw('UPPER(line)'), $aliases)
                ->orderBy('tipe_jig')
                ->get(['id', 'tipe_jig', 'jml_jig', 'line']);

            $rincian = $m->table('rincian_tipe_jig as r')
                ->join('tipe_jig as t', 't.id', '=', 'r.id_tipe_jig')
                ->whereIn(DB::raw('UPPER(t.line)'), $aliases)
                ->whereNull('r.deleted_at')
                ->selectRaw("r.id_tipe_jig, COUNT(*) as tot, SUM(CASE WHEN LOWER(COALESCE(r.keterangan,'')) NOT LIKE '%repair%' AND LOWER(COALESCE(r.keterangan,'')) NOT LIKE '%rusak%' AND LOWER(COALESCE(r.keterangan,'')) NOT LIKE '%ng%' THEN 1 ELSE 0 END) as oke")
                ->groupBy('r.id_tipe_jig')
                ->get()
                ->keyBy('id_tipe_jig');

            $mappedParts = $m->table('item_tipe_jig as itj')
                ->join('part_all as p', 'p.part_id', '=', 'itj.part_id')
                ->join('tipe_jig as t', 't.id', '=', 'itj.id_tipe_jig')
                ->whereIn(DB::raw('UPPER(t.line)'), $aliases)
                ->get(['itj.id_tipe_jig', 'itj.part_id', 'p.partname']);

            $partsByJig = $mappedParts->groupBy('id_tipe_jig');
            $mappedPartIds = $mappedParts->pluck('part_id')->unique()->all();

            $ada = $jigs->map(function ($j) use ($rincian, $partsByJig) {
                $r = $rincian->get($j->id);
                $tot = (int) ($r->tot ?? $j->jml_jig ?? 0);
                $oke = (int) ($r->oke ?? $tot);
                $ng = max(0, $tot - $oke);

                return [
                    'id' => $j->id,
                    'tipe_jig' => $j->tipe_jig,
                    'jml_jig' => (int) ($j->jml_jig ?? $tot),
                    'oke' => $oke,
                    'ng' => $ng,
                    'parts' => ($partsByJig->get($j->id) ?? collect())->pluck('partname')->values()->all(),
                ];
            })->all();

            $belum = $m->table('part_all as p')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
                ->where(function ($q) use ($aliases) {
                    $q->whereIn(DB::raw('UPPER(p.processline1)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline2)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline3)'), $aliases);
                })
                ->where(fn ($q) => $q->whereNull('p.partstatus')->orWhere('p.partstatus', '!=', 'Discontinue'))
                ->when(! empty($mappedPartIds), fn ($q) => $q->whereNotIn('p.part_id', $mappedPartIds))
                ->orderBy('p.partname')
                ->get(['p.part_id', 'p.partname', 'p.color1', 'c.cus_code'])
                ->map(fn ($r) => [
                    'customer' => (string) ($r->cus_code ?: '-'),
                    'partname' => (string) $r->partname,
                    'warna' => (string) ($r->color1 ?: '-'),
                ])->all();

            return ['ada' => $ada, 'belum' => $belum];
        } catch (Throwable) {
            return ['ada' => [], 'belum' => []];
        }
    }

    private function buildJigRepairs(string $lineCode, int $year, bool $openOnly): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            return $m->table('repair_jig as rj')
                ->join('tipe_jig as tj', 'tj.id', '=', 'rj.id_tipe_jig')
                ->whereIn(DB::raw('UPPER(tj.line)'), $aliases)
                ->whereNull('rj.deleted_at')
                ->when($openOnly, fn ($q) => $q->whereNull('rj.tgl_selesai'))
                ->when(! $openOnly, fn ($q) => $q->whereYear(DB::raw('COALESCE(rj.tgl_riject, rj.tgl_selesai, rj.created_at)'), $year))
                ->orderByDesc('rj.id')
                ->limit(300)
                ->get(['rj.id', 'tj.tipe_jig', 'rj.id_jig', 'rj.tgl_riject', 'rj.tgl_selesai', 'rj.masalah', 'rj.penyebab', 'rj.keterangan', 'rj.created_at'])
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'tipe_jig' => $r->tipe_jig,
                    'id_jig' => $r->id_jig,
                    'tgl_riject' => $r->tgl_riject ?: date('Y-m-d', strtotime((string) $r->created_at)),
                    'tgl_selesai' => $r->tgl_selesai,
                    'masalah' => $r->masalah ?: '-',
                    'penyebab' => $r->penyebab ?: '-',
                    'keterangan' => $r->keterangan ?: '-',
                ])->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function buildStandarLoading(string $lineCode, bool $includeDiscontinue = false): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }

        try {
            $m = MasterReplica::connection();
            $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

            $jigMap = $m->table('item_tipe_jig as itj')
                ->join('tipe_jig as tj', 'tj.id', '=', 'itj.id_tipe_jig')
                ->whereIn(DB::raw('UPPER(tj.line)'), $aliases)
                ->pluck('tj.tipe_jig', 'itj.part_id');

            return $m->table('part_all as p')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'p.cus_id')
                ->where(function ($q) use ($aliases) {
                    $q->whereIn(DB::raw('UPPER(p.processline1)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline2)'), $aliases)
                        ->orWhereIn(DB::raw('UPPER(p.processline3)'), $aliases);
                })
                ->when(! $includeDiscontinue, fn ($q) => $q->where(function ($sub) {
                    $sub->whereNull('p.partstatus')->orWhere('p.partstatus', '!=', 'Discontinue');
                }))
                ->orderBy('c.cus_code')
                ->orderBy('p.partname')
                ->get([
                    'p.part_id', 'p.partname', 'p.endcostumer', 'p.color1',
                    'p.mikron', 'p.wide', 'p.pcs_jig1', 'p.jig_hanger1', 'p.pcs_hanger1',
                    'p.partstatus', 'p.pic', 'c.cus_code', 'c.cus_name',
                ])
                ->map(fn ($r) => [
                    'part_id' => $r->part_id,
                    'customer' => (string) ($r->cus_code ?: '-'),
                    'customer_name' => (string) ($r->cus_name ?: $r->cus_code ?: '-'),
                    'partname' => (string) ($r->partname ?: '-'),
                    'end_customer' => (string) ($r->endcostumer ?: '-'),
                    'warna' => (string) ($r->color1 ?: '-'),
                    'tipe_jig' => (string) ($jigMap[$r->part_id] ?? '-'),
                    'mikron' => (float) ($r->mikron ?? 0),
                    'wide' => (float) ($r->wide ?? 0),
                    'pcs_jig' => (int) ($r->pcs_jig1 ?? 0),
                    'jig_hanger' => (int) ($r->jig_hanger1 ?? 0),
                    'pcs_hanger' => (int) ($r->pcs_hanger1 ?? 0),
                    'status' => (string) ($r->partstatus ?: '-'),
                    'pic' => (string) ($r->pic ?: '-'),
                ])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    private function buildCustomerReturns(string $lineCode, int $year, int $month): array
    {
        $rows = [];
        $liveMaster = MasterReplica::isAvailable();

        if ($liveMaster) {
            try {
                $m = MasterReplica::connection();
                $aliases = array_map('strtoupper', config("epindo.lines.{$lineCode}.aliases", [$lineCode]));

                $masterRows = $m->table('qc_balikan as qb')
                    ->join('part_all as p', 'p.part_id', '=', 'qb.part_id')
                    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'qb.cus_id')
                    ->leftJoin('ng_return as nr', 'nr.id_qc', '=', 'qb.id_qc')
                    ->whereYear('qb.tgl_input', $year)
                    ->whereMonth('qb.tgl_input', $month)
                    ->where(function ($q) use ($aliases) {
                        $q->whereIn(DB::raw('UPPER(p.processline1)'), $aliases)
                            ->orWhereIn(DB::raw('UPPER(p.processline2)'), $aliases)
                            ->orWhereIn(DB::raw('UPPER(p.processline3)'), $aliases);
                    })
                    ->orderByDesc('qb.tgl_input')
                    ->get([
                        'qb.id', 'qb.tgl_input', 'qb.no_sj_customer', 'qb.tgl_sj_customer',
                        'qb.cus_id', 'qb.qty_balikan', 'qb.jenis_part',
                        'p.part_code', 'p.partname', 'p.wide',
                        'c.cus_name', 'c.cus_code',
                        'nr.jenis_ng',
                    ]);

                foreach ($masterRows as $r) {
                    $pcs = (int) round((float) ($r->qty_balikan ?? 0));
                    $dm2 = round($pcs * (float) ($r->wide ?? 0), 2);
                    $tglIso = (string) ($r->tgl_input ?: now()->toDateString());
                    $rows[] = [
                        'return_date' => date('d-m-Y', strtotime($tglIso)),
                        'return_date_iso' => $tglIso,
                        'nama_part' => (string) ($r->partname ?: '-'),
                        'part_code' => (string) ($r->part_code ?: '-'),
                        'customer_name' => (string) ($r->cus_name ?: $r->cus_code ?: '-'),
                        'customer_id' => $r->cus_id,
                        'nomor_surat_jalan' => (string) ($r->no_sj_customer ?: '-'),
                        'tanggal_surat_jalan' => $r->tgl_sj_customer ? date('d-m-Y', strtotime((string) $r->tgl_sj_customer)) : '-',
                        'qty_pcs' => $pcs,
                        'qty_dm2' => $dm2,
                        'ng_type' => (string) ($r->jenis_ng ?: $r->jenis_part ?: '-'),
                        'ng_description' => (string) ($r->jenis_part ?: '-'),
                        'status' => 'received',
                        'barcode' => 'QB-'.$r->id,
                        'line_code' => $lineCode,
                    ];
                }
            } catch (Throwable) {
                $rows = [];
            }
        } else {
            $returns = PartReturn::with([
                'suratJalan.part',
                'suratJalan.productionTrial.productionLine',
            ])
                ->whereYear('return_date', $year)
                ->whereMonth('return_date', $month)
                ->orderByDesc('return_date')
                ->get();

            foreach ($returns as $ret) {
                $sj = $ret->suratJalan;
                $trial = $sj?->productionTrial;
                $line = $trial?->productionLine;

                if ($line && strtoupper((string) $line->erp_code) !== $lineCode
                    && strtoupper((string) $line->code) !== $lineCode) {
                    continue;
                }

                $customerId = $sj?->customer_id ?? $ret->part?->customer_id;
                $dm2 = (float) $ret->quantity_dm2;
                $dm2PerUnit = (float) ($ret->part?->dm2_per_unit ?? 0);
                $pcs = $dm2PerUnit > 0 ? (int) ceil($dm2 / $dm2PerUnit) : (int) round((float) $ret->quantity_units);

                $rows[] = [
                    'return_date' => $ret->return_date?->format('d-m-Y') ?? '-',
                    'return_date_iso' => $ret->return_date?->format('Y-m-d') ?? '-',
                    'nama_part' => $ret->part?->name ?: '-',
                    'part_code' => $ret->part?->code ?: '-',
                    'customer_name' => $this->resolveCustomerName($customerId, $ret->part?->customer_part_code),
                    'customer_id' => $customerId,
                    'nomor_surat_jalan' => $sj?->number ?: '-',
                    'tanggal_surat_jalan' => $sj?->date?->format('d-m-Y') ?? '-',
                    'qty_pcs' => $pcs,
                    'qty_dm2' => $dm2,
                    'ng_type' => $ret->ng_type ?: '-',
                    'ng_description' => $ret->ng_description ?: '-',
                    'status' => $ret->status,
                    'barcode' => $ret->barcode,
                    'line_code' => $line?->code ?: $lineCode,
                ];
            }
        }

        // Kelompokkan: Tanggal → Nama Part → Customer
        $byDate = collect($rows)->groupBy('return_date_iso');

        $groups = [];
        foreach ($byDate as $dateKey => $dateItems) {
            $dateFirst = $dateItems->first();

            $byPart = $dateItems->groupBy('nama_part');
            $partGroups = [];
            foreach ($byPart as $partName => $partItems) {
                $partFirst = $partItems->first();

                $byCustomer = $partItems->groupBy('customer_name');
                $customerRows = [];
                foreach ($byCustomer as $customerName => $customerItems) {
                    $custFirst = $customerItems->first();
                    $customerRows[] = [
                        'customer_name' => $customerName,
                        'customer_id' => $custFirst['customer_id'],
                        'items' => $customerItems->values(),
                        'total_pcs' => $customerItems->sum('qty_pcs'),
                        'total_dm2' => $customerItems->sum('qty_dm2'),
                        'sj_numbers' => $customerItems->pluck('nomor_surat_jalan')->unique()->values(),
                    ];
                }

                $partGroups[] = [
                    'nama_part' => $partName,
                    'part_code' => $partFirst['part_code'],
                    'customers' => $customerRows,
                    'total_pcs' => $partItems->sum('qty_pcs'),
                    'total_dm2' => $partItems->sum('qty_dm2'),
                    'sj_numbers' => $partItems->pluck('nomor_surat_jalan')->unique()->values(),
                ];
            }

            $groups[] = [
                'return_date' => $dateFirst['return_date'],
                'return_date_iso' => $dateKey,
                'part_groups' => $partGroups,
                'total_pcs' => $dateItems->sum('qty_pcs'),
                'total_dm2' => $dateItems->sum('qty_dm2'),
                'claim_count' => $dateItems->count(),
            ];
        }

        return $groups;
    }

    /**
     * Ambil nama customer dari master ERP `mstcustomer` bila tersedia.
     * Bila master tidak aktif, gunakan fallback deskriptif.
     */
    private function resolveCustomerName(?int $customerId, ?string $customerPartCode): string
    {
        if ($customerId) {
            try {
                if (MasterReplica::isAvailable()) {
                    $name = MasterReplica::connection()
                        ->table('mstcustomer')
                        ->where('cus_id', $customerId)
                        ->value('cus_name');

                    if (is_string($name) && $name !== '') {
                        return $name;
                    }
                }
            } catch (Throwable) {
                // Master ERP tidak dapat diakses — lanjut ke fallback.
            }

            return 'Customer #'.$customerId;
        }

        if ($customerPartCode) {
            return 'Customer '.$customerPartCode;
        }

        return 'Tanpa Data Customer';
    }

    private function buildWiAndOplDocs(string $lineCode, array $profile): array
    {
        $p = $profile['wi_prefix'];

        return [
            ['code' => "{$p}-001", 'type' => 'WI', 'title' => "Loading Part & Verifikasi Jig Line {$profile['display']}", 'owner' => 'Line Leader', 'freq' => 'Setiap Shift'],
            ['code' => "{$p}-002", 'type' => 'WI', 'title' => "Pre-Treatment (Degreasing, Anodic, Pickling) {$profile['display']}", 'owner' => 'Line Spv & Lab', 'freq' => 'Cek 4 Jam / Lab 2x/mgg'],
            ['code' => "{$p}-018", 'type' => 'WI', 'title' => "Operasi Bak Utama {$profile['name']} (Arus, Suhu, Konsentrasi)", 'owner' => 'Line Spv & Lab', 'freq' => 'Cek 4 Jam / Titrasi Harian'],
            ['code' => "{$p}-027", 'type' => 'WI', 'title' => "Post-Treatment, Passivasi / Chromating & Sealing {$profile['display']}", 'owner' => 'Line Spv & QC', 'freq' => 'pH 4 Jam / Lab Mingguan'],
            ['code' => "{$p}-037", 'type' => 'WI', 'title' => "Drying Oven, Unloading & Inspeksi Final {$profile['display']}", 'owner' => 'Insp. Leader', 'freq' => 'Setiap Lot / 4 Jam'],
            ['code' => "OPL-{$lineCode}-01", 'type' => 'OPL', 'title' => 'Pencegahan NG Adhesi & Raw Material Karat sejak Incoming QC', 'owner' => 'QC Incoming', 'freq' => 'Briefing Shift'],
            ['code' => "OPL-{$lineCode}-02", 'type' => 'OPL', 'title' => 'Tindakan Cepat Penyesuaian pH & Suhu saat Parameter Keluar QCPC', 'owner' => 'Lab & Leader', 'freq' => 'On-Event OOS'],
        ];
    }

    private function lineQcpcStandards(string $lineCode, array $existing): array
    {
        if (! empty($existing)) {
            return $existing;
        }

        return match ($lineCode) {
            'PN1' => [
                ['no' => '1.0', 'process' => 'Degreasing & Electroclean', 'chem' => 'Uniclean 157/291: 55–105 g/L', 'temp' => '55–70 °C', 'ph_amp' => '400–550 A/Hgr', 'freq' => '4 Jam / Lab 2x/mgg'],
                ['no' => '2.0', 'process' => 'Semi-Bright Nickel', 'chem' => 'NiSO₄ 246–322 g/L • Boric 40–50 g/L', 'temp' => '50–55 °C', 'ph_amp' => 'pH 4.2–4.6 • 2–4 A/dm²', 'freq' => '4 Jam / Lab Harian'],
                ['no' => '3.0', 'process' => 'Bright Nickel', 'chem' => 'Ni Content 67.5–82.5 g/L • Brightener Std', 'temp' => '52–58 °C', 'ph_amp' => 'pH 4.2–4.8 • 2–5 A/dm²', 'freq' => '4 Jam / Lab Harian'],
                ['no' => '4.0', 'process' => 'Chrome Plating', 'chem' => 'CrO₃ 240–260 g/L • Cr³⁺ 1–3 g/L', 'temp' => '40–45 °C', 'ph_amp' => '10–20 A/dm²', 'freq' => '4 Jam / Lab Mingguan'],
            ],
            'PBR' => [
                ['no' => '1.0', 'process' => 'Degreasing & Pickling Barrel', 'chem' => 'Atprep 50–70 g/L • HCl 180–280 mL/L', 'temp' => '50–70 °C', 'ph_amp' => 'Rotasi Barrel Std', 'freq' => '4 Jam / Lab 2x/mgg'],
                ['no' => '2.0', 'process' => 'Zinc Barrel Plating', 'chem' => 'Zn²⁺ 10.5–11.5 g/L • NaOH 81–92 g/L', 'temp' => '25–32 °C', 'ph_amp' => '0.8–1.5 A/dm²', 'freq' => '4 Jam / Lab Harian'],
                ['no' => '3.0', 'process' => 'Chromating & Post Dip 200', 'chem' => 'Lanthane 60–150 mL/L • Post Dip 75–150 mL/L', 'temp' => 'Ambient', 'ph_amp' => 'pH 1.9–2.3', 'freq' => '4 Jam / Lab Mingguan'],
            ],
            'PHC' => [
                ['no' => '1.0', 'process' => 'Pre-Treatment & Etching', 'chem' => 'Uniclean 157: 42–62 g/L • HCl 300–400 mL/L', 'temp' => '50–65 °C', 'ph_amp' => 'Reverse Etch Std', 'freq' => '4 Jam / Lab 2x/mgg'],
                ['no' => '2.0', 'process' => 'Hard Chrome Bath', 'chem' => 'CrO₃ 215–245 g/L • H₂SO₄ Rasio 100:1 (45–55)', 'temp' => '52–58 °C', 'ph_amp' => '30–50 A/dm²', 'freq' => '4 Jam / Lab Harian'],
                ['no' => '3.0', 'process' => 'Hydrogen Embrittlement Baking', 'chem' => 'Oven Baking', 'temp' => '180–200 °C', 'ph_amp' => '2–4 Jam', 'freq' => 'Setiap Batch'],
            ],
            'PEN' => [
                ['no' => '1.0', 'process' => 'Alkaline Cleaning & Acid Dip', 'chem' => 'Uniclean 80–120 g/L • HCl 220–295 mL/L', 'temp' => '55–70 °C', 'ph_amp' => 'Oil ≤ 5%', 'freq' => '4 Jam / Lab 2x/mgg'],
                ['no' => '2.0', 'process' => 'Electroless Nickel Bath', 'chem' => 'Ni²⁺ 5.3–5.7 g/L • DIPSOL DS 13A 25–35 g/L', 'temp' => '86–92 °C', 'ph_amp' => 'pH 4.5–4.7 (Non-Ampere)', 'freq' => '2 Jam / Lab Harian'],
                ['no' => '3.0', 'process' => 'Post-Baking & Inspection', 'chem' => 'Ketebalan Uniform & Adhesi', 'temp' => '180–200 °C', 'ph_amp' => 'Sesuai Spec Customer', 'freq' => 'Setiap Lot'],
            ],
            default => [
                ['no' => '1.0', 'process' => 'Pre-Treatment & Pickling', 'chem' => 'Atprep 50–80 g/L • HCl 190–230 mL/L', 'temp' => '50–70 °C', 'ph_amp' => '400–550 A/Hgr', 'freq' => '4 Jam / Lab 2x/mgg'],
                ['no' => '2.0', 'process' => 'Zinc Rack IR Plating', 'chem' => 'Zn²⁺ 8.5–12.5 g/L • NaOH 100–120 g/L • Na₂CO₃ ≤80', 'temp' => '25–32 °C', 'ph_amp' => '1.0–2.5 A/dm²', 'freq' => '4 Jam / Lab Harian'],
                ['no' => '3.0', 'process' => 'Passivasi & Sealer', 'chem' => 'Dipsol ZTB 118 / Finidip 124 / Hyprotec 1010', 'temp' => 'Ambient', 'ph_amp' => 'pH 2.1–3.2', 'freq' => '4 Jam / Lab Mingguan'],
            ],
        };
    }

    /**
     * Urutkan riwayat 12 bulan untuk tampilan tabel agar bulan berjalan (aktif)
     * berada paling atas, diikuti bulan-bulan sebelumnya mundur hingga Jan,
     * lalu sisa bulan berikutnya di tahun yang sama.
     *
     * @param  array<int, array<string, mixed>>  $history12
     * @return array<int, array<string, mixed>>
     */
    public static function orderHistoryFromMonth(array $history12, int $activeMonth): array
    {
        $activeMonth = max(1, min(12, $activeMonth));

        $elapsedDesc = [];
        $upcomingAsc = [];

        foreach ($history12 as $row) {
            $m = (int) ($row['month'] ?? 0);
            if ($m <= $activeMonth) {
                $elapsedDesc[] = $row;
            } else {
                $upcomingAsc[] = $row;
            }
        }

        usort($elapsedDesc, static fn (array $a, array $b): int => ((int) ($b['month'] ?? 0)) <=> ((int) ($a['month'] ?? 0)));
        usort($upcomingAsc, static fn (array $a, array $b): int => ((int) ($a['month'] ?? 0)) <=> ((int) ($b['month'] ?? 0)));

        return array_merge($elapsedDesc, $upcomingAsc);
    }

    /**
     * Grafik Material (Hanger) harian untuk halaman overview `/home/{line}`:
     * Target Kapasitas, Target Forecast, Incoming, Inspeksi Incoming, Loading,
     * Inspeksi, Delivery, serta Stok Bulan Lalu (Barang Mentah dalam Hanger).
     *
     * @return array{
     *     labels: list<string>,
     *     prev_month_stock_hanger: int,
     *     target_kapasitas: list<int>,
     *     target_forecast: list<int>,
     *     incoming: list<int>,
     *     inspeksi_incoming: list<int>,
     *     loading: list<int>,
     *     inspeksi: list<int>,
     *     delivery: list<int>
     * }
     */
    private function buildMaterialHangerChart(string $lineCode, int $year, int $month, ?Carbon $referenceDate = null): array
    {
        $today = ($referenceDate ?? Carbon::now())->startOfDay();
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $daysInMonth = $monthStart->daysInMonth;
        $maxDay = ($year === (int) $today->year && $month === (int) $today->month)
            ? min($daysInMonth, (int) $today->day)
            : $daysInMonth;

        $labels = [];
        $zeros = [];
        for ($d = 1; $d <= $maxDay; $d++) {
            $labels[] = sprintf('%02d', $d);
            $zeros[$d] = 0;
        }

        $result = [
            'labels' => $labels,
            'prev_month_stock_hanger' => 0,
            'target_kapasitas' => array_values($zeros),
            'target_forecast' => array_values($zeros),
            'incoming' => array_values($zeros),
            'inspeksi_incoming' => array_values($zeros),
            'loading' => array_values($zeros),
            'inspeksi' => array_values($zeros),
            'delivery' => array_values($zeros),
        ];

        $m = null;
        if (MasterReplica::isAvailable()) {
            $m = MasterReplica::connection();
        } elseif (! app()->runningUnitTests() && (string) config('database.connections.epindo_master.username', '') !== '') {
            try {
                $candidate = DB::connection('epindo_master');
                $candidate->getPdo();
                $m = $candidate;
            } catch (Throwable) {
                $m = null;
            }
        }

        if ($m === null) {
            return $result;
        }
        $aliases = config("epindo.lines.{$lineCode}.aliases", [$lineCode]);
        $upperAliases = array_values(array_unique(array_map('strtoupper', $aliases)));
        $loadingTable = (string) config("epindo.lines.{$lineCode}.tables.loading", '');
        $inspeksiTable = (string) config("epindo.lines.{$lineCode}.tables.inspeksi", '');

        $startDate = $monthStart->format('Y-m-d');
        $endDate = Carbon::create($year, $month, $maxDay)->format('Y-m-d');
        $startDateTime = $startDate.' 00:00:00';
        $endDateTime = $endDate.' 23:59:59';

        $applyPartLineFilter = static function ($query) use ($upperAliases): void {
            $query->where(function ($q) use ($upperAliases) {
                $q->whereIn(DB::raw('UPPER(p.processline1)'), $upperAliases)
                    ->orWhereIn(DB::raw('UPPER(p.processline2)'), $upperAliases)
                    ->orWhereIn(DB::raw('UPPER(p.processline3)'), $upperAliases);
            });
        };

        // 1. Stok Bulan Lalu (Barang Mentah dalam Hanger)
        try {
            $prevDate = $monthStart->copy()->subMonth();
            $prevStock = (float) ($m->table('stok_awal as s')
                ->join('part_all as p', 'p.part_id', '=', 's.part_id')
                ->where('s.tahun', (int) $prevDate->year)
                ->where('s.bulan', (int) $prevDate->month)
                ->where('s.keterangan', 'Barang Mentah')
                ->tap($applyPartLineFilter)
                ->selectRaw('SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(s.stok, 0) / p.pcs_hanger1 ELSE 0 END) as total_hgr')
                ->value('total_hgr') ?? 0);
            $result['prev_month_stock_hanger'] = (int) ceil(max(0.0, $prevStock));
        } catch (Throwable) {
        }

        // 2. Target Kapasitas Harian (Hanger/hari)
        $targetKapasitasVal = 0;
        try {
            $km = $m->table('kapasitas_mesin')
                ->whereIn(DB::raw('UPPER(line)'), $upperAliases)
                ->where('take_time', '>', 0)
                ->where('jam_kerja', '>', 0)
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->first(['take_time', 'jam_kerja']);
            if ($km) {
                $targetKapasitasVal = (int) ceil(((float) $km->jam_kerja * 60.0) / (float) $km->take_time);
            } else {
                $kpl = (float) ($m->table('kapasitas_per_line')
                    ->whereIn(DB::raw('UPPER(line)'), $upperAliases)
                    ->value('kapasitas') ?? 0);
                if ($kpl > 0) {
                    $targetKapasitasVal = (int) ceil($kpl * 8.0);
                }
            }
        } catch (Throwable) {
        }
        $result['target_kapasitas'] = array_fill(0, $maxDay, $targetKapasitasVal);

        // 3. Target Forecast Harian (Hanger/hari)
        $targetForecastVal = 0;
        try {
            $fcHeader = $m->table('forecast')
                ->where('forecast_thn', $year)
                ->where('forecast_bln', $month)
                ->whereIn(DB::raw('UPPER(line)'), $upperAliases)
                ->orderByDesc('id')
                ->first(['id', 'hari_kerja_bulan']);
            if ($fcHeader) {
                $totalFcHgr = (float) ($m->table('item_forecast as ifc')
                    ->leftJoin('part_all as p', 'p.part_id', '=', 'ifc.part_id')
                    ->where('ifc.id_forecast', $fcHeader->id)
                    ->whereNull('ifc.deleted_at')
                    ->selectRaw('SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(ifc.qty, 0) / p.pcs_hanger1 ELSE 0 END) as total_hgr')
                    ->value('total_hgr') ?? 0);
                $workdays = max(1, (int) ($fcHeader->hari_kerja_bulan ?: 21));
                $targetForecastVal = (int) ceil(max(0.0, $totalFcHgr / $workdays));
            }
        } catch (Throwable) {
        }
        $result['target_forecast'] = array_fill(0, $maxDay, $targetForecastVal);

        // 4. Incoming Harian (Hanger)
        $incMap = $zeros;
        try {
            $rows = $m->table('incoming as i')
                ->join('part_all as p', 'p.part_id', '=', 'i.part_id')
                ->whereNull('i.deleted_at')
                ->whereBetween('i.tgl_input', [$startDate, $endDate])
                ->tap($applyPartLineFilter)
                ->selectRaw('DAY(i.tgl_input) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(NULLIF(i.qty_aktual, 0), i.qty_sj, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                ->groupByRaw('DAY(i.tgl_input)')
                ->get();
            foreach ($rows as $r) {
                $d = (int) $r->d;
                if (isset($incMap[$d])) {
                    $incMap[$d] = (int) ceil(max(0.0, (float) $r->hgr));
                }
            }
        } catch (Throwable) {
        }
        $result['incoming'] = array_values($incMap);

        // 5. Inspeksi Incoming Harian (print_incoming non-subcon + inspeksi_incoming_subcon)
        $inspIncRaw = array_fill(1, $maxDay, 0.0);
        try {
            $rowsPi = $m->table('print_incoming as pi')
                ->join('incoming as i', function ($j) {
                    $j->on('i.id', '=', 'pi.id_incoming')->whereNull('i.deleted_at');
                })
                ->join('part_all as p', 'p.part_id', '=', 'i.part_id')
                ->whereBetween('pi.tgl_print', [$startDate, $endDate])
                ->where(function ($q) {
                    $q->whereNull('pi.is_subcon')->orWhere('pi.is_subcon', 0);
                })
                ->tap($applyPartLineFilter)
                ->selectRaw('DAY(pi.tgl_print) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(pi.jumlah_lot, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                ->groupByRaw('DAY(pi.tgl_print)')
                ->get();
            foreach ($rowsPi as $r) {
                $d = (int) $r->d;
                if (isset($inspIncRaw[$d])) {
                    $inspIncRaw[$d] += max(0.0, (float) $r->hgr);
                }
            }
        } catch (Throwable) {
        }
        try {
            $rowsSub = $m->table('inspeksi_incoming_subcon as s')
                ->join('part_all as p', 'p.part_id', '=', 's.part_id')
                ->whereNull('s.deleted_at')
                ->whereBetween('s.created_at', [$startDateTime, $endDateTime])
                ->tap($applyPartLineFilter)
                ->selectRaw('DAY(s.created_at) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(s.jml_ok, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                ->groupByRaw('DAY(s.created_at)')
                ->get();
            foreach ($rowsSub as $r) {
                $d = (int) $r->d;
                if (isset($inspIncRaw[$d])) {
                    $inspIncRaw[$d] += max(0.0, (float) $r->hgr);
                }
            }
        } catch (Throwable) {
        }
        $result['inspeksi_incoming'] = array_values(array_map(static fn (float $v): int => (int) ceil($v), $inspIncRaw));

        // 6. Loading Harian (Hanger)
        $loadMap = $zeros;
        if ($loadingTable !== '') {
            try {
                $rows = $m->table("{$loadingTable} as l")
                    ->join('part_all as p', 'p.part_id', '=', 'l.part_id')
                    ->whereNull('l.deleted_at')
                    ->whereBetween('l.tgl_input_loading', [$startDate, $endDate])
                    ->selectRaw('DAY(l.tgl_input_loading) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(l.qty, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                    ->groupByRaw('DAY(l.tgl_input_loading)')
                    ->get();
                foreach ($rows as $r) {
                    $d = (int) $r->d;
                    if (isset($loadMap[$d])) {
                        $loadMap[$d] = (int) ceil(max(0.0, (float) $r->hgr));
                    }
                }
            } catch (Throwable) {
            }
        }
        $result['loading'] = array_values($loadMap);

        // 7. Inspeksi Harian (Hanger)
        $inspMap = $zeros;
        if ($inspeksiTable !== '') {
            try {
                $rows = $m->table("{$inspeksiTable} as ins")
                    ->join('part_all as p', 'p.part_id', '=', 'ins.id_part')
                    ->whereBetween('ins.created_at', [$startDateTime, $endDateTime])
                    ->selectRaw('DAY(ins.created_at) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(ins.jml_inspeksi, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                    ->groupByRaw('DAY(ins.created_at)')
                    ->get();
                foreach ($rows as $r) {
                    $d = (int) $r->d;
                    if (isset($inspMap[$d])) {
                        $inspMap[$d] = (int) ceil(max(0.0, (float) $r->hgr));
                    }
                }
            } catch (Throwable) {
            }
        }
        $result['inspeksi'] = array_values($inspMap);

        // 8. Delivery Harian (Hanger)
        $delivMap = $zeros;
        try {
            $rows = $m->table('sj_customer as sj')
                ->join('item_sj_customer as it', function ($j) {
                    $j->on('it.sj_id', '=', 'sj.id')->whereNull('it.deleted_at');
                })
                ->join('part_all as p', 'p.part_id', '=', 'it.part_id')
                ->whereNull('sj.deleted_at')
                ->where(function ($q) {
                    $q->whereNull('sj.status_batal')->orWhere('sj.status_batal', '');
                })
                ->whereBetween('sj.tgl_terbit', [$startDate, $endDate])
                ->tap($applyPartLineFilter)
                ->selectRaw('DAY(sj.tgl_terbit) as d, SUM(CASE WHEN COALESCE(p.pcs_hanger1, 0) > 0 THEN COALESCE(it.qty, 0) / p.pcs_hanger1 ELSE 0 END) as hgr')
                ->groupByRaw('DAY(sj.tgl_terbit)')
                ->get();
            foreach ($rows as $r) {
                $d = (int) $r->d;
                if (isset($delivMap[$d])) {
                    $delivMap[$d] = (int) ceil(max(0.0, (float) $r->hgr));
                }
            }
        } catch (Throwable) {
        }
        $result['delivery'] = array_values($delivMap);

        return $result;
    }

    private function loadAutonomousMtc(array $aliases): array
    {
        if (! MasterReplica::isAvailable()) {
            return [];
        }
        try {
            $upper = array_map('strtoupper', $aliases);

            return MasterReplica::connection()
                ->table('autonomous_mtc_line')
                ->whereNull('deleted_at')
                ->whereIn(DB::raw('UPPER(line)'), $upper)
                ->orderBy('id')
                ->get(['item_check', 'metode', 'frekuensi', 'standar'])
                ->map(fn ($r) => [
                    'item_check' => (string) $r->item_check,
                    'metode' => (string) ($r->metode ?: '-'),
                    'frekuensi' => (string) ($r->frekuensi ?: '-'),
                    'standar' => (string) ($r->standar ?: '-'),
                ])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
