<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\OpacCostDown;
use App\Models\SalesTargetMonthly;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * EPI chat — EPINDO Production Intelligence Conversational Assistant.
 *
 * Answers natural-language Indonesian questions (typed or spoken via Laptop/HP mic)
 * by directly querying the modular EPINDO Per-Table REST API services (`EpindoTableApiService`),
 * producing both rich visual answers and clean natural Indonesian female `speech_text`.
 */
class EpiChatService
{
    private const MONTH_MAP = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'ags' => 8, 'agt' => 8,
        'september' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12,
    ];

    public function __construct(
        private readonly EpindoTableApiService $tableApi,
        private readonly MaterialMonitoringService $materialService,
        private readonly PreventiveMaintenanceService $pmService,
    ) {}

    /**
     * Process a user question and return structured chat response + natural Indonesian speech script.
     */
    public function answer(
        string $question,
        int $year = 2026,
        int $month = 11,
        string $activeLine = 'ALL',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?Carbon $referenceDate = null,
        string $userName = '',
        ?User $user = null
    ): array {
        $q = trim($question);
        $qLower = mb_strtolower($q);

        // Extract line & month mentioned in spoken/typed Indonesian text
        $detectedLine = $this->detectLine($qLower) ?? $this->normalizeLine($activeLine);
        $detectedMonth = $this->detectMonth($qLower) ?? $month;
        $monthName = $this->monthName($detectedMonth);

        // Detect conversational intent
        $intent = $this->detectIntent($qLower);

        $firstName = $userName !== '' ? explode(' ', trim($userName))[0] : ($user?->name ? explode(' ', trim($user->name))[0] : 'Pak/Bu');
        $greetingPrefix = "Halo {$firstName}, ";

        return match ($intent) {
            'greeting' => $this->handleGreeting($firstName, $detectedLine, $monthName),
            'financial_sales' => $this->handleFinancialSales($user, $firstName, $year, $detectedMonth, $monthName, $detectedLine),
            'preventive_maintenance' => $this->handlePreventiveMaintenance($qLower, $year, $detectedMonth, $monthName, $detectedLine, $referenceDate),
            'material_monitoring' => $this->handleMaterialMonitoring($year, $detectedMonth, $monthName, $detectedLine, $referenceDate),
            'kpi_summary' => $this->handleKpiSummary($qLower, $year, $detectedMonth, $monthName, $detectedLine),
            'qcpc_quality' => $this->handleQcpcQuality($year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'customer_incoming' => $this->handleCustomerIncoming($year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'jig' => $this->handleJig($year, $detectedMonth, $monthName, $detectedLine),
            'manpower' => $this->handleManpower($year, $detectedMonth, $monthName, $detectedLine),
            'maintenance_spp' => $this->handleMaintenanceSpp($year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo),
            'forecast_capacity' => $this->handleForecastCapacity($year, $detectedMonth, $monthName, $detectedLine),
            'recommendations' => $this->handleRecommendations($year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'oee_overview' => $this->handleOeeOverview($greetingPrefix, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            default => $this->handleExternalKnowledge($q, $firstName, $detectedLine, $monthName),
        };
    }

    private function handleGreeting(string $firstName, string $line, string $monthName): array
    {
        $scopeText = $line === 'ALL' ? 'seluruh line produksi EPINDO' : "Line {$line}";
        $reply = "Halo {$firstName}! Saya **EPI**, asisten pintar PT. Elektroplating Superindo.\n\n"
            ."Saya terhubung langsung ke data ERP & sistem operasional ({$scopeText}, periode {$monthName}). Anda bisa ketik atau klik mikrofon untuk menanyakan:\n"
            ."• **Preventive Maintenance**: jadwal harian per line, checksheet mesin, beban berat hari Sabtu, & carry-over tugas terlewat\n"
            ."• **KPI Sistem & OPAC**: pencapaian KPI otomatis per departemen (Marketing, CSO, Produksi, Engineering, QA, Purchasing, Finance, HRD, SHE, Maintenance, Incoming)\n"
            ."• **OEE & Produksi**: Availability, Performance, Quality, Forecast vs Kapasitas, dan Manpower\n"
            ."• **QCPC, Incoming & SPP**: kepatuhan kimia/pH/ampere, penerimaan SJ & nama part Incoming, Jig, serta SPP Overdue / Downtime";

        $speech = "Halo {$firstName}, saya Epi, asisten pintar P T Elektroplating Superindo. Saya siap membantu cek jadwal preventive maintenance, K P I sistem, O E E, incoming material, Q C P C, jig, manpower, hingga S P P. Silakan tanya apa saja ya.";

        return $this->pack(
            'greeting',
            $reply,
            $speech,
            ['catalog'],
            [
                ['label' => 'Asisten', 'value' => 'EPI chat Aktif'],
                ['label' => 'Scope Aktif', 'value' => $line === 'ALL' ? 'Semua Line' : 'Line '.$line],
            ],
            [
                'Bagaimana OEE semua line bulan ini?',
                'Jadwal Preventive Maintenance tanggal 15 Desember?',
                'Ringkasan KPI sistem bulan ini?',
                'Cek masalah kualitas QCPC di PZ6',
            ],
            $line,
            $monthName
        );
    }

    private function handleOeeOverview(
        string $greetingPrefix,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $refDate
    ): array {
        $oeePayload = $this->tableApi->oeeAnalytics($year, $month, $line, $dateFrom, $dateTo, $refDate);
        $oee = $oeePayload['oee'];
        $ov = $oee['overall'];
        $daily = $oee['daily_analytics'];
        $recs = $daily['line_recommendations'] ?? [];
        $crit = $daily['summary']['critical_line'] ?? null;
        $best = $daily['summary']['best_line'] ?? null;
        $qcpcPct = $daily['overall_qcpc_compliance_pct'] ?? 0;

        if ($line !== 'ALL' && ! empty($recs)) {
            $r = $recs[0];
            $prob = $r['performance_problem']['label'] ?? '-';
            $weakQ = $r['quality_qcpc']['weakest_parameter']['label'] ?? '-';
            $reply = "📊 **Ringkasan OEE Line {$line} ({$monthName} {$year})**\n"
                ."• **OEE:** {$this->idNum($r['oee'])}% (Target 85%, status: {$r['priority_label']})\n"
                ."• **Pilar:** Availability **{$this->idNum($r['availability'])}%** • Performance **{$this->idNum($r['performance'])}%** • Quality **{$this->idNum($r['quality'], 2)}%**\n"
                ."• **Diagnosa Performance:** {$prob}\n"
                ."• **Kepatuhan QCPC Kualitas:** {$this->idNum($r['quality_qcpc']['overall_compliance_pct'])}% (terlemah: {$weakQ})\n"
                ."• **Proyeksi Perbaikan:** berpotensi naik ke **{$this->idNum($r['projected_oee'])}%** (+{$this->idNum($r['uplift_pct'])}%).";

            $speech = "{$greetingPrefix}untuk {$this->speakLine($line)} bulan {$monthName}, O E E tercatat {$this->idNum($r['oee'])} persen, dengan availability {$this->idNum($r['availability'])} persen, performance {$this->idNum($r['performance'])} persen, dan quality {$this->idNum($r['quality'], 2)} persen. Fokus perbaikan utama ada pada pilar {$r['weakest_pillar']}, sementara kepatuhan parameter Q C P C berada di angka {$this->idNum($r['quality_qcpc']['overall_compliance_pct'])} persen.";
        } else {
            $critLine = $crit ? "Line **{$crit['line']}** ({$this->idNum($crit['oee'])}%, bottleneck {$crit['weakest']})" : '-';
            $bestLine = $best ? "Line **{$best['line']}** ({$this->idNum($best['oee'])}%)" : '-';
            $reply = "📊 **Ringkasan OEE Plant EPINDO — Semua 6 Line ({$monthName} {$year})**\n"
                ."• **OEE Keseluruhan:** **{$this->idNum($ov['oee'])}%** ({$ov['grade']['label']})\n"
                ."• **Pilar:** Availability **{$this->idNum($ov['availability'])}%** • Performance **{$this->idNum($ov['performance'])}%** • Quality **{$this->idNum($ov['quality'], 2)}%**\n"
                ."• **Line Kritis (Fokus Utama):** {$critLine}\n"
                ."• **Line Terbaik:** {$bestLine}\n"
                ."• **Kepatuhan QCPC Plant:** **{$this->idNum($qcpcPct)}%** • **Total Downtime Filter:** {$daily['summary']['total_downtime_hours']} Jam.";

            $speech = "{$greetingPrefix}O E E keseluruhan Plant Epindo bulan {$monthName} sebesar {$this->idNum($ov['oee'])} persen. "
                .($crit ? "Line yang paling perlu perhatian adalah {$this->speakLine($crit['line'])} dengan O E E {$this->idNum($crit['oee'])} persen, " : '')
                .($best ? "sedangkan performa tertinggi dicapai {$this->speakLine($best['line'])} sebesar {$this->idNum($best['oee'])} persen. " : '')
                ."Rata-rata kepatuhan Q C P C saat ini {$this->idNum($qcpcPct)} persen.";
        }

        return $this->pack(
            'oee_overview',
            $reply,
            $speech,
            ['oee-analytics'],
            [
                ['label' => 'OEE', 'value' => $this->idNum($ov['oee']).'%'],
                ['label' => 'Availability', 'value' => $this->idNum($ov['availability']).'%'],
                ['label' => 'Performance', 'value' => $this->idNum($ov['performance']).'%'],
                ['label' => 'Kepatuhan QCPC', 'value' => $this->idNum($qcpcPct).'%'],
            ],
            [
                'Kenapa produksi '.($crit['line'] ?? 'PN1').' lambat?',
                'Cek temuan QCPC '.($line === 'ALL' ? 'PZ6' : $line),
                'Apa saran perbaikan untuk '.($crit['line'] ?? 'PN1').'?',
            ],
            $line,
            $monthName
        );
    }

    private function handleCustomerIncoming(
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $refDate
    ): array {
        $incApi = $this->tableApi->customerIncoming($year, $month, $line);
        $oeePayload = $this->tableApi->oeeAnalytics($year, $month, $line, $dateFrom, $dateTo, $refDate);
        $recs = collect($oeePayload['oee']['daily_analytics']['line_recommendations'] ?? []);
        $rows = collect($incApi['records'] ?? [])->sortBy('incoming_pct')->values();

        if ($line !== 'ALL' && $rows->isNotEmpty()) {
            $r = $rows->first();
            $rec = $recs->firstWhere('line', $line);
            $prob = $rec['performance_problem'] ?? null;

            $reply = "🚚 **Analisa Kedatangan Material Customer — Line {$line} ({$monthName} {$year})**\n"
                ."• **Pencapaian Incoming Customer:** **{$this->idNum($r['incoming_pct'])}%** dari plan\n"
                .'• **Volume Material:** Aktual **'.number_format($r['actual_dm'], 0, ',', '.').' DM** vs Plan **'.number_format($r['plan_dm'], 0, ',', '.')." DM**\n"
                ."• **Hari Kedatangan Lambat (<85%):** **{$r['slow_days']} dari {$r['days_count']} hari** ({$r['starvation_risk']})\n"
                .($prob ? "• **Diagnosa Produksi:** {$prob['summary']}" : '');

            $isSlow = $r['incoming_pct'] < 90 || $r['slow_days'] >= 8;
            $speech = "Untuk {$this->speakLine($line)} bulan {$monthName}, kedatangan material dari customer mencapai {$this->idNum($r['incoming_pct'])} persen dengan {$r['slow_days']} hari kedatangan lambat dari {$r['days_count']} hari kerja. "
                .($isSlow
                    ? 'Karena Epindo adalah perusahaan jasa pelapisan logam, keterlambatan kiriman material customer ini membuat produksi berjalan slow akibat menunggu material. Disarankan tim C S O melakukan konfirmasi jadwal kirim H minus satu dengan customer.'
                    : 'Pasokan material customer tergolong lancar sehingga aliran produksi tetap terjaga.');
        } else {
            $worst = $rows->first();
            $slowLines = $rows->filter(fn ($x) => $x['incoming_pct'] < 90 || $x['slow_days'] >= 8);
            $linesText = $slowLines->map(fn ($x) => "• **{$x['line']}**: {$this->idNum($x['incoming_pct'])}% ({$x['slow_days']}/{$x['days_count']} hr <85%)")->implode("\n");

            $reply = "🚚 **Analisa Kedatangan Material Customer — Semua Line ({$monthName} {$year})**\n"
                ."Karena PT. Elektroplating Superindo adalah perusahaan **jasa pelapisan logam** (material dari customer), keterlambatan material customer langsung membuat produksi *slow*.\n\n"
                ."• **Rata-rata Incoming Plant:** **{$this->idNum($incApi['summary']['avg_incoming_pct'])}%**\n"
                ."• **Line Terdampak Keterlambatan Material Customer ({$slowLines->count()} line):**\n"
                .($linesText !== '' ? $linesText : '• Semua line memiliki pasokan material customer yang cukup lancar.');

            $speech = "Berdasarkan data laporan C S O bulan {$monthName}, rata-rata kedatangan material customer adalah {$this->idNum($incApi['summary']['avg_incoming_pct'])} persen. "
                .($worst ? "Line yang paling terdampak keterlambatan material customer adalah {$this->speakLine($worst['line'])} dengan pencapaian hanya {$this->idNum($worst['incoming_pct'])} persen dan {$worst['slow_days']} hari lambat, sehingga menyebabkan produksi di line tersebut berjalan slow." : 'Semua line berjalan lancar.');
        }

        return $this->pack(
            'customer_incoming',
            $reply,
            $speech,
            ['customer-incoming', 'oee-analytics'],
            [
                ['label' => 'Avg Incoming', 'value' => $this->idNum($incApi['summary']['avg_incoming_pct']).'%'],
                ['label' => 'Total Hari Lambat', 'value' => $incApi['summary']['total_slow_days'].' Hari'],
                ['label' => 'Line Starving', 'value' => $incApi['summary']['lines_starving_count'].' Line'],
            ],
            [
                'Bagaimana kemampuan produksi dan forecast?',
                'Cek ketersediaan jig dan manpower',
                'Apa saran perbaikan untuk '.($rows->first()['line'] ?? 'PN1').'?',
            ],
            $line,
            $monthName
        );
    }

    private function handleQcpcQuality(
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $refDate
    ): array {
        $chemApi = $this->tableApi->qcpcChemical($year, $month, $line);
        $paramApi = $this->tableApi->qcpcParameters($year, $month, $line);
        $ngApi = $this->tableApi->qualityNg($year, $month, $line);
        $oeePayload = $this->tableApi->oeeAnalytics($year, $month, $line, $dateFrom, $dateTo, $refDate);
        $daily = $oeePayload['oee']['daily_analytics'];
        $recs = collect($daily['line_recommendations'] ?? []);

        if ($line !== 'ALL') {
            $rec = $recs->firstWhere('line', $line);
            $qcpc = $rec['quality_qcpc'] ?? null;
            $viols = array_slice($qcpc['top_violations'] ?? [], 0, 3);
            $violLines = collect($viols)->map(fn ($v) => "• **{$v['parameter']}** ({$v['process']}): {$v['actual']} vs Std QCPC `{$v['standard']}` ({$v['oos']}/{$v['total']} OOS) — {$v['impact']}")->implode("\n");
            $pMap = collect($qcpc['parameters'] ?? [])->keyBy('key');

            $reply = "🧪 **Analisa Kualitas & Kepatuhan QCPC — Line {$line} ({$monthName} {$year})**\n"
                ."• **Kepatuhan Total QCPC:** **{$this->idNum($qcpc['overall_compliance_pct'] ?? 0)}%** | **NG Aktual:** {$this->idNum($rec['opac_stats']['ng_actual'] ?? 0, 2)}% (Target {$this->idNum($rec['opac_stats']['ng_target'] ?? 0, 2)}%)\n"
                ."• **Rincian Parameter:** Chemical **{$this->idNum($pMap->get('chemical')['score'] ?? 0)}%** • pH **{$this->idNum($pMap->get('ph')['score'] ?? 0)}%** • Temperature **{$this->idNum($pMap->get('temperature')['score'] ?? 0)}%** • Ampere **{$this->idNum($pMap->get('other')['score'] ?? 0)}%**\n"
                ."• **Temuan Out-of-Spec (OOS) Utama:**\n".($violLines !== '' ? $violLines : '• Tidak ada pelanggaran OOS mayor.');

            $topV = $viols[0] ?? null;
            $speech = "Untuk analisa kualitas Q C P C {$this->speakLine($line)} bulan {$monthName}, kepatuhan parameter proses tercatat {$this->idNum($qcpc['overall_compliance_pct'] ?? 0)} persen, dengan konsentrasi chemical {$this->idNum($pMap->get('chemical')['score'] ?? 0)} persen, p H {$this->idNum($pMap->get('ph')['score'] ?? 0)} persen, dan temperatur {$this->idNum($pMap->get('temperature')['score'] ?? 0)} persen. "
                .($topV ? "Temuan paling kritis ada pada {$topV['parameter']} di proses {$topV['process']} sebanyak {$topV['oos']} kali di luar standar {$this->speakUnits($topV['standard'])}, yang berdampak {$topV['impact']}." : 'Parameter proses berada dalam batas kendali.');
        } else {
            $weakQ = $daily['weakest_qcpc_parameter'] ?? null;
            $lowestLineRec = $recs->sortBy('quality_qcpc.overall_compliance_pct')->first();
            $reply = "🧪 **Analisa Kualitas & Kepatuhan QCPC — Semua Line ({$monthName} {$year})**\n"
                ."• **Kepatuhan QCPC Rata-rata Plant:** **{$this->idNum($daily['overall_qcpc_compliance_pct'])}%**\n"
                ."• **Konsentrasi Chemical (Lab):** {$this->idNum($chemApi['summary']['compliance_pct'])}% ({$chemApi['summary']['total_oos']} cek OOS)\n"
                ."• **pH Larutan:** {$this->idNum($paramApi['summary']['avg_ph_pct'])}% • **Temperature:** {$this->idNum($paramApi['summary']['avg_temp_pct'])}% • **Ampere:** {$this->idNum($paramApi['summary']['avg_amp_pct'])}%\n"
                ."• **NG Internal Rata-rata:** {$this->idNum($ngApi['summary']['avg_ng_actual_pct'], 2)}% ({$ngApi['summary']['lines_over_target']} line di atas target OPAC)\n"
                .($lowestLineRec ? "• **Kepatuhan QCPC Terendah:** Line **{$lowestLineRec['line']}** ({$this->idNum($lowestLineRec['quality_qcpc']['overall_compliance_pct'])}%)." : '');

            $speech = "Untuk kualitas Q C P C seluruh line bulan {$monthName}, rata-rata kepatuhan parameter proses sebesar {$this->idNum($daily['overall_qcpc_compliance_pct'])} persen. "
                .($weakQ ? "Parameter yang paling sering keluar batas standar adalah {$weakQ['label']} dengan kepatuhan {$this->idNum($weakQ['avg_score'])} persen. " : '')
                .($lowestLineRec ? "Line dengan kepatuhan Q C P C terendah adalah {$this->speakLine($lowestLineRec['line'])} sebesar {$this->idNum($lowestLineRec['quality_qcpc']['overall_compliance_pct'])} persen." : '');
        }

        return $this->pack(
            'qcpc_quality',
            $reply,
            $speech,
            ['qcpc-chemical', 'qcpc-parameters', 'quality-ng'],
            [
                ['label' => 'QCPC Chemical', 'value' => $this->idNum($chemApi['summary']['compliance_pct']).'%'],
                ['label' => 'QCPC pH', 'value' => $this->idNum($paramApi['summary']['avg_ph_pct']).'%'],
                ['label' => 'QCPC Temp', 'value' => $this->idNum($paramApi['summary']['avg_temp_pct']).'%'],
                ['label' => 'Avg NG%', 'value' => $this->idNum($ngApi['summary']['avg_ng_actual_pct'], 2).'%'],
            ],
            [
                'Cek temuan QCPC PZ6',
                'Bagaimana kualitas QCPC PEN?',
                'Saran perbaikan kualitas '.($line === 'ALL' ? 'PZ6' : $line),
            ],
            $line,
            $monthName
        );
    }

    private function handleJig(int $year, int $month, string $monthName, string $line): array
    {
        $api = $this->tableApi->jigAvailability($year, $month, $line);
        $rows = collect($api['records'] ?? []);
        $topRepair = $rows->sortByDesc('repair_cases_year')->first();
        $topNotReady = $rows->sortByDesc('jig_not_ready')->first();

        $listText = $rows->map(fn ($r) => "• **{$r['line']}**: {$r['jig_ready']}/{$r['jig_total']} Ready ({$this->idNum($r['ready_pct'])}%) • {$r['parts_mapped']} Part • **{$r['repair_cases_year']}** kasus repair")->implode("\n");

        $reply = "🔧 **Ketersediaan Jig terhadap Part ({$monthName} {$year})**\n"
            ."• **Total Jig:** {$api['summary']['total_jig_ready']} / {$api['summary']['total_jig_units']} unit siap pakai ({$api['summary']['total_jig_not_ready']} belum ready)\n"
            ."• **Total Part Termapping:** {$api['summary']['total_parts_mapped']} part • **Kasus Repair Jig 2026:** {$api['summary']['total_repair_cases']} kasus\n\n{$listText}";

        $speech = "Ketersediaan jig tercatat {$api['summary']['total_jig_ready']} unit siap pakai dari total {$api['summary']['total_jig_units']} unit untuk {$api['summary']['total_parts_mapped']} part aktif. "
            .($topRepair ? "Kasus repair jig tertinggi ada di {$this->speakLine($topRepair['line'])} sebanyak {$topRepair['repair_cases_year']} kasus, " : '')
            .($topNotReady && $topNotReady['jig_not_ready'] > 0 ? "sedangkan unit jig yang belum ready terbanyak di {$this->speakLine($topNotReady['line'])} sebanyak {$topNotReady['jig_not_ready']} unit." : 'dan kondisi kesiapan jig secara umum terjaga.');

        return $this->pack(
            'jig',
            $reply,
            $speech,
            ['jig-availability'],
            [
                ['label' => 'Jig Ready', 'value' => $api['summary']['total_jig_ready'].'/'.$api['summary']['total_jig_units']],
                ['label' => 'Belum Ready', 'value' => $api['summary']['total_jig_not_ready'].' Unit'],
                ['label' => 'Repair Jig', 'value' => $api['summary']['total_repair_cases'].' Kasus'],
            ],
            [
                'Bagaimana kehadiran manpower?',
                'Cek kedatangan material customer',
                'Bagaimana OEE keseluruhan?',
            ],
            $line,
            $monthName
        );
    }

    private function handleManpower(int $year, int $month, string $monthName, string $line): array
    {
        $api = $this->tableApi->manpower($year, $month, $line);
        $rows = collect($api['records'] ?? []);
        $shortLines = $rows->filter(fn ($r) => $r['mp_diff'] < -0.5);
        $listText = $rows->map(fn ($r) => "• **{$r['line']}**: Aktual **{$this->idNum($r['mp_actual_avg'])}** vs Standar {$this->idNum($r['mp_standard'])} Org ({$this->idNum($r['attendance_ratio_pct'])}% — {$r['status_label']})")->implode("\n");

        $reply = "👷 **Kehadiran Manpower vs Standar ({$monthName} {$year})**\n"
            ."• **Total Headcount Aktif EPINDO:** {$api['summary']['active_headcount']} karyawan\n"
            ."• **Rata-rata Kehadiran MP:** {$this->idNum($api['summary']['avg_attendance_pct'])}%\n\n{$listText}";

        $worst = $shortLines->sortBy('attendance_ratio_pct')->first();
        $speech = "Total karyawan aktif Epindo sebanyak {$api['summary']['active_headcount']} orang. "
            .($worst
                ? "Kekurangan manpower terjadi di {$this->speakLine($worst['line'])}, dengan kehadiran {$this->idNum($worst['mp_actual_avg'])} orang dari standar {$this->idNum($worst['mp_standard'])} orang per shift, sehingga kurang {$this->idNum(abs($worst['mp_diff']))} operator. Disarankan relokasi silang operator dari line yang surplus."
                : 'Kehadiran manpower pada scope filter ini sudah memenuhi standar per shift.');

        return $this->pack(
            'manpower',
            $reply,
            $speech,
            ['manpower'],
            [
                ['label' => 'Headcount Aktif', 'value' => $api['summary']['active_headcount'].' Org'],
                ['label' => 'MP Aktual/Std', 'value' => $this->idNum($api['summary']['total_mp_actual']).'/'.$this->idNum($api['summary']['total_mp_standard'])],
                ['label' => 'Avg Hadir', 'value' => $this->idNum($api['summary']['avg_attendance_pct']).'%'],
            ],
            [
                'Bagaimana ketersediaan jig?',
                'Cek SPP overdue dan downtime',
                'Apa saran perbaikan untuk PN1?',
            ],
            $line,
            $monthName
        );
    }

    private function handleMaintenanceSpp(int $year, int $month, string $monthName, string $line, ?string $dateFrom, ?string $dateTo): array
    {
        $api = $this->tableApi->maintenanceDowntime($year, $month, $line, $dateFrom, $dateTo);
        $rows = collect($api['records'] ?? [])->sortByDesc('total_downtime_hours')->values();
        $top = $rows->first();
        $listText = $rows->map(fn ($r) => "• **{$r['line']}**: Downtime **{$this->idNum($r['total_downtime_hours'])} jam** (SPP: {$r['spp_total']}, Overdue: {$r['spp_overdue']}) • Availability **{$this->idNum($r['availability_pct'])}%**")->implode("\n");

        $reply = "🛠️ **Status Maintenance, SPP & Downtime ({$monthName} {$year})**\n"
            ."• **Rata-rata Availability:** **{$this->idNum($api['summary']['avg_availability_pct'])}%**\n"
            ."• **Total Downtime:** **{$this->idNum($api['summary']['total_downtime_hours'])} Jam** • **Total SPP:** {$api['summary']['total_spp_orders']} ({$api['summary']['total_spp_overdue']} Overdue)\n\n{$listText}";

        $speech = "Status maintenance dan S P P mencatat rata-rata availability sebesar {$this->idNum($api['summary']['avg_availability_pct'])} persen dengan total downtime {$this->idNum($api['summary']['total_downtime_hours'])} jam, serta {$api['summary']['total_spp_overdue']} S P P overdue. "
            .($top ? "Downtime tertinggi berada di {$this->speakLine($top['line'])} sebesar {$this->idNum($top['total_downtime_hours'])} jam." : '');

        return $this->pack(
            'maintenance_spp',
            $reply,
            $speech,
            ['maintenance-downtime'],
            [
                ['label' => 'Availability', 'value' => $this->idNum($api['summary']['avg_availability_pct']).'%'],
                ['label' => 'Total Downtime', 'value' => $this->idNum($api['summary']['total_downtime_hours']).' Jam'],
                ['label' => 'SPP Overdue', 'value' => $api['summary']['total_spp_overdue'].' SPP'],
            ],
            [
                'Bagaimana OEE semua line?',
                'Cek masalah kualitas QCPC',
                'Kenapa produksi ada yang lambat?',
            ],
            $line,
            $monthName
        );
    }

    private function handleForecastCapacity(int $year, int $month, string $monthName, string $line): array
    {
        $fcApi = $this->tableApi->forecastAndHours($year, $month, $line);
        $capApi = $this->tableApi->productionCapacity($year, $month, $line);
        $capRows = collect($capApi['records'] ?? [])->keyBy('line');

        $listText = collect($fcApi['records'] ?? [])->map(function ($r) use ($capRows) {
            $c = $capRows->get($r['line']);
            $capH = $c ? number_format($c['capacity_dm_per_hour'], 0, ',', '.') : '-';
            $tt = $c ? $this->idNum($c['take_time_min'], 2) : '-';

            return "• **{$r['line']}**: JK **{$this->idNum($r['jam_kerja'])}j** / Std {$this->idNum($r['std_jam_kerja'])}j • Kap ~**{$capH} DM/j** (Take-time {$tt} mnt) • Perf OPAC **{$this->idNum($c['performance_pct'] ?? 0)}%**";
        })->implode("\n");

        $reply = "⚙️ **Forecast, Jam Kerja & Kemampuan Produksi ({$monthName} {$year})**\n"
            .'• **Total Kapasitas Teoritis:** ~'.number_format($capApi['summary']['total_cap_dm_per_hour'], 0, ',', '.')." DM/jam (Eff rata-rata {$this->idNum($capApi['summary']['avg_efficiency_pct'])}%)\n"
            ."• **Total Jam Kerja:** {$this->idNum($fcApi['summary']['total_jam_kerja'])} jam • **Abnormality:** {$this->idNum($fcApi['summary']['total_abnormality_hours'])} jam\n\n{$listText}";

        $speech = "Untuk kemampuan produksi dan jam kerja bulan {$monthName}, kapasitas teoritis tercatat sekitar ".number_format($capApi['summary']['total_cap_dm_per_hour'], 0, ',', '.')." D M per jam dengan efisiensi standar {$this->idNum($capApi['summary']['avg_efficiency_pct'])} persen, total jam kerja {$this->idNum($fcApi['summary']['total_jam_kerja'])} jam, dan rata-rata performance O P A C sebesar {$this->idNum($capApi['summary']['avg_performance_pct'])} persen.";

        return $this->pack(
            'forecast_capacity',
            $reply,
            $speech,
            ['forecast-hours', 'production-capacity'],
            [
                ['label' => 'Kapasitas Total', 'value' => number_format($capApi['summary']['total_cap_dm_per_hour'], 0, ',', '.').' DM/j'],
                ['label' => 'Jam Kerja', 'value' => $this->idNum($fcApi['summary']['total_jam_kerja']).' Jam'],
                ['label' => 'Perf OPAC', 'value' => $this->idNum($capApi['summary']['avg_performance_pct']).'%'],
            ],
            [
                'Bagaimana kedatangan material customer?',
                'Cek ketersediaan jig dan manpower',
                'Apa saran perbaikan OEE?',
            ],
            $line,
            $monthName
        );
    }

    private function handleRecommendations(
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $refDate
    ): array {
        $oeePayload = $this->tableApi->oeeAnalytics($year, $month, $line, $dateFrom, $dateTo, $refDate);
        $recs = collect($oeePayload['oee']['daily_analytics']['line_recommendations'] ?? []);
        $targetRec = $line !== 'ALL' ? $recs->firstWhere('line', $line) : $recs->first();

        if (! $targetRec) {
            return $this->handleOeeOverview('Baik, ', $year, $month, $monthName, $line, $dateFrom, $dateTo, $refDate);
        }

        $ln = $targetRec['line'];
        $actions = array_slice($targetRec['actions'] ?? [], 0, 3);
        $actLines = collect($actions)->map(fn ($a, $idx) => ($idx + 1).". **[{$a['pillar']}] {$a['title']}** — {$a['detail']} *(PIC: {$a['owner']})*")->implode("\n");

        $reply = "💡 **Rekomendasi Perbaikan Prioritas — Line {$ln} ({$monthName} {$year})**\n"
            ."• **OEE Saat Ini:** {$this->idNum($targetRec['oee'])}% → **Proyeksi:** **{$this->idNum($targetRec['projected_oee'])}%** (+{$this->idNum($targetRec['uplift_pct'])}%)\n"
            ."• **Problem Performance:** {$targetRec['performance_problem']['label']}\n"
            ."• **Kepatuhan QCPC:** {$this->idNum($targetRec['quality_qcpc']['overall_compliance_pct'])}%\n\n{$actLines}";

        $topAct = $actions[0]['title'] ?? 'optimasi parameter proses';
        $secondAct = $actions[1]['title'] ?? '';
        $speech = "Untuk meningkatkan O E E {$this->speakLine($ln)} dari {$this->idNum($targetRec['oee'])} persen menuju proyeksi {$this->idNum($targetRec['projected_oee'])} persen, saran prioritas pertama adalah {$this->speakUnits($topAct)}"
            .($secondAct !== '' ? ", dan kedua adalah {$this->speakUnits($secondAct)}." : '.');

        return $this->pack(
            'recommendations',
            $reply,
            $speech,
            ['oee-analytics', 'customer-incoming', 'qcpc-parameters'],
            [
                ['label' => 'Line Fokus', 'value' => 'Line '.$ln],
                ['label' => 'OEE Saat Ini', 'value' => $this->idNum($targetRec['oee']).'%'],
                ['label' => 'Proyeksi OEE', 'value' => $this->idNum($targetRec['projected_oee']).'% (+'.$this->idNum($targetRec['uplift_pct']).'%)'],
            ],
            [
                "Cek masalah QCPC di {$ln}",
                "Bagaimana material customer di {$ln}?",
                'Bandingkan OEE semua line',
            ],
            $ln,
            $monthName
        );
    }

    private function isDivisionHeadOrAbove(?User $user): bool
    {
        return $user !== null && in_array($user->role, [
            Role::SuperAdmin,
            Role::Management,
            Role::DivisionHead,
        ], true);
    }

    private function handleFinancialSales(?User $user, string $firstName, int $year, int $month, string $monthName, string $line): array
    {
        if (! $this->isDivisionHeadOrAbove($user)) {
            $roleLabel = $user?->role?->label() ?? 'Belum Login';
            $reply = "Maaf {$firstName}, informasi **harga, sales, dan biaya dalam Rupiah** hanya dapat diakses oleh level **Kepala Divisi ke atas** (Kepala Divisi, Manajemen/Direktur, atau Super Admin).\n\n"
                ."Akun Anda saat ini tercatat sebagai **{$roleLabel}**. Silakan ajukan pertanyaan operasional seperti OEE, produksi, kualitas QCPC, material, jig, atau SPP.";

            $speech = "Maaf {$firstName}, informasi harga, sales, dan biaya dalam Rupiah hanya boleh diakses oleh level Kepala Divisi ke atas. Akun Anda saat ini adalah {$roleLabel}. Silakan tanyakan data operasional seperti O E E, produksi, Q C P C, atau material ya.";

            return $this->pack(
                'financial_restricted',
                $reply,
                $speech,
                ['rbac-guard'],
                [
                    ['label' => 'Status Akses', 'value' => 'Terbatas (Kadiv+)'],
                    ['label' => 'Level Anda', 'value' => $roleLabel],
                ],
                [
                    'Bagaimana OEE semua line bulan ini?',
                    'Bagaimana stok finish good dan delivery?',
                    'Cek masalah kualitas QCPC di PZ6',
                ],
                $line,
                $monthName
            );
        }

        $salesTarget = SalesTargetMonthly::where('year', $year)->where('month', $month)->sum('target_value');
        $annualTarget = SalesTargetMonthly::where('year', $year)->sum('target_value');
        $costDowns = OpacCostDown::whereHas('plan', fn ($q) => $q->where('year', $year))
            ->where('month', $month)
            ->get();
        $savingJuta = (float) $costDowns->sum('saving_juta');
        $savingRp = $savingJuta * 1_000_000;

        $mktKpi = Kpi::where('code', 'MKT-01')->first();
        $mktActual = $mktKpi
            ? KpiActual::where('kpi_id', $mktKpi->id)
                ->whereHas('period', fn ($q) => $q->where('year', $year)->where('month', $month))
                ->first()
            : null;
        $salesPct = $mktActual?->actual_value;
        $estSalesRp = ($salesTarget > 0 && $salesPct !== null) ? round($salesTarget * ($salesPct / 100)) : null;

        $fmtRp = fn (float $v): string => 'Rp '.number_format($v, 0, ',', '.');

        $reply = "**Ringkasan Sales & Cost Down (Rupiah) — {$monthName} {$year}**\n"
            ."• **Target Sales {$monthName}:** {$fmtRp((float) $salesTarget)}\n"
            .($estSalesRp !== null ? "• **Realisasi Sales ({$this->idNum($salesPct)}%):** {$fmtRp((float) $estSalesRp)}\n" : '')
            ."• **Total Target Sales Tahunan ({$year}):** {$fmtRp((float) $annualTarget)}\n"
            ."• **Penghematan Biaya (Cost Down OPAC {$monthName}):** {$fmtRp($savingRp)} ({$this->idNum($savingJuta, 2)} juta)\n"
            .($costDowns->isNotEmpty() ? '• **Inisiatif Cost Down:** '.$costDowns->pluck('title')->take(3)->implode('; ') : '');

        $speech = "Ringkasan sales dan biaya bulan {$monthName} {$year}. "
            ."Target sales bulan ini adalah ".number_format((float) $salesTarget, 0, ',', '.')." rupiah. "
            .($estSalesRp !== null ? "Realisasi sales tercatat {$this->idNum($salesPct)} persen atau sekitar ".number_format((float) $estSalesRp, 0, ',', '.')." rupiah. " : '')
            ."Penghematan cost down bulan ini mencapai {$this->idNum($savingJuta, 2)} juta rupiah.";

        return $this->pack(
            'financial_sales',
            $reply,
            $speech,
            ['sales_target_monthly', 'opac_cost_downs', 'kpi_actuals'],
            [
                ['label' => "Target Sales {$monthName}", 'value' => $fmtRp((float) $salesTarget)],
                ['label' => 'Cost Down Bulan Ini', 'value' => $fmtRp($savingRp)],
            ],
            [
                'Bagaimana OEE semua line bulan ini?',
                'Bagaimana pencapaian KPI bulan ini?',
                'Rekomendasi perbaikan prioritas',
            ],
            $line,
            $monthName
        );
    }

    private function handleMaterialMonitoring(int $year, int $month, string $monthName, string $line, ?Carbon $refDate): array
    {
        $targetLine = $line === 'ALL' ? 'PZ6' : $line;
        $data = $this->materialService->build($targetLine, $year, $month, [], $refDate);
        $t = $data['totals'];

        $reply = "**Monitoring Material per Part — Line {$targetLine} ({$monthName} {$year})**\n"
            ."• **Total Part Aktif:** {$t['parts']} part (hari kerja {$data['elapsed_workdays']}/{$data['workdays']})\n"
            ."• **Forecast / Target s/d Hari Ini:** ".number_format($t['forecast'], 0, ',', '.')." / ".number_format($t['target_to_date'], 0, ',', '.')." pcs\n"
            ."• **Incoming → Produksi:** ".number_format($t['incoming'], 0, ',', '.')." → ".number_format($t['production'], 0, ',', '.')." pcs\n"
            ."• **Inspeksi OK / NG:** ".number_format($t['ok'], 0, ',', '.')." OK / ".number_format($t['ng'], 0, ',', '.')." NG\n"
            ."• **Delivery / Stok Finish Good:** ".number_format($t['delivery'], 0, ',', '.')." terkirim / **".number_format($t['stock_fg'], 0, ',', '.')." pcs** di FG ({$this->idNum($t['delivery_pct'] ?? 0)}% vs target)";

        $speech = "Monitoring material untuk {$this->speakLine($targetLine)} bulan {$monthName}. "
            ."Terdapat {$t['parts']} part dengan total incoming ".number_format($t['incoming'], 0, ',', '.')." pcs, "
            ."hasil produksi ".number_format($t['production'], 0, ',', '.')." pcs, "
            ."delivery ".number_format($t['delivery'], 0, ',', '.')." pcs atau {$this->idNum($t['delivery_pct'] ?? 0)} persen dari target, "
            ."dan stok finish good tersisa ".number_format($t['stock_fg'], 0, ',', '.')." pcs.";

        return $this->pack(
            'material_monitoring',
            $reply,
            $speech,
            ['monitoring-material'],
            [
                ['label' => "Delivery vs Target ({$targetLine})", 'value' => $this->idNum($t['delivery_pct'] ?? 0).'%'],
                ['label' => 'Stok Finish Good', 'value' => number_format($t['stock_fg'], 0, ',', '.').' pcs'],
            ],
            [
                "Bagaimana material customer di {$targetLine}?",
                "Cek masalah kualitas QCPC di {$targetLine}",
                'Bagaimana OEE semua line bulan ini?',
            ],
            $targetLine,
            $monthName
        );
    }

    private function handlePreventiveMaintenance(
        string $qLower,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?Carbon $referenceDate = null
    ): array {
        $lineFilter = $line === 'ALL' ? null : $line;
        $pmStart = $this->pmService->pmStartDate();

        $targetDate = ($referenceDate ?? Carbon::now())->startOfDay();
        if (preg_match('/\b(\d{1,2})\s*(januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|jan|feb|mar|apr|jun|jul|agu|ags|sep|okt|nov|des)\b/u', $qLower, $dm)) {
            $dDay = max(1, min(31, (int) $dm[1]));
            $dMonth = self::MONTH_MAP[mb_strtolower($dm[2])] ?? $month;
            $targetDate = Carbon::create($year, $dMonth, min($dDay, Carbon::create($year, $dMonth, 1)->daysInMonth))->startOfDay();
        } elseif ($targetDate->lt($pmStart) && str_contains($qLower, 'jadwal')) {
            $targetDate = $pmStart->copy();
        }

        $summary = $this->pmService->summary($lineFilter, (int) $targetDate->year, (int) $targetDate->month, $referenceDate);
        $daily = $this->pmService->dailyManpowerTasks($targetDate->format('Y-m-d'), $lineFilter);

        $scopeLabel = $lineFilter ? "Line {$lineFilter}" : 'Semua Line';
        $reply = "**Preventive Maintenance ({$scopeLabel}) — {$monthName} {$year}**\n"
            ."• **Total Mesin & Rencana Aktif:** {$summary['machine_total']} mesin, {$summary['plan_total']} checksheet (mulai jadwal **{$pmStart->format('d-m-Y')}**)\n"
            ."• **Rekap Bulan Ini:** {$summary['done_total']} / {$summary['scheduled_total']} PM selesai (**{$this->idNum($summary['completion_pct'])}%**), "
            .($summary['notifications_enabled'] ? "{$summary['late_total']} terlambat" : "notifikasi belum aktif sebelum {$pmStart->format('d-m-Y')}")
            ."\n• **Aturan Jadwal:** Hari kerja Senin–Sabtu (kecuali libur nasional), beban berat di hari Sabtu, tanpa Autonomous Maintenance.\n";

        if (! $daily['is_active_period']) {
            $reply .= "\n**Tugas Harian ({$daily['date_label']}):** Penjadwalan pertama dimulai **{$daily['pm_start_label']}**, sehingga belum ada tugas/notifikasi sebelum tanggal tersebut.";
        } else {
            $reply .= "\n**Tugas Harian Man Power ({$daily['date_label']}):** **{$daily['total']} tugas** "
                ."({$daily['today_count']} jadwal hari ini, {$daily['overdue_count']} carry-over terlewat, est. {$this->idNum($daily['estimated_hours'])} jam)\n";
            if ($daily['groups'] !== []) {
                $linesTxt = collect($daily['groups'])->map(
                    fn ($g) => "• **{$g['line_code']}**: {$g['total']} tugas ({$g['today_count']} hari ini, {$g['overdue_count']} terlewat)"
                )->implode("\n");
                $reply .= $linesTxt;
            } else {
                $reply .= '• Tidak ada jadwal PM pada tanggal ini (Minggu / libur nasional).';
            }
        }

        $speech = "Rekap preventive maintenance {$scopeLabel}. Terdapat {$summary['machine_total']} mesin dan {$summary['plan_total']} rencana checksheet, dengan penjadwalan aktif mulai {$pmStart->format('d')} {$this->monthName((int) $pmStart->month)}. "
            .($daily['is_active_period']
                ? "Untuk tanggal {$daily['date_label']}, terdapat {$daily['total']} tugas harian termasuk {$daily['overdue_count']} tugas terlewat."
                : "Sebelum {$pmStart->format('d')} {$this->monthName((int) $pmStart->month)}, belum ada tugas atau notifikasi.");

        return $this->pack(
            'preventive_maintenance',
            $reply,
            $speech,
            ['maintenance_machines', 'maintenance_pm_plans', 'maintenance_pm_executions'],
            [
                ['label' => 'Mesin / Checksheet', 'value' => "{$summary['machine_total']} / {$summary['plan_total']}"],
                ['label' => 'PM Bulan Ini', 'value' => "{$summary['done_total']} / {$summary['scheduled_total']} ({$this->idNum($summary['completion_pct'])}%)"],
                ['label' => "Tugas {$daily['date_label']}", 'value' => $daily['is_active_period'] ? "{$daily['total']} tugas" : 'Mulai 15 Des 2026'],
            ],
            [
                'Jadwal Preventive Maintenance tanggal 15 Desember?',
                'Ada berapa SPP overdue dan downtime tertinggi?',
                'Ringkasan KPI Maintenance bulan ini?',
            ],
            $line,
            $monthName
        );
    }

    private function handleKpiSummary(string $qLower, int $year, int $month, string $monthName, string $line): array
    {
        $deptKeywordMap = [
            'marketing' => 'MKT', 'sales' => 'MKT', 'mkt' => 'MKT',
            'cso' => 'CSO', 'ppic' => 'CSO',
            'engineering' => 'ENG', 'utility' => 'ENG', 'wwtp' => 'ENG', 'listrik' => 'ENG', 'air' => 'ENG',
            'qa' => 'QA', 'qc' => 'QA', 'kualitas' => 'QA',
            'purchasing' => 'PUR', 'procurement' => 'PUR', 'pembelian' => 'PUR',
            'finance' => 'FIN', 'accounting' => 'FIN', 'keuangan' => 'FIN',
            'hrd' => 'HRD', 'hr' => 'HRD', 'absensi' => 'HRD',
            'she' => 'SHE', 'safety' => 'SHE',
            'maintenance' => 'MNT', 'mnt' => 'MNT', 'preventive' => 'MNT',
            'incoming' => 'IFD', 'delivery' => 'IFD', 'ifd' => 'IFD',
            'produksi' => 'PRD', 'plating' => 'PRD',
        ];

        $prefix = null;
        foreach ($deptKeywordMap as $kw => $pfx) {
            if (preg_match('/\b'.preg_quote($kw, '/').'\b/u', $qLower)) {
                $prefix = $pfx;
                break;
            }
        }

        $actuals = KpiActual::with(['kpi.department'])
            ->whereHas('period', fn ($q) => $q->where('year', $year)->where('month', $month))
            ->when($prefix, fn ($q) => $q->whereHas('kpi', fn ($k) => $k->where('code', 'like', "{$prefix}-%")))
            ->get();

        $totalKpi = Kpi::where('is_active', true)
            ->when($prefix, fn ($q) => $q->where('code', 'like', "{$prefix}-%"))
            ->count();
        $erpKpiCount = Kpi::where('is_active', true)
            ->where('data_source', 'erp')
            ->when($prefix, fn ($q) => $q->where('code', 'like', "{$prefix}-%"))
            ->count();
        $filled = $actuals->count();
        $avgScore = $filled > 0 ? round((float) $actuals->avg('score'), 1) : 0.0;

        $scopeTitle = $prefix ? "Bagian {$prefix}" : 'Perusahaan';
        $reply = "**Ringkasan KPI {$scopeTitle} — {$monthName} {$year}**\n"
            ."• **Total KPI Aktif:** {$totalKpi} indikator (**{$erpKpiCount}** otomatis ERP/Sistem, **".($totalKpi - $erpKpiCount)."** Manual)\n"
            ."• **Realisasi Tercatat:** {$filled} indikator pada bulan {$monthName}\n"
            ."• **Rata-rata Skor KPI:** **{$this->idNum($avgScore)}%**";

        if ($actuals->isNotEmpty()) {
            $sampleLines = $actuals->sortBy(fn ($a) => $a->kpi?->code ?? 'ZZZ')
                ->take(6)
                ->map(fn ($a) => "• **{$a->kpi?->code}** ({$a->kpi?->name}): **{$this->idNum((float) $a->actual_value, 2)} {$a->kpi?->unit}**")
                ->implode("\n");
            $reply .= "\n\n**Sample Realisasi:**\n".$sampleLines;
        }

        $speech = "Ringkasan K P I {$scopeTitle} bulan {$monthName} {$year}. "
            ."Dari {$totalKpi} indikator aktif, {$erpKpiCount} sudah otomatis dari sistem, dengan {$filled} realisasi tercatat.";

        return $this->pack(
            'kpi_summary',
            $reply,
            $speech,
            ['kpis', 'kpi_actuals'],
            [
                ['label' => 'KPI ERP / Total', 'value' => "{$erpKpiCount} / {$totalKpi}"],
                ['label' => 'Terisi Bulan Ini', 'value' => "{$filled}"],
                ['label' => 'Rata-rata Skor', 'value' => $this->idNum($avgScore).'%'],
            ],
            [
                'Ringkasan KPI Marketing bulan ini?',
                'Ringkasan KPI Maintenance bulan ini?',
                'Jadwal Preventive Maintenance tanggal 15 Desember?',
            ],
            $line,
            $monthName
        );
    }

    private function handleExternalKnowledge(string $question, string $firstName, string $line, string $monthName): array
    {
        $kb = $this->lookupDomainKnowledge($question);
        if ($kb !== null) {
            return $this->pack(
                'external_knowledge',
                $kb['reply'],
                $kb['speech'],
                ['knowledge-base'],
                [['label' => 'Sumber', 'value' => 'Pengetahuan Teknis']],
                ['Bagaimana OEE semua line bulan ini?', 'Cek masalah kualitas QCPC di PZ6'],
                $line,
                $monthName
            );
        }

        $wiki = $this->lookupWikipedia($question);
        if ($wiki !== null) {
            return $this->pack(
                'external_knowledge',
                "**{$wiki['title']}**\n{$wiki['extract']}\n\n_Sumber: Wikipedia ({$wiki['lang']})_",
                $wiki['extract'],
                ['wikipedia-api'],
                [['label' => 'Sumber Eksternal', 'value' => "Wikipedia {$wiki['lang']}"]],
                ['Bagaimana OEE semua line bulan ini?', 'Bagaimana stok finish good?'],
                $line,
                $monthName
            );
        }

        $reply = "Maaf {$firstName}, saya belum menemukan jawaban spesifik untuk pertanyaan tersebut di data ERP maupun referensi eksternal.\n\n"
            ."Coba tanyakan dengan kata kunci yang lebih spesifik, atau tanyakan data operasional EPINDO (OEE, QCPC, material, stok FG, jig, manpower, SPP).";

        return $this->pack(
            'external_knowledge',
            $reply,
            "Maaf {$firstName}, saya belum menemukan jawaban yang pas untuk pertanyaan itu. Bisa diperjelas kata kuncinya, atau tanyakan data operasional Epindo ya.",
            ['general'],
            [],
            ['Bagaimana OEE semua line bulan ini?', 'Bagaimana material customer di PZ6?'],
            $line,
            $monthName
        );
    }

    private function lookupDomainKnowledge(string $q): ?array
    {
        $ql = mb_strtolower($q);
        $entries = [
            'electroplating|elektroplating|pelapisan logam' => [
                'reply' => '**Electroplating (Pelapisan Logam)** adalah proses pelapisan permukaan logam menggunakan arus listrik searah (DC) dalam larutan elektrolit agar logam lebih tahan korosi, keras, dan tampil mengilap. Di EPINDO proses utamanya meliputi Zinc Rack (PZ6/PZIR), Barrel (PBR), Nickel (PN1), Hard Chrome (PHC), dan Electroless Nickel (PEN).',
                'speech' => 'Electroplating adalah proses pelapisan permukaan logam memakai arus listrik searah dalam larutan elektrolit agar tahan korosi, lebih keras, dan tampil baik. Di Epindo ada proses Zinc Rack, Barrel, Nikel, Hard Chrome, dan Electroless Nikel.',
            ],
            'apa itu oee|rumus oee|pengertian oee' => [
                'reply' => '**OEE (Overall Equipment Effectiveness)** mengukur efektivitas mesin produksi dengan rumus: **OEE = Availability × Performance × Quality**.\n• **Availability:** waktu jalan aktual dibanding waktu rencana.\n• **Performance:** kecepatan/output aktual dibanding kapasitas standar.\n• **Quality:** persentase produk OK dibanding total inspeksi.',
                'speech' => 'O E E atau Overall Equipment Effectiveness mengukur efektivitas produksi dengan rumus Availability dikali Performance dikali Quality.',
            ],
            'apa itu qcpc|pengertian qcpc' => [
                'reply' => '**QCPC (Quality Control Process Chart)** adalah bagan kendali parameter proses (konsentrasi chemical, pH, temperature, dan ampere) agar tetap berada di dalam batas standar sehingga mencegah cacat produk (NG).',
                'speech' => 'Q C P C atau Quality Control Process Chart adalah bagan kendali parameter proses seperti konsentrasi chemical, pH, temperatur, dan ampere agar tetap di dalam batas standar.',
            ],
            '5s|5r|seiri|seiton|seiso' => [
                'reply' => '**5S / 5R** adalah metode penataan tempat kerja: **Seiri (Ringkas)**, **Seiton (Rapi)**, **Seiso (Resik)**, **Seiketsu (Rawat)**, dan **Shitsuke (Rajin)** untuk meningkatkan efisiensi dan keselamatan kerja.',
                'speech' => 'Lima S atau lima R adalah metode penataan tempat kerja yaitu Ringkas, Rapi, Resik, Rawat, dan Rajin untuk meningkatkan efisiensi dan keselamatan kerja.',
            ],
        ];

        foreach ($entries as $pattern => $ans) {
            if (preg_match('/('.$pattern.')/u', $ql)) {
                return $ans;
            }
        }

        return null;
    }

    private function lookupWikipedia(string $question): ?array
    {
        $clean = trim((string) preg_replace('/^(apa itu|siapa itu|siapa|jelaskan|bagaimana|mengapa|kenapa|kapan|dimana|di mana|beritahu|tolong jelaskan|what is|who is|explain)\s+/iu', '', $question));
        $clean = trim($clean, " ?!.,\"'");
        if (mb_strlen($clean) < 3) {
            return null;
        }

        foreach (['id', 'en'] as $lang) {
            try {
                $search = Http::timeout(4)
                    ->withOptions(['verify' => false])
                    ->withHeaders(['User-Agent' => 'EpindoEpiChat/1.0'])
                    ->get("https://{$lang}.wikipedia.org/w/api.php", [
                        'action' => 'query',
                        'list' => 'search',
                        'srsearch' => $clean,
                        'srlimit' => 1,
                        'format' => 'json',
                    ]);

                $title = $search->json('query.search.0.title');
                if (! is_string($title) || $title === '') {
                    continue;
                }

                $summary = Http::timeout(4)
                    ->withOptions(['verify' => false])
                    ->withHeaders(['User-Agent' => 'EpindoEpiChat/1.0'])
                    ->get("https://{$lang}.wikipedia.org/api/rest_v1/page/summary/".rawurlencode($title));

                $extract = trim((string) $summary->json('extract'));
                if ($extract !== '') {
                    // Ambil maksimal 2 kalimat agar ringkas dibacakan.
                    $sentences = preg_split('/(?<=[.!?])\s+/', $extract, 3);
                    $short = implode(' ', array_slice($sentences ?: [$extract], 0, 2));

                    return [
                        'title' => (string) ($summary->json('title') ?: $title),
                        'extract' => $short,
                        'lang' => strtoupper($lang),
                    ];
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    private function detectIntent(string $q): string
    {
        if (preg_match('/\b(halo|hai|hello|hi|pagi|siang|sore|malam|siapa kamu|kenalan|bantuan|help)\b/u', $q) && mb_strlen($q) < 40) {
            return 'greeting';
        }
        // Cek pertanyaan finansial/Rupiah lebih dulu agar guard RBAC selalu berjalan.
        if (preg_match('/(\bharga\b|\bsales\b|penjualan|omzet|omset|\bbiaya\b|\bcost\b|cost\s*down|\bcbd\b|\bbudget\b|anggaran|invoice|tagihan|rupiah|\brp\b|\btarif\b|margin|profit|laba|rugi|pendapatan|revenue)/u', $q)) {
            return 'financial_sales';
        }
        if (preg_match('/(stok\s*fg|finish\s*good|surat\s*jalan|\btrace\b|lacak|monitoring\s*material|part\s*masuk|delivery\s*vs\s*target)/u', $q)) {
            return 'material_monitoring';
        }
        if (preg_match('/(\bkpi\b|skor\s*kpi|pencapaian\s*departemen|laporan\s*opac)/u', $q)) {
            return 'kpi_summary';
        }
        if (preg_match('/(preventive|\bpm\b|check\s*sheet|checksheet|jadwal\s*mesin|tugas\s*harian\s*pm|carry\s*over|beban\s*berat)/u', $q)) {
            return 'preventive_maintenance';
        }
        if (preg_match('/(\bqcpc\b|chemical|kimia|\bph\b|\bsuhu\b|\btemp\b|temperatur|ampere|\barus\b|titrasi|chromate|sealing|kualitas|quality|\bng\b|cacat|reject|\boos\b)/u', $q)) {
            return 'qcpc_quality';
        }
        if (preg_match('/(material|customer|incoming|kedatangan|lambat|\bslow\b|\btelat\b|terlambat|starving|\bcso\b|suplai|pasokan)/u', $q)) {
            return 'customer_incoming';
        }
        if (preg_match('/(saran|rekomendasi|perbaikan|solusi|cara naik|tingkatkan|\baksi\b|action|harus dilakukan)/u', $q)) {
            return 'recommendations';
        }
        if (preg_match('/(\bjig\b|hanger|\brak\b|racking)/u', $q)) {
            return 'jig';
        }
        if (preg_match('/(manpower|\bmp\b|operator|karyawan|kehadiran|absen|tenaga kerja|\borang\b)/u', $q)) {
            return 'manpower';
        }
        if (preg_match('/(\bspp\b|\bspk\b|downtime|overdue|maintenance|\bmtc\b|rusak|kerusakan|availability|stop line)/u', $q)) {
            return 'maintenance_spp';
        }
        if (preg_match('/(forecast|jam kerja|kapasitas|kemampuan|take time|taketime|\bdmh\b|\bdm2\b|produktivit|\bopac\b)/u', $q)) {
            return 'forecast_capacity';
        }
        if (preg_match('/(\boee\b|ringkasan|performa|kondisi\s*line|semua\s*line|bandingkan|\bline\s*(pz6|pzir|pn1|pbr|phc|pen)\b)/u', $q)) {
            return 'oee_overview';
        }

        return 'external_knowledge';
    }

    private function detectLine(string $q): ?string
    {
        if (preg_match('/(semua line|all line|seluruh line|plant|keseluruhan)/u', $q)) {
            return 'ALL';
        }
        if (preg_match('/\b(pz6|pz\s*6|p\s*z\s*6|zinc\s*rack\s*6|zinc\s*6|peze\s*6|peze\s*enam)\b/u', $q)) {
            return 'PZ6';
        }
        if (preg_match('/\b(pzir|pz\s*ir|p\s*z\s*i\s*r|zinc\s*ir)\b/u', $q)) {
            return 'PZIR';
        }
        if (preg_match('/\b(pn1|pn\s*1|p\s*n\s*1|nikel|nickel)\b/u', $q)) {
            return 'PN1';
        }
        if (preg_match('/\b(pbr|p\s*b\s*r|barrel|barel)\b/u', $q)) {
            return 'PBR';
        }
        if (preg_match('/\b(phc1|phc|p\s*h\s*c|hard\s*chrome|hardchrome)\b/u', $q)) {
            return 'PHC';
        }
        if (preg_match('/\b(pen|p\s*e\s*n|electroless|elektroles)\b/u', $q)) {
            return 'PEN';
        }

        return null;
    }

    private function detectMonth(string $q): ?int
    {
        foreach (self::MONTH_MAP as $word => $num) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $q)) {
                return $num;
            }
        }

        return null;
    }

    private function normalizeLine(string $line): string
    {
        $u = strtoupper(trim($line ?: 'ALL'));

        return in_array($u, OeeCalculatorService::STANDARD_LINES, true) ? $u : 'ALL';
    }

    private function speakLine(string $line): string
    {
        return match (strtoupper($line)) {
            'PZ6' => 'Line P Z 6',
            'PZIR' => 'Line P Z I R',
            'PN1' => 'Line P N 1',
            'PBR' => 'Line P B R',
            'PHC' => 'Line P H C',
            'PEN' => 'Line P E N',
            default => 'semua line',
        };
    }

    private function speakUnits(string $text): string
    {
        return str_replace(
            ['°C', 'g/L', 'mL/L', '%', 'OOS', 'QCPC', 'SPP', 'OEE', 'PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'],
            [' derajat Celcius', ' gram per liter', ' mililiter per liter', ' persen', ' keluar standar', ' Q C P C', ' S P P', ' O E E', ' P Z 6', ' P Z I R', ' P N 1', ' P B R', ' P H C', ' P E N'],
            $text
        );
    }

    private function idNum(float|int|null $n, int $dec = 1): string
    {
        return number_format((float) ($n ?? 0), $dec, ',', '.');
    }

    private function monthName(int $month): string
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$month] ?? 'November';
    }

    private function pack(
        string $intent,
        string $reply,
        string $speechText,
        array $apisUsed,
        array $highlights,
        array $suggestions,
        string $line,
        string $monthName
    ): array {
        return [
            'ok' => true,
            'assistant' => 'EPI chat',
            'intent' => $intent,
            'line' => $line,
            'month_name' => $monthName,
            'apis_used' => $apisUsed,
            'reply' => $reply,
            'speech_text' => $speechText,
            'highlights' => $highlights,
            'suggested_questions' => $suggestions,
            'timestamp' => now()->format('H:i'),
        ];
    }
}
