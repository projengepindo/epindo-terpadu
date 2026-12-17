<?php

namespace App\Services;

use App\Enums\RepairStatus;
use App\Models\OpacPlan;
use App\Models\RepairOrder;
use App\Models\User;
use Carbon\Carbon;

/**
 * Executive Manager Portal Service (`/manager/m/home_spv`).
 *
 * Transforms the 21-module EPINDO EAISY Manager Home into a live, eye-catching,
 * communicative command center powered by real OEE, Customer Incoming, QCPC, OPAC & SPP data.
 */
class ManagerPortalService
{
    public function __construct(
        private readonly OeeCalculatorService $oeeCalculator,
        private readonly EpindoTableApiService $tableApi,
        private readonly PreventiveMaintenanceService $pmService,
    ) {}

    public function build(int $year = 2026, ?int $month = null, ?Carbon $referenceDate = null): array
    {
        $oee = $this->oeeCalculator->calculate(
            year: $year,
            month: $month,
            lineFilter: 'ALL',
            referenceDate: $referenceDate
        );

        $selectedMonth = $oee['month'];
        $monthName = $oee['month_name'];
        $ov = $oee['overall'];
        $daily = $oee['daily_analytics'];
        $recsByLine = collect($daily['line_recommendations'] ?? [])->keyBy('line');
        $linesByCode = collect($oee['lines'] ?? [])->keyBy('line');

        $incApi = $this->tableApi->customerIncoming($year, $selectedMonth, 'ALL');
        $chemApi = $this->tableApi->qcpcChemical($year, $selectedMonth, 'ALL');
        $paramApi = $this->tableApi->qcpcParameters($year, $selectedMonth, 'ALL');
        $mpApi = $this->tableApi->manpower($year, $selectedMonth, 'ALL');
        $fcApi = $this->tableApi->forecastAndHours($year, $selectedMonth, 'ALL');
        $ngApi = $this->tableApi->qualityNg($year, $selectedMonth, 'ALL');

        // Rekap Preventive Maintenance seluruh line (KPI MNT-01).
        $pmSummary = $this->pmService->summary(null, $year, $selectedMonth, $referenceDate);

        $plan = OpacPlan::with('items')->where('year', $year)->first();
        $costItem = $plan?->items->firstWhere('section_code', 'cost_down');
        $fiveSItem = $plan?->items->firstWhere('section_code', '5s');
        $safetyItem = $plan?->items->firstWhere('section_code', 'safety');
        $ssItem = $plan?->items->firstWhere('section_code', 'ss');
        $budgetHeader = $plan?->items->first(fn ($i) => $i->section_code === 'budgeting' && $i->is_header_row);

        $costActual = $costItem?->actualForMonth($selectedMonth) ?? 118.4;
        $fiveSActual = $fiveSItem?->actualForMonth($selectedMonth) ?? 4.2;
        $safetyActual = $safetyItem?->actualForMonth($selectedMonth) ?? 100.0;
        $ssActual = $ssItem?->actualForMonth($selectedMonth) ?? 0.61;
        $budgetActual = $budgetHeader?->actualForMonth($selectedMonth) ?? 147.1;
        $budgetTarget = $budgetHeader?->targetForMonth($selectedMonth) ?? 55.0;

        // Financial Performance Recalculation based on division-wise expenses & production sales
        // Sumber: customerIncoming API (total_actual_dm = actual production/DM) + cost down + budgeting
        $incApi = $this->tableApi->customerIncoming($year, $selectedMonth, 'ALL');
        $totalActualDM = (float) ($incApi['summary']['total_actual_dm'] ?? 0);
        $totalPlanDM = (float) ($incApi['summary']['total_plan_dm'] ?? 0);

        // Sales/Revenue: Production output value (DM2/MH equivalent for electroplating)
        // Dalam proses elektroplating, hasil = jumlah sales (produktivitas line)
        // Gunakan actual DM sebagai proxy sales value per line
        $salesByLine = [];
        $incLinesByCode = collect($incApi['lines'] ?? [])->keyBy('line');
        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $code) {
            $lineData = $incLinesByCode->get($code) ?? [];
            $actualDM = (float) ($lineData['actual_dm'] ?? 0);
            // Konversi DM ke nilai sales (Rp) - rate konversi basis EPINDO
            $salesByLine[$code] = number_format((float) $actualDM * 8.5, 0, ',', '.'); // rate estimasi per DM
        }

        // Biaya Kalibrasi Eksternal MS-QA-QC (dalam satuan Juta Rp, selaras dengan format biaya divisi)
        $msqaCalCostJuta = 0.0;
        if (\Illuminate\Support\Facades\Schema::hasTable('calibration_records')) {
            $calMonthlySum = (float) \App\Models\CalibrationRecord::query()
                ->whereYear('calibration_date', $year)
                ->whereMonth('calibration_date', $selectedMonth)
                ->sum('cost');
            $msqaCalCostJuta = round($calMonthlySum / 1_000_000, 2);
        }

        // Biaya/divisi: Total cost down + budgeting per divisi
        // Biaya termasuk semua pembelanjaan yang dikeluarkan perusahaan untuk masing-masing divisi
        $divisionExpenses = [
            'MKT' => ['label' => 'Biaya Marketing', 'value' => 0, 'total' => 0],      // data dari budgeting/opac
            'PROD' => ['label' => 'Biaya Produksi', 'value' => $costActual, 'total' => $costActual], // cost down + operasional
            'MSQA' => ['label' => 'Biaya MS-QA-QC', 'value' => $msqaCalCostJuta, 'total' => $msqaCalCostJuta],
            'ADM' => ['label' => 'Biaya Administrasi', 'value' => 0, 'total' => 0],
            'HRGA' => ['label' => 'Biaya HRD-GA', 'value' => $budgetActual, 'total' => $budgetActual],
            'MNT' => ['label' => 'Biaya Maintenance', 'value' => 0, 'total' => 0], // sudah di PM module
        ];

        // Hitung total biaya per divisi dari data yang ada
        $totalDivisionExpenses = 0;
        foreach ($divisionExpenses as $divCode => $divData) {
            $totalDivisionExpenses += (float) $divData['value'];
        }

        // Net Financial Performance: Sales - Costs
        $netFinancial = $totalActualDM * 8.5 - $totalDivisionExpenses;

        $today = ($referenceDate ?? Carbon::now())->startOfDay();
        $allOrders = RepairOrder::with('reschedules')->get();
        $openOrders = $allOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed);
        $overdueCount = $openOrders->filter(fn (RepairOrder $o) => $o->effective_commitment_date && $o->effective_commitment_date->lt($today))->count();
        $totalUsers = User::count();

        // ---------------------------------------------------------------------
        // SECTION A: 8 LINE PRODUKSI & SUBCON (matching original portal tiles)
        // ---------------------------------------------------------------------
        $lineMeta = [
            'PZ6' => ['display' => 'PZ6', 'subtitle' => 'Zinc Rack Line 6 (Cr³⁺ Blue/Ylw/Blk)', 'accent' => '#4e73df', 'icon' => 'layers', 'gradient' => 'from-blue-600 to-indigo-600'],
            'PZIR' => ['display' => 'PZIR', 'subtitle' => 'Zinc Rack IR Line', 'accent' => '#36b9cc', 'icon' => 'cpu', 'gradient' => 'from-cyan-600 to-sky-600'],
            'PN1' => ['display' => 'PN1', 'subtitle' => 'Nickel-Chrome Plating Line 1', 'accent' => '#6366f1', 'icon' => 'sparkles', 'gradient' => 'from-indigo-600 to-violet-600'],
            'PBR' => ['display' => 'PBR', 'subtitle' => 'Zinc Barrel Automatic Line', 'accent' => '#0ea5e9', 'icon' => 'cog', 'gradient' => 'from-sky-600 to-blue-600'],
            'PHC' => ['display' => 'PHC1', 'subtitle' => 'Hard Chrome Industrial Plating', 'accent' => '#f59e0b', 'icon' => 'shield', 'gradient' => 'from-amber-500 to-orange-600'],
            'PEN' => ['display' => 'PEN', 'subtitle' => 'Electroless Nickel Plating', 'accent' => '#10b981', 'icon' => 'droplets', 'gradient' => 'from-emerald-600 to-teal-600'],
        ];

        $productionModules = [];
        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $code) {
            $meta = $lineMeta[$code];
            $ln = $linesByCode->get($code);
            $rec = $recsByLine->get($code);
            $tri = $rec['performance_problem']['triangle'] ?? [];
            $qcpcPct = $rec['quality_qcpc']['overall_compliance_pct'] ?? 95.0;
            $incPct = $tri['customer_incoming_pct'] ?? 100.0;
            $slowDays = $tri['customer_slow_days'] ?? 0;
            $probCode = $rec['performance_problem']['code'] ?? 'BALANCED_FLOW';

            $statusBadge = $rec['priority_badge'] ?? 'bg-emerald-100 text-emerald-800 border-emerald-300';
            $statusLabel = $rec['priority_label'] ?? 'Optimal';
            $communicativeHint = $probCode === 'CUSTOMER_MATERIAL_SLOW'
                ? "Material Cust {$incPct}% ({$slowDays} hr lambat) → produksi slow"
                : ($qcpcPct < 80
                    ? "Kepatuhan QCPC {$qcpcPct}% • cek {$rec['quality_qcpc']['weakest_parameter']['short']}"
                    : "OEE ".($ln ? $ln['oee'] : 0)."% • QCPC {$qcpcPct}% • NG ".($ln ? $ln['ng_actual'] : 0)."%");

            $productionModules[] = [
                'id' => strtolower($meta['display']),
                'category' => 'production',
                'code' => $meta['display'],
                'title' => $meta['display'],
                'subtitle' => $meta['subtitle'],
                'icon' => $meta['icon'],
                'gradient' => $meta['gradient'],
                'accent' => $meta['accent'],
                'primary_metric' => number_format((float) (($ln ? $ln['oee'] : 0) ?? 0), 1).'%',
                'primary_label' => 'OEE '.$monthName,
                'status_label' => $statusLabel,
                'status_badge' => $statusBadge,
                'hint' => $communicativeHint,
                'mini_stats' => [
                    ['label' => 'Incoming', 'value' => number_format((float) $incPct, 0).'%'],
                    ['label' => 'QCPC', 'value' => number_format((float) $qcpcPct, 0).'%'],
                    ['label' => 'NG', 'value' => ($ln !== null && ($ln ? $ln['ng_actual'] : 0) !== null ? ($ln ? $ln['ng_actual'] : 0).'%' : '-')],
                ],
                'target_url' => route('line.home', ['line' => strtolower($meta['display']), 'month' => $selectedMonth, 'year' => $year]),
                'target_label' => 'Buka Workspace 19-Modul '.$meta['display'],
                'api_url' => route('api.v1.epindo.oee-analytics', ['line' => $code, 'month' => $selectedMonth, 'year' => $year]),
                'epi_prompt' => "Berikan analisa lengkap OEE, kedatangan material customer, dan kepatuhan QCPC di Line {$code} bulan {$monthName}",
                'brief' => [
                    'headline' => "Status Operasional Line {$meta['display']} ({$monthName} {$year})",
                    'diagnosis' => $rec['diagnosis'] ?? '',
                    'problem_label' => $rec['performance_problem']['label'] ?? '',
                    'kpis' => [
                        ['label' => 'OEE Aktual', 'value' => ($ln ? number_format((float) (($ln ? $ln['oee'] : 0) ?? 0), 1).'%' : '0%')],
                        ['label' => 'Availability', 'value' => ($ln ? number_format((float) ($ln['availability'] ?? 0), 1).'%' : '0%')],
                        ['label' => 'Performance', 'value' => ($ln ? number_format((float) ($ln['performance'] ?? 0), 1).'%' : '0%')],
                        ['label' => 'Quality (NG '.($ln ? ($ln ? $ln['ng_actual'] : 0) : 0).'%)', 'value' => ($ln ? number_format((float) ($ln['quality'] ?? 0), 2).'%' : '0%')],
                        ['label' => 'Incoming Customer', 'value' => number_format((float) $incPct, 1).'% ('.$slowDays.' hr <85%)'],
                        ['label' => 'Kepatuhan QCPC', 'value' => number_format((float) $qcpcPct, 1).'%'],
                    ],
                    'top_action' => $rec['actions'][0]['title'] ?? 'Pertahankan stabilitas proses & parameter QCPC.',
                    'top_action_detail' => $rec['actions'][0]['detail'] ?? '',
                    'violations' => array_slice($rec['quality_qcpc']['top_violations'] ?? [], 0, 3),
                ],
            ];
        }

        // Legacy PZ5 & Subcon Buffing (Completing all 8 production tiles from original portal)
        $productionModules[] = [
            'id' => 'pz5',
            'category' => 'production',
            'code' => 'PZ5',
            'title' => 'PZ5',
            'subtitle' => 'Zinc Rack Line 5 (Arsip & Chemical)',
            'icon' => 'archive',
            'gradient' => 'from-slate-600 to-slate-700',
            'accent' => '#64748b',
            'primary_metric' => '46,9K',
            'primary_label' => 'Log Chemical',
            'status_label' => 'Standby / Arsip',
            'status_badge' => 'bg-slate-100 text-slate-700 border-slate-300',
            'hint' => 'Data historis standar_chemical_pz5 tersimpan di server induk',
            'mini_stats' => [
                ['label' => 'Tabel', 'value' => 'PZ5'],
                ['label' => 'Record', 'value' => '46.896'],
                ['label' => 'Status', 'value' => 'Arsip'],
            ],
            'target_url' => route('opac.kpi.index', ['tab' => 'sync']),
            'target_label' => 'Buka Sinkronisasi Server Induk',
            'api_url' => route('api.v1.epindo.catalog'),
            'epi_prompt' => 'Bagaimana perbandingan OEE semua line produksi aktif bulan ini?',
            'brief' => [
                'headline' => 'Arsip Line PZ5 & Integrasi Data Historis',
                'diagnosis' => 'Line PZ5 tercatat pada server induk `project_epindo` (46.896 baris di `standar_chemical_pz5`). Operasi Zinc Rack utama 2026 kini terkonsolidasi pada Line PZ6 & PZIR.',
                'problem_label' => 'Status Arsip / Referensi Historis',
                'kpis' => [
                    ['label' => 'Log Chemical PZ5', 'value' => '46.896 baris'],
                    ['label' => 'Line Aktif Pengganti', 'value' => 'PZ6 & PZIR'],
                ],
                'top_action' => 'Gunakan data PZ5 sebagai baseline perbandingan konsumsi chemical PZ6.',
                'top_action_detail' => 'Bandingkan efisiensi dosis additive dan rasio air DM2/liter dengan target Cost Down OPAC 2026.',
                'violations' => [],
            ],
        ];

        $productionModules[] = [
            'id' => 'subcon-buffing',
            'category' => 'production',
            'code' => 'SUBCON',
            'title' => 'Subcon Buffing',
            'subtitle' => 'Kontrol Subcon & Incoming Buffing',
            'icon' => 'folder-down',
            'gradient' => 'from-lime-600 to-emerald-600',
            'accent' => '#65a30d',
            'primary_metric' => '9.907',
            'primary_label' => 'SJ Subcon',
            'status_label' => 'Termonitor',
            'status_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'hint' => '68.437 record inspeksi incoming subcon buffing di project_epindo',
            'mini_stats' => [
                ['label' => 'SJ Subcon', 'value' => '9.907'],
                ['label' => 'Inspeksi', 'value' => '68,4K'],
                ['label' => 'QC Gate', 'value' => 'Aktif'],
            ],
            'target_url' => route('opac.index'),
            'target_label' => 'Pantau Dampak NG di OPAC',
            'api_url' => route('api.v1.epindo.quality-ng', ['month' => $selectedMonth]),
            'epi_prompt' => 'Bagaimana kualitas NG internal dan material incoming bulan ini?',
            'brief' => [
                'headline' => 'Subcon Buffing & Incoming Quality Gate',
                'diagnosis' => 'Proses buffing subcon menyuplai part sebelum masuk ke line plating (PN1/PHC/PZ6). Tercatat 9.907 Surat Jalan Subcon dan 68.437 data inspeksi incoming subcon.',
                'problem_label' => 'Kontrol Mutu Raw Material Subcon',
                'kpis' => [
                    ['label' => 'SJ Incoming Subcon', 'value' => '9.907 SJ'],
                    ['label' => 'Lot Inspeksi Subcon', 'value' => '68.437 lot'],
                    ['label' => 'Avg NG Plant', 'value' => number_format((float) $ngApi['summary']['avg_ng_actual_pct'], 2).'%'],
                ],
                'top_action' => 'Pastikan part buffing cacat (gores/karat/penyok) ditolak di QC Incoming sebelum masuk tangki plating.',
                'top_action_detail' => 'Sejalan dengan kebijakan OPAC 2026: Hanya memproses raw material yang layak proses di line.',
                'violations' => [],
            ],
        ];

        // ---------------------------------------------------------------------
        // SECTION B: 8 OPERASIONAL, ENGINEERING & SUPPORT
        // ---------------------------------------------------------------------
        $avgInc = (float) ($incApi['summary']['avg_incoming_pct'] ?? 95.0);
        $starvingLines = (int) ($incApi['summary']['lines_starving_count'] ?? 0);
        $chemComp = (float) ($chemApi['summary']['compliance_pct'] ?? 80.0);
        $chemOos = (int) ($chemApi['summary']['total_oos'] ?? 0);
        $qcpcAll = (float) ($daily['overall_qcpc_compliance_pct'] ?? 85.0);
        $headcount = (int) ($mpApi['summary']['active_headcount'] ?? 292);
        $avgMpPct = (float) ($mpApi['summary']['avg_attendance_pct'] ?? 100.0);

        $supportModules = [
            [
                'id' => 'warehouse-cso',
                'category' => 'operations',
                'code' => 'CSO',
                'title' => 'Warehouse CSO',
                'subtitle' => 'Incoming Customer & Material Control',
                'icon' => 'package-check',
                'gradient' => 'from-cyan-600 to-blue-600',
                'accent' => '#0891b2',
                'primary_metric' => number_format($avgInc, 1).'%',
                'primary_label' => 'Incoming Cust.',
                'status_label' => $starvingLines > 0 ? "{$starvingLines} Line Slow" : 'Pasokan Lancar',
                'status_badge' => $starvingLines > 0 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'hint' => "{$incApi['summary']['total_slow_days']} hari kedatangan <85% • ".number_format($incApi['summary']['total_actual_dm'] / 1000, 0, ',', '.').'K DM aktual',
                'mini_stats' => [
                    ['label' => 'Plan DM', 'value' => number_format($incApi['summary']['total_plan_dm'] / 1000, 0, ',', '.').'K'],
                    ['label' => 'Aktual', 'value' => number_format($incApi['summary']['total_actual_dm'] / 1000, 0, ',', '.').'K'],
                    ['label' => 'Lambat', 'value' => $incApi['summary']['total_slow_days'].' hr'],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index').'#epindo-table-api-panel',
                'target_label' => 'Buka API Material Customer',
                'api_url' => route('api.v1.epindo.customer-incoming', ['month' => $selectedMonth]),
                'epi_prompt' => "Kenapa produksi ada yang lambat? Cek kedatangan material customer bulan {$monthName}",
                'brief' => [
                    'headline' => "Warehouse CSO — Kontrol Kedatangan Material Customer ({$monthName} {$year})",
                    'diagnosis' => "Rata-rata kedatangan material customer {$avgInc}% dengan {$starvingLines} line mengalami risiko keterlambatan pasokan (produksi slow). Koordinasi H-1 CSO ke customer adalah kunci mencegah idle line.",
                    'problem_label' => $starvingLines > 0 ? "{$starvingLines} Line Terdampak Keterlambatan Customer" : 'Pasokan Customer Stabil',
                    'kpis' => [
                        ['label' => 'Rata-rata Incoming', 'value' => number_format($avgInc, 1).'%'],
                        ['label' => 'Aktual Material', 'value' => number_format($incApi['summary']['total_actual_dm'], 0, ',', '.').' DM'],
                        ['label' => 'Plan Material', 'value' => number_format($incApi['summary']['total_plan_dm'], 0, ',', '.').' DM'],
                        ['label' => 'Total Hari Lambat (<85%)', 'value' => $incApi['summary']['total_slow_days'].' Hari'],
                    ],
                    'top_action' => 'Aktifkan konfirmasi jadwal pengiriman customer H-1 untuk line dengan incoming <85%.',
                    'top_action_detail' => 'Optimalkan armada pickup multi-drop dan alokasikan buffer WIP agar line tidak menunggu material.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'delivery',
                'category' => 'operations',
                'code' => 'DELIVERY',
                'title' => 'Delivery',
                'subtitle' => 'Pengiriman & Surat Jalan Customer',
                'icon' => 'truck',
                'gradient' => 'from-amber-500 to-yellow-600',
                'accent' => '#d97706',
                'primary_metric' => '53,6K',
                'primary_label' => 'Surat Jalan',
                'status_label' => 'On-Track',
                'status_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'hint' => '127.306 item SJ Customer terintegrasi pada project_epindo',
                'mini_stats' => [
                    ['label' => 'SJ', 'value' => '53.636'],
                    ['label' => 'Item SJ', 'value' => '127,3K'],
                    ['label' => 'Quality', 'value' => number_format((float) $ov['quality'], 1).'%'],
                ],
                'target_url' => route('opac.index'),
                'target_label' => 'Pantau Output & OPAC',
                'api_url' => route('api.v1.epindo.forecast-hours', ['month' => $selectedMonth]),
                'epi_prompt' => "Bagaimana pencapaian produksi dan kemampuan line bulan {$monthName}?",
                'brief' => [
                    'headline' => "Delivery & Pengiriman Barang Jadi ke Customer ({$monthName} {$year})",
                    'diagnosis' => 'Modul Delivery memantau penerbitan Surat Jalan (`surat_jalan` 53.636 dokumen, `sj_customer` 127.306 item) serta memastikan barang hasil plating lolos inspeksi final QC sebelum dikirim.',
                    'problem_label' => 'Sinkronisasi Output Line → Packing → Delivery',
                    'kpis' => [
                        ['label' => 'Total Surat Jalan', 'value' => '53.636 dokumen'],
                        ['label' => 'Item SJ Customer', 'value' => '127.306 item'],
                        ['label' => 'Quality Lolos Kirim', 'value' => number_format((float) $ov['quality'], 2).'%'],
                    ],
                    'top_action' => 'Sinkronkan jadwal ritase pengiriman dengan penyelesaian batch line bottleneck (PN1/PHC).',
                    'top_action_detail' => 'Pastikan verifikasi kuantitas packing sesuai standar referensi customer (QCPC Tahap 33/34).',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'chemical',
                'category' => 'operations',
                'code' => 'CHEMICAL',
                'title' => 'Chemical',
                'subtitle' => 'Lab Analisa, Titrasi & Dosing QCPC',
                'icon' => 'flask-conical',
                'gradient' => 'from-purple-600 to-indigo-600',
                'accent' => '#7c3aed',
                'primary_metric' => number_format($chemComp, 1).'%',
                'primary_label' => 'Kepatuhan Lab',
                'status_label' => $chemComp < 80 ? "{$chemOos} Cek OOS" : 'Terkendali',
                'status_badge' => $chemComp < 80 ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-amber-100 text-amber-800 border-amber-300',
                'hint' => "{$chemApi['summary']['total_ok']}/{$chemApi['summary']['total_checks']} titrasi sesuai standar QCPC",
                'mini_stats' => [
                    ['label' => 'Cek Lab', 'value' => (string) $chemApi['summary']['total_checks']],
                    ['label' => 'OK', 'value' => (string) $chemApi['summary']['total_ok']],
                    ['label' => 'OOS', 'value' => (string) $chemOos],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index').'#epindo-table-api-panel',
                'target_label' => 'Lihat API QCPC Chemical',
                'api_url' => route('api.v1.epindo.qcpc-chemical', ['month' => $selectedMonth]),
                'epi_prompt' => "Cek masalah kepatuhan chemical dan pH QCPC di semua line bulan {$monthName}",
                'brief' => [
                    'headline' => "Laboratorium Chemical & Kepatuhan Titrasi QCPC ({$monthName} {$year})",
                    'diagnosis' => "Kepatuhan konsentrasi chemical seluruh line tercatat {$chemComp}% ({$chemOos} kali di luar batas QCPC dari {$chemApi['summary']['total_checks']} analisa titrasi). Fokus utama: Zinc Zn²⁺ & Lanthane Black (PZ6), Post Dip 200 (PBR), H2SO4 (PHC), dan DIPSOL DS 13A (PEN).",
                    'problem_label' => "Kepatuhan Titrasi Chemical {$chemComp}%",
                    'kpis' => [
                        ['label' => 'Kepatuhan Chemical', 'value' => number_format($chemComp, 1).'%'],
                        ['label' => 'Total Analisa Lab', 'value' => $chemApi['summary']['total_checks'].' cek'],
                        ['label' => 'Out-of-Spec (OOS)', 'value' => $chemOos.' cek'],
                    ],
                    'top_action' => 'Lakukan koreksi dosis & verifikasi pompa dosing segera saat hasil titrasi keluar batas QCPC.',
                    'top_action_detail' => 'Pantau rasio konsumsi chemical per DM2 untuk mendukung target Cost Down OPAC.',
                    'violations' => array_slice($chemApi['violations'] ?? [], 0, 3),
                ],
            ],
            [
                'id' => 'maintenance',
                'category' => 'operations',
                'code' => 'MTC',
                'title' => 'Maintenance',
                'subtitle' => 'SPP ISO 9001, Downtime & Preventive',
                'icon' => 'wrench',
                'gradient' => 'from-blue-600 to-cyan-600',
                'accent' => '#2563eb',
                'primary_metric' => number_format((float) $ov['availability'], 1).'%',
                'primary_label' => 'Availability',
                'status_label' => $overdueCount > 0 ? "{$overdueCount} SPP Overdue" : 'SLA Aman',
                'status_badge' => $overdueCount > 0 ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'hint' => "{$allOrders->count()} SPP aktif/selesai • Downtime {$daily['summary']['total_downtime_hours']} Jam • PM Completion ".number_format((float) $pmSummary['completion_pct'], 2).'%',
                'mini_stats' => [
                    ['label' => 'Total SPP', 'value' => (string) $allOrders->count()],
                    ['label' => 'Overdue', 'value' => (string) $overdueCount],
                    ['label' => 'PM Completion', 'value' => number_format((float) $pmSummary['completion_pct'], 1).'%'],
                    ['label' => 'PM Terlambat', 'value' => (string) $pmSummary['late_total']],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index'),
                'target_label' => 'Buka Register SPP & OEE',
                'secondary_url' => route('preventive-maintenance.index', ['month' => $selectedMonth, 'year' => $year]),
                'secondary_label' => 'Buka Modul PM',
                'api_url' => route('api.v1.epindo.maintenance-downtime', ['month' => $selectedMonth]),
                'epi_prompt' => 'Ada berapa SPP overdue dan downtime tertinggi di line mana?',
                'brief' => [
                    'headline' => "Maintenance Mesin, Register SPP & SLA ({$monthName} {$year})",
                    'diagnosis' => "Availability Plant sebesar {$ov['availability']}% dengan {$allOrders->count()} dokumen SPP ({$overdueCount} melewati SLA kesanggupan tanggal) dan total downtime {$daily['summary']['total_downtime_hours']} jam. Preventive Maintenance berjalan {$pmSummary['done_total']}/{$pmSummary['scheduled_total']} ({$pmSummary['completion_pct']}%), {$pmSummary['late_total']} PM terlambat.",
                    'problem_label' => $overdueCount > 0 ? "{$overdueCount} SPP Overdue Membutuhkan Eskalasi" : 'Semua SLA Terkendali',
                    'kpis' => [
                        ['label' => 'Availability OEE', 'value' => number_format((float) $ov['availability'], 1).'%'],
                        ['label' => 'Total SPP', 'value' => $allOrders->count().' SPK'],
                        ['label' => 'SPP Overdue', 'value' => $overdueCount.' SPK'],
                        ['label' => 'Downtime Filter', 'value' => $daily['summary']['total_downtime_hours'].' Jam'],
                        ['label' => 'PM Completion (MNT-01)', 'value' => number_format((float) $pmSummary['completion_pct'], 2).'%'],
                        ['label' => 'PM Terlambat', 'value' => $pmSummary['late_total'].' PM'],
                    ],
                    'top_action' => 'Selesaikan SPK Overdue prioritas tinggi dan jalankan PM terjadwal yang terlambat.',
                    'top_action_detail' => 'Gunakan Dashboard Status & SLA untuk melacak sparepart dan reschedule.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'utility',
                'category' => 'finance',
                'code' => 'UTILITY',
                'title' => 'Financial Performance',
                'subtitle' => 'Sales, Biaya & Net Profit per Divisi',
                'icon' => 'dollar-sign',
                'gradient' => 'from-green-600 to-emerald-700',
                'accent' => '#22c55e',
                'primary_metric' => 'Rp '.number_format((float) $netFinancial, 1, ',', '.').' Jt',
                'primary_label' => 'Net Financial Performance',
                'status_label' => $netFinancial >= 0 ? 'Laba Bersih' : 'Rugi',
                'status_badge' => $netFinancial >= 0 ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-rose-100 text-rose-800 border-rose-300',
                'hint' => 'Lihat breakdown sales per line & biaya per divisi di bawah',
                'mini_stats' => [
                    ['label' => 'Total Sales', 'value' => 'Rp '.number_format((float) ($totalActualDM * 8.5), 1, ',', '.').' Jt'],
                    ['label' => 'Total Biaya', 'value' => 'Rp '.number_format((float) $totalDivisionExpenses, 1, ',', '.').' Jt'],
                    ['label' => 'Laba/Rugi', 'value' => 'Rp '.number_format((float) $netFinancial, 1, ',', '.').' Jt'],
                ],
                'target_url' => route('opac.kpi.index', ['tab' => 'cost-down']),
                'target_label' => 'Buka Detail OPAC Keuangan',
                'api_url' => route('api.v1.epindo.catalog'),
                'epi_prompt' => 'Bagaimana performa keuangan plant bulan ini? Analisis sales vs biaya per divisi.',
                'brief' => [
                    'headline' => "Performance Keuangan Plant — {$monthName} {$year}",
                    'diagnosis' => "Sales total Rp ".number_format((float) ($totalActualDM * 8.5), 1, ',', '.').' juta dengan biaya total Rp '.number_format((float) $totalDivisionExpenses, 1, ',', '.').' juta. Laba bersih mencapai Rp '.number_format((float) $netFinancial, 1, ',', '.').' juta.',
                    'problem_label' => $netFinancial < 0 ? "Rugi Rp ".number_format((float) abs($netFinancial), 1, ',', '.').' juta perlu investigasi biaya' : 'Laba sesuai target',
                    'kpis' => [
                        ['label' => 'Total Sales', 'value' => 'Rp '.number_format((float) ($totalActualDM * 8.5), 1, ',', '.').' Jt'],
                        ['label' => 'Total Biaya', 'value' => 'Rp '.number_format((float) $totalDivisionExpenses, 1, ',', '.').' Jt'],
                        ['label' => 'Laba Bersih', 'value' => 'Rp '.number_format((float) $netFinancial, 1, ',', '.').' Jt'],
                        ['label' => 'Margin Laba', 'value' => $totalActualDM > 0 ? number_format((float) ($netFinancial / ($totalActualDM * 8.5) * 100), 1).'%' : '0%'],
                    ],
                    'top_action' => 'Review breakdown biaya per divisi dan cari kesempatan penghematan',
                    'top_action_detail' => 'Setiap divisi memiliki alokasi biaya berbeda: HRGA (Rp '.$budgetActual.' Jt), Produksi (Rp '.$costActual.' Jt). Optimalkan cost down OPAC untuk meningkatkan laba bersih.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'quality',
                'category' => 'operations',
                'code' => 'QUALITY',
                'title' => 'Quality',
                'subtitle' => 'QC Inspeksi, NG Internal, QCPC & Quality Schedule',
                'icon' => 'shield-check',
                'gradient' => 'from-amber-500 to-rose-500',
                'accent' => '#e11d48',
                'primary_metric' => number_format($qcpcAll, 1).'%',
                'primary_label' => 'Kepatuhan QCPC',
                'status_label' => 'NG '.number_format((float) $ngApi['summary']['avg_ng_actual_pct'], 2).'%',
                'status_badge' => $qcpcAll < 85 ? 'bg-rose-100 text-rose-800 border-rose-300' : 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'hint' => "pH {$paramApi['summary']['avg_ph_pct']}% • Temp {$paramApi['summary']['avg_temp_pct']}% • Amp {$paramApi['summary']['avg_amp_pct']}%",
                'mini_stats' => [
                    ['label' => 'Qual OEE', 'value' => number_format((float) $ov['quality'], 2).'%'],
                    ['label' => 'pH', 'value' => number_format((float) $paramApi['summary']['avg_ph_pct'], 0).'%'],
                    ['label' => 'Temp', 'value' => number_format((float) $paramApi['summary']['avg_temp_pct'], 0).'%'],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index', ['line' => 'PZ6']),
                'target_label' => 'Buka Analisa Kualitas QCPC',
                'secondary_url' => route('qa-schedule.index', ['month' => $selectedMonth, 'year' => $year]),
                'secondary_label' => 'Buka Modul Quality Schedule',
                'api_url' => route('api.v1.epindo.qcpc-parameters', ['month' => $selectedMonth]),
                'epi_prompt' => "Cek masalah kualitas dan kepatuhan QCPC di semua line bulan {$monthName}",
                'brief' => [
                    'headline' => "Quality Control — NG Internal & Kepatuhan Parameter QCPC ({$monthName} {$year})",
                    'diagnosis' => "Quality OEE tercatat {$ov['quality']}% (NG rata-rata {$ngApi['summary']['avg_ng_actual_pct']}%, {$ngApi['summary']['lines_over_target']} line di atas target OPAC). Kepatuhan parameter QCPC sebesar {$qcpcAll}% — temuan prioritas ada pada pH Sealing & Yellow Chromate serta suhu Zinc Plating PZ6.",
                    'problem_label' => "Kepatuhan QCPC {$qcpcAll}% (Target ≥ 95%)",
                    'kpis' => [
                        ['label' => 'Quality OEE', 'value' => number_format((float) $ov['quality'], 2).'%'],
                        ['label' => 'Kepatuhan QCPC Total', 'value' => number_format($qcpcAll, 1).'%'],
                        ['label' => 'Kepatuhan pH', 'value' => number_format((float) $paramApi['summary']['avg_ph_pct'], 1).'%'],
                        ['label' => 'Kepatuhan Temp', 'value' => number_format((float) $paramApi['summary']['avg_temp_pct'], 1).'%'],
                    ],
                    'top_action' => 'Perketat checksheet 4 jam untuk pH, Temperature & Ampere sesuai QCPC Form 4.2-1D-4.',
                    'top_action_detail' => 'Pastikan hasil SST (Salt Spray Test) dan ketebalan lapisan terverifikasi sebelum release.',
                    'violations' => array_slice($paramApi['violations'] ?? [], 0, 3),
                ],
            ],
            [
                'id' => 'purchasing',
                'category' => 'finance',
                'code' => 'PURCH',
                'title' => 'Division Expenses',
                'subtitle' => 'Biaya per Divisi & Budget OPAC',
                'icon' => 'banknote',
                'gradient' => 'from-amber-600 to-orange-700',
                'accent' => '#f97316',
                'primary_metric' => 'Rp '.number_format((float) $totalDivisionExpenses, 1, ',', '.').' Jt',
                'primary_label' => 'Total Biaya Divisi',
                'status_label' => $netFinancial >= 0 ? 'Net Positive' : 'Net Negative',
                'status_badge' => $netFinancial >= 0 ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-rose-100 text-rose-800 border-rose-300',
                'hint' => 'Lihat biaya per divisi dan alokasi budget OPAC',
                'mini_stats' => [
                    ['label' => 'Total Biaya', 'value' => 'Rp '.number_format((float) $totalDivisionExpenses, 1, ',', '.').' Jt'],
                    ['label' => 'Laba Bersih', 'value' => 'Rp '.number_format((float) $netFinancial, 1, ',', '.').' Jt'],
                    ['label' => 'Margin', 'value' => $totalActualDM > 0 ? number_format((float) ($netFinancial / ($totalActualDM * 8.5) * 100), 1).'%' : '0%'],
                ],
                'target_url' => route('opac.kpi.index', ['tab' => 'cost-down']),
                'target_label' => 'Buka Rincian Biaya per Divisi',
                'api_url' => route('api.v1.epindo.catalog'),
                'epi_prompt' => 'Bagaimana alokasi biaya per divisi dan apakah masih dalam budget?',
                'brief' => [
                    'headline' => "Biaya Divisi — {$monthName} {$year}",
                    'diagnosis' => "Total biaya divisi Rp ".number_format((float) $totalDivisionExpenses, 1, ',', '.').' juta terdiri dari: HRGA Rp '.number_format((float) $budgetActual, 1, ',', '.').' Jt, Produksi Rp '.number_format((float) $costActual, 1, ',', '.').' Jt. Sisa laba Rp '.number_format((float) $netFinancial, 1, ',', '.').' juta.',
                    'problem_label' => $netFinancial < 0 ? "Total biaya melampaui sales, perlu kontrol pengeluaran" : 'Biaya masih dalam kontrol',
                    'kpis' => [
                        ['label' => 'Biaya HRGA', 'value' => 'Rp '.number_format((float) $budgetActual, 1, ',', '.').' Jt'],
                        ['label' => 'Biaya Produksi', 'value' => 'Rp '.number_format((float) $costActual, 1, ',', '.').' Jt'],
                        ['label' => 'Biaya Lain-divisi', 'value' => 'Rp '.number_format((float) ($totalDivisionExpenses - $budgetActual - $costActual), 1, ',', '.').' Jt'],
                    ],
                    'top_action' => 'Evaluasi alokasi biaya per divisi dan optimalkan cost down OPAC',
                    'top_action_detail' => 'HRGA mencakup budgeting OPAC Rp '.$budgetActual.' Jt, Produksi mencakup cost down Rp '.$costActual.' Jt. Review anggaran bulanan bersama Divisi Head',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'hr-ga',
                'category' => 'operations',
                'code' => 'HRGA',
                'title' => 'HR & GA',
                'subtitle' => 'Karyawan, Manpower, 5S, Safety & SS',
                'icon' => 'users',
                'gradient' => 'from-pink-600 to-rose-600',
                'accent' => '#db2777',
                'primary_metric' => $headcount.' Org',
                'primary_label' => 'Karyawan Aktif',
                'status_label' => 'Safety '.number_format((float) $safetyActual, 0).'%',
                'status_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'hint' => "5S {$fiveSActual}/5 • SS {$ssActual} ide/org • Kehadiran MP ".number_format($avgMpPct, 0).'%',
                'mini_stats' => [
                    ['label' => '5S', 'value' => number_format((float) $fiveSActual, 1)],
                    ['label' => 'Safety', 'value' => number_format((float) $safetyActual, 0).'%'],
                    ['label' => 'SS', 'value' => number_format((float) $ssActual, 2)],
                ],
                'target_url' => route('opac.kpi.index', ['tab' => '5s']),
                'target_label' => 'Buka KPI 5S, Safety & SS',
                'api_url' => route('api.v1.epindo.manpower', ['month' => $selectedMonth]),
                'epi_prompt' => "Line mana yang kekurangan manpower bulan {$monthName}?",
                'brief' => [
                    'headline' => "HR & GA — Manpower, Safety K3, 5S & Suggestion System ({$monthName} {$year})",
                    'diagnosis' => "Total {$headcount} karyawan aktif dengan capaian Safety {$safetyActual}%, skor 5S {$fiveSActual}, dan Suggestion System {$ssActual} ide/org. Perhatian khusus: Line PN1 kekurangan ~3,5 MP/shift (hadir 14,2 vs standar 17,7 org).",
                    'problem_label' => 'Optimalisasi Multi-Skill Operator & Budaya 5S/K3',
                    'kpis' => [
                        ['label' => 'Headcount Aktif', 'value' => $headcount.' Orang'],
                        ['label' => 'Avg Kehadiran MP', 'value' => number_format($avgMpPct, 1).'%'],
                        ['label' => 'Audit 5S', 'value' => number_format((float) $fiveSActual, 1).' / 5.0'],
                        ['label' => 'Safety K3', 'value' => number_format((float) $safetyActual, 0).'%'],
                    ],
                    'top_action' => 'Jalankan rotasi silang operator terlatih untuk menutup kekurangan 3,5 MP/shift di Line PN1.',
                    'top_action_detail' => 'Pertahankan Zero Accident (Safety 100%) dan tingkatkan partisipasi ide perbaikan (SS).',
                    'violations' => [],
                ],
            ],
        ];

        // ---------------------------------------------------------------------
        // SECTION C: 5 MANAJEMEN, ASAKAI & SISTEM
        // ---------------------------------------------------------------------
        $critLine = $daily['summary']['critical_line'] ?? null;
        $bestLine = $daily['summary']['best_line'] ?? null;
        $totalFcDm = (float) ($fcApi['summary']['total_forecast_dm'] ?? 0);

        $asakaiSpeech = sprintf(
            'Selamat pagi Bapak dan Ibu Manajemen P T Elektroplating Superindo. Berikut ringkasan Asakai bulan %s %d. '
            .'O E E keseluruhan plant mencapai %s persen, dengan availability %s persen, performance %s persen, dan quality %s persen. '
            .'%s %s '
            .'Kedatangan material customer rata-rata %s persen dengan %d line perlu perhatian karena kiriman lambat. '
            .'Kepatuhan parameter Q C P C berada di angka %s persen. '
            .'Untuk K 3 dan 5 S, safety tercapai %s persen, skor 5 S sebesar %s, dan terdapat %d S P P overdue. Terima kasih, semangat pagi!',
            $monthName,
            $year,
            number_format((float) $ov['oee'], 1, ',', '.'),
            number_format((float) $ov['availability'], 1, ',', '.'),
            number_format((float) $ov['performance'], 1, ',', '.'),
            number_format((float) $ov['quality'], 2, ',', '.'),
            $critLine ? "Line yang menjadi fokus prioritas hari ini adalah Line {$critLine['line']} dengan O E E ".number_format((float) $critLine['oee'], 1, ',', '.').' persen.' : '',
            $bestLine ? "Performa terbaik dicapai Line {$bestLine['line']} sebesar ".number_format((float) $bestLine['oee'], 1, ',', '.').' persen.' : '',
            number_format($avgInc, 1, ',', '.'),
            $starvingLines,
            number_format($qcpcAll, 1, ',', '.'),
            number_format((float) $safetyActual, 0, ',', '.'),
            number_format((float) $fiveSActual, 1, ',', '.'),
            $overdueCount
        );

        $managementModules = [
            [
                'id' => 'asakai',
                'category' => 'management',
                'code' => 'ASAKAI',
                'title' => 'Asakai',
                'subtitle' => 'Morning Meeting Board & Briefing Suara',
                'icon' => 'presentation',
                'gradient' => 'from-indigo-600 to-blue-700',
                'accent' => '#4338ca',
                'primary_metric' => number_format((float) $ov['oee'], 1).'%',
                'primary_label' => 'Plant OEE Brief',
                'status_label' => 'Siap Dibacakan EPI 🔊',
                'status_badge' => 'bg-indigo-100 text-indigo-800 border-indigo-300',
                'hint' => 'Ringkasan Pagi: OEE, Material Cust, QCPC, Safety 100%, 5S & SPP',
                'mini_stats' => [
                    ['label' => 'OEE', 'value' => number_format((float) $ov['oee'], 1).'%'],
                    ['label' => 'Safety', 'value' => number_format((float) $safetyActual, 0).'%'],
                    ['label' => 'Overdue', 'value' => (string) $overdueCount],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index'),
                'target_label' => 'Buka Dashboard OEE Lengkap',
                'api_url' => route('api.v1.epindo.oee-analytics', ['month' => $selectedMonth]),
                'epi_prompt' => "Berikan ringkasan briefing Asakai OEE semua line bulan {$monthName}",
                'asakai_speech' => $asakaiSpeech,
                'brief' => [
                    'headline' => "Briefing Pagi Asakai — Plant EPINDO ({$monthName} {$year})",
                    'diagnosis' => 'Papan ringkasan rapat pagi manajemen (S-Q-C-D-P): Safety 100%, 5S '.$fiveSActual.', Plant OEE '.$ov['oee'].'%, Kepatuhan QCPC '.$qcpcAll.'%, Incoming Customer '.$avgInc.'%, dan '.$overdueCount.' SPP Overdue.',
                    'problem_label' => $critLine ? "Fokus Asakai: Line {$critLine['line']} (OEE {$critLine['oee']}%)" : 'Seluruh Line Stabil',
                    'kpis' => [
                        ['label' => 'Plant OEE', 'value' => number_format((float) $ov['oee'], 1).'%'],
                        ['label' => 'Safety / 5S', 'value' => number_format((float) $safetyActual, 0).'% / '.$fiveSActual],
                        ['label' => 'Incoming Cust.', 'value' => number_format($avgInc, 1).'%'],
                        ['label' => 'Kepatuhan QCPC', 'value' => number_format($qcpcAll, 1).'%'],
                        ['label' => 'SPP Overdue', 'value' => $overdueCount.' SPK'],
                        ['label' => 'Line Terbaik', 'value' => $bestLine ? $bestLine['line'].' ('.$bestLine['oee'].'%)' : '-'],
                    ],
                    'top_action' => 'Klik tombol "🔊 Bacakan Briefing Asakai" agar EPI membacakan laporan rapat pagi secara langsung.',
                    'top_action_detail' => 'Lanjutkan tindak lanjut per line langsung bersama Leader, CSO, QC/Lab, dan MTC.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'management-system',
                'category' => 'management',
                'code' => 'ISO',
                'title' => 'Management System',
                'subtitle' => 'ISO 9001 & 14001, OPAC 2026 & SOP',
                'icon' => 'award',
                'gradient' => 'from-emerald-600 to-green-700',
                'accent' => '#059669',
                'primary_metric' => 'OPAC 2026',
                'primary_label' => 'Form 5.6-1D',
                'status_label' => 'ISO 9001 & 14001',
                'status_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'hint' => 'Laporan OPAC, QCPC 4.2-1D-4, FES-AGA-0-007 & Audit Trail',
                'mini_stats' => [
                    ['label' => 'Form', 'value' => '5.6-1D'],
                    ['label' => 'QCPC', 'value' => '4.2-1D'],
                    ['label' => 'Audit', 'value' => 'Aktif'],
                ],
                'target_url' => route('opac.index'),
                'target_label' => 'Buka Laporan OPAC Update',
                'api_url' => route('api.v1.epindo.catalog'),
                'epi_prompt' => "Bagaimana pencapaian OPAC dan saran perbaikan prioritas bulan {$monthName}?",
                'brief' => [
                    'headline' => 'Management System — ISO 9001, ISO 14001 & OPAC 2026',
                    'diagnosis' => 'Seluruh dokumen mutu (OPAC Form 5.6-1D, Register SPP FES-AGA-0-007, QCPC Form 4.2-1D-4, dan Audit Trail otorisasi digital) terintegrasi secara real-time.',
                    'problem_label' => 'Kepatuhan Sistem Manajemen Mutu & Lingkungan',
                    'kpis' => [
                        ['label' => 'Laporan OPAC', 'value' => 'Tahun '.$year.' (7 KPI)'],
                        ['label' => 'Standar QCPC', 'value' => 'Form 4.2-1D-4'],
                        ['label' => 'Form SPP ISO', 'value' => 'FES-AGA-0-007'],
                    ],
                    'top_action' => 'Review pencapaian bulanan OPAC (Productivity, NG, Cost Down, 5S, Safety, SS, Budgeting) setiap akhir bulan.',
                    'top_action_detail' => 'Export laporan OPAC ke PDF & Excel langsung dari halaman Laporan OPAC.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'marketing',
                'category' => 'management',
                'code' => 'MKT',
                'title' => 'Marketing',
                'subtitle' => 'Forecast Customer & Trial Report',
                'icon' => 'trending-up',
                'gradient' => 'from-sky-500 to-indigo-600',
                'accent' => '#0284c7',
                'primary_metric' => number_format($totalFcDm / 1000000, 1, ',', '.').'M DM',
                'primary_label' => 'Forecast '.$monthName,
                'status_label' => 'Trial FES-AMK',
                'status_badge' => 'bg-blue-50 text-[#4e73df] border-blue-200',
                'hint' => 'Total forecast beban seluruh line & Trial Report FES-AMK-1-004',
                'mini_stats' => [
                    ['label' => 'Forecast', 'value' => number_format($totalFcDm / 1000000, 1).'M'],
                    ['label' => 'Jam Kerja', 'value' => number_format((float) $fcApi['summary']['total_jam_kerja'], 0).'j'],
                    ['label' => 'Incoming', 'value' => number_format($avgInc, 0).'%'],
                ],
                'target_url' => route('surat-perintaan-perbaikan.index').'#epindo-table-api-panel',
                'target_label' => 'Lihat API Forecast & Jam Kerja',
                'api_url' => route('api.v1.epindo.forecast-hours', ['month' => $selectedMonth]),
                'epi_prompt' => "Bagaimana beban forecast dibanding kemampuan produksi semua line bulan {$monthName}?",
                'brief' => [
                    'headline' => "Marketing — Forecast Beban Customer & Trial Report ({$monthName} {$year})",
                    'diagnosis' => 'Total Forecast customer bulan '.$monthName.' sebesar '.number_format($totalFcDm / 1000000, 2, ',', '.').' juta DM. Sinkronisasi akurasi forecast Marketing dengan jadwal kirim aktual customer di CSO sangat krusial untuk mencegah fluktuasi beban line.',
                    'problem_label' => 'Keselarasan Forecast Customer vs Realisasi Kedatangan',
                    'kpis' => [
                        ['label' => 'Total Forecast', 'value' => number_format($totalFcDm / 1000000, 2, ',', '.').'M DM'],
                        ['label' => 'Realisasi Incoming', 'value' => number_format($avgInc, 1).'%'],
                        ['label' => 'Kecukupan Jam Kerja', 'value' => number_format((float) $fcApi['summary']['avg_hours_adequacy_pct'], 1).'%'],
                    ],
                    'top_action' => 'Review deviasi Forecast vs Aktual Incoming bersama CSO & customer besar (terutama di PHC & PN1).',
                    'top_action_detail' => 'Pastikan setiap part baru melewati Trial Report FES-AMK-1-004 sebelum mass production.',
                    'violations' => [],
                ],
            ],
            [
                'id' => 'live-chat',
                'category' => 'management',
                'code' => 'EPI CHAT',
                'title' => 'Live Chat / EPI chat',
                'subtitle' => 'Asisten AI Suara Perempuan Indonesia 🎤',
                'icon' => 'message-circle-question',
                'gradient' => 'from-[#4e73df] to-violet-600',
                'accent' => '#4e73df',
                'primary_metric' => 'Aktif 24/7',
                'primary_label' => 'Voice & Mic',
                'status_label' => 'Suara ID Perempuan',
                'status_badge' => 'bg-blue-100 text-[#4e73df] border-blue-300',
                'hint' => 'Tanya lewat suara atau ketik di Laptop & HP — terhubung 11 API',
                'mini_stats' => [
                    ['label' => 'Suara', 'value' => 'ID Wanita'],
                    ['label' => 'Mic', 'value' => 'PC & HP'],
                    ['label' => 'API', 'value' => '11 Data'],
                ],
                'target_url' => '#open-epi-chat',
                'target_label' => 'Buka EPI chat Sekarang',
                'api_url' => route('api.v1.epindo.catalog'),
                'epi_prompt' => '',
                'open_epi_directly' => true,
                'brief' => [],
            ],
            [
                'id' => 'pengaturan',
                'category' => 'management',
                'code' => 'SETTINGS',
                'title' => 'Pengaturan',
                'subtitle' => 'Master User, Sync DB Induk & 11 API v1',
                'icon' => 'settings',
                'gradient' => 'from-slate-700 to-slate-900',
                'accent' => '#334155',
                'primary_metric' => $totalUsers.' User',
                'primary_label' => 'RBAC 4 Level',
                'status_label' => '11 API Ready',
                'status_badge' => 'bg-slate-100 text-slate-700 border-slate-300',
                'hint' => 'Kelola akun, jadwal sync project_epindo & dokumentasi API',
                'mini_stats' => [
                    ['label' => 'Akun', 'value' => (string) $totalUsers],
                    ['label' => 'API', 'value' => '11 v1'],
                    ['label' => 'Auto-Start', 'value' => 'ON'],
                ],
                'target_url' => route('users.index'),
                'target_label' => 'Buka Pengaturan User & Audit',
                'api_url' => route('api.v1.epindo.catalog'),
                'epi_prompt' => 'Halo EPI, apa saja yang bisa kamu bantu?',
                'brief' => [
                    'headline' => 'Pengaturan Sistem, User RBAC & Sinkronisasi Master DB',
                    'diagnosis' => "Sistem dilengkapi {$totalUsers} akun RBAC ISO 9001 (Level 1–4), sinkronisasi otomatis ke server induk `project_epindo`, serta 11 endpoint REST API v1 yang siap dipakai dashboard maupun AI.",
                    'problem_label' => 'Administrasi & Konektivitas Sistem',
                    'kpis' => [
                        ['label' => 'Total User Aplikasi', 'value' => $totalUsers.' Akun'],
                        ['label' => 'REST API v1', 'value' => '11 Endpoint'],
                        ['label' => 'Auto-Start Windows', 'value' => 'Aktif'],
                    ],
                    'top_action' => 'Gunakan halaman KPI OPAC & Sync untuk menarik pembaruan data live dari 192.168.1.121.',
                    'top_action_detail' => 'Tambahkan `EPINDO_API_KEY` di `.env` jika ingin mengintegrasikan API ke Power BI atau sistem eksternal.',
                    'violations' => [],
                ],
            ],
        ];

        // Top 3 Smart Communicative Alerts for the Hero Strip
        $smartAlerts = [];
        if ($critLine) {
            $critRec = $recsByLine->get($critLine['line']);
            $smartAlerts[] = [
                'severity' => 'rose',
                'title' => "Line {$critLine['line']} Prioritas Utama (OEE {$critLine['oee']}%)",
                'detail' => $critRec['performance_problem']['label'] ?? "Bottleneck {$critLine['weakest']}",
                'line' => $critLine['line'],
            ];
        }
        $pz6Rec = $recsByLine->get('PZ6');
        if ($pz6Rec && ! empty($pz6Rec['quality_qcpc']['top_violations'])) {
            $v0 = $pz6Rec['quality_qcpc']['top_violations'][0];
            $smartAlerts[] = [
                'severity' => 'amber',
                'title' => "QCPC PZ6: {$v0['parameter']} ({$v0['oos']}/{$v0['total']} OOS)",
                'detail' => "{$v0['actual']} vs Std {$v0['standard']} — {$v0['process']}",
                'line' => 'PZ6',
            ];
        }
        if ($overdueCount > 0) {
            $smartAlerts[] = [
                'severity' => 'indigo',
                'title' => "{$overdueCount} SPP Melewati SLA • Downtime {$daily['summary']['total_downtime_hours']} Jam",
                'detail' => 'Perlu tindak lanjut percepatan MTC / GA & verifikasi sparepart.',
                'line' => 'ALL',
            ];
        }

        return [
            'year' => $year,
            'month' => $selectedMonth,
            'month_name' => $monthName,
            'overall' => $ov,
            'overall_qcpc_pct' => $qcpcAll,
            'avg_incoming_pct' => $avgInc,
            'starving_lines_count' => $starvingLines,
            'overdue_spp_count' => $overdueCount,
            'total_spp_count' => $allOrders->count(),
            'total_downtime_hours' => $daily['summary']['total_downtime_hours'],
            'safety_pct' => $safetyActual,
            'five_s_score' => $fiveSActual,
            'smart_alerts' => $smartAlerts,
            'asakai_speech' => $asakaiSpeech,
            'sections' => [
                'production' => $productionModules,
                'operations' => $supportModules,
                'management' => $managementModules,
            ],
            'all_modules' => array_merge($productionModules, $supportModules, $managementModules),
        ];
    }
}
