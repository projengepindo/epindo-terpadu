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
        private readonly ?EpiLearningService $learning = null,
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
        $explicitLine = $this->detectLine($qLower);
        $explicitMonth = $this->detectMonth($qLower);
        $detectedLine = $explicitLine ?? $this->normalizeLine($activeLine);
        $detectedMonth = $explicitMonth ?? $month;
        $monthName = $this->monthName($detectedMonth);

        // Detect conversational intent (+ follow-up memory & user teaching)
        $intent = $this->detectIntent($qLower);
        $learning = $this->learning ?? app(EpiLearningService::class);

        if (preg_match('/^(apa itu|siapa itu|arti|artinya|pengertian|jelaskan)\b/iu', $qLower) && $learning->findKnowledge($q) !== null) {
            $intent = 'external_knowledge';
        }
        if ($intent === 'external_knowledge' && $learning->searchEmployeesInMemory($q) !== []) {
            $intent = 'employee_profile';
        }

        if ($intent === 'external_knowledge' && ($explicitLine !== null || $explicitMonth !== null || preg_match('/^(kalau|bagaimana dengan|terus|lalu|detail|yang lain|bulan)/u', $qLower)) && mb_strlen($q) < 65) {
            $prev = $learning->lastContextForUser($user);
            if ($prev && ! empty($prev->intent)) {
                $intent = (string) $prev->intent;
                if ($explicitLine === null && ! empty($prev->detected_line)) {
                    $detectedLine = (string) $prev->detected_line;
                }
                if ($explicitMonth === null && ! empty($prev->detected_month)) {
                    $detectedMonth = (int) $prev->detected_month;
                    $monthName = $this->monthName($detectedMonth);
                }
            }
        }

        $rawName = trim($userName !== '' ? $userName : ($user?->name ?? ''));
        $firstName = $rawName !== '' ? explode(' ', $rawName)[0] : 'Bapak/Ibu';
        $hour = (int) now('Asia/Jakarta')->format('G');
        $timeGreeting = match (true) {
            $hour >= 4 && $hour < 11 => 'Selamat pagi',
            $hour >= 11 && $hour < 15 => 'Selamat siang',
            $hour >= 15 && $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
        $greetingPrefix = "{$timeGreeting} {$firstName}, ";

        $res = match ($intent) {
            'teach_pronunciation' => $this->handleTeachPronunciation($q, $firstName, $detectedLine, $monthName, $user, $learning),
            'teach_knowledge' => $this->handleTeachKnowledge($q, $firstName, $detectedLine, $monthName, $user, $learning),
            'employee_profile' => $this->handleEmployeeProfile($q, $qLower, $firstName, $detectedLine, $monthName, $learning),
            'greeting' => $this->handleGreeting($firstName, $timeGreeting, $detectedLine, $monthName),
            'daily_production' => $this->handleDailyProduction($qLower, $firstName, $timeGreeting, $year, $detectedMonth, $monthName, $detectedLine, $referenceDate),
            'financial_sales' => $this->handleFinancialSales($user, $firstName, $year, $detectedMonth, $monthName, $detectedLine),
            'utility_energy' => $this->handleUtilityEnergy($qLower, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'machine_performance' => $this->handleMachinePerformance($qLower, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'surface_area_dm2' => $this->handleSurfaceAreaDm2($qLower, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'chemical_by_process' => $this->handleChemicalByProcess($qLower, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
            'part_return_status' => $this->handlePartReturnStatus($q, $qLower, $year, $detectedMonth, $monthName, $detectedLine, $dateFrom, $dateTo, $referenceDate),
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
            default => $this->handleExternalKnowledge($q, $firstName, $detectedLine, $monthName, $user, $learning),
        };

        // Pastikan setiap jawaban suara selalu menyapa ramah dengan salam & menyebut nama pengguna
        $speechNow = trim((string) ($res['speech_text'] ?? ''));
        if ($speechNow !== '' && ! preg_match('/^(selamat\s+(pagi|siang|sore|malam)|assalamu|halo)/iu', $speechNow)) {
            $res['speech_text'] = "{$timeGreeting} {$firstName}, ".lcfirst($speechNow);
        }

        $interactionId = $learning->logInteraction(
            $user,
            $userName,
            $q,
            $res['intent'] ?? $intent,
            $detectedLine,
            $detectedMonth,
            (string) ($res['reply'] ?? '')
        );
        $res['interaction_id'] = $interactionId;
        $res['learning_stats'] = $learning->stats();

        return $res;
    }

    private function handleGreeting(string $firstName, string $timeGreeting, string $line, string $monthName): array
    {
        $scopeText = $line === 'ALL' ? 'seluruh line produksi EPINDO' : "Line {$line}";
        $reply = "{$timeGreeting}, **{$firstName}**! 😊 Kenalkan, saya **EPI** — asisten cerdas PT. Elektroplating Superindo (perempuan, 25 tahun) yang siap menemani hari kerja {$firstName} dengan ramah dan sigap.\n\n"
            ."Saya sudah terhubung langsung ke data ERP & operasional ({$scopeText}, periode {$monthName}). {$firstName} bisa ketik atau klik mikrofon untuk ngobrol atau cek:\n"
            ."• **Preventive Maintenance & Machine Performance**: jadwal harian PM, checksheet, MTBF/MTTR mesin, & carry-over\n"
            ."• **Luas Permukaan (dm²) & Chemical QCPC**: hitung luas dm² per warna chromate / per line / seluruh EPINDO, serta daftar & pemakaian chemical tiap proses\n"
            ."• **Utility & KPI Sistem (OPAC)**: pemakaian Solar/CNG/Listrik/Air, KPI departemen, OEE, Forecast, Incoming, Part Return Customer, QCPC, Jig, Manpower, & SPP";

        $speech = "{$timeGreeting} {$firstName}! Senang sekali bisa menyapa {$firstName} hari ini. Saya Epi, asisten cerdas dan ramah di P T Elektroplating Superindo. Saya siap bantu {$firstName} cek jadwal preventive maintenance, K P I, O E E, kualitas Q C P C, sampai laporan S P P. Ada yang bisa Epi bantu sekarang, {$firstName}?";

        return $this->pack(
            'greeting',
            $reply,
            $speech,
            ['catalog'],
            [
                ['label' => 'Profil EPI', 'value' => 'Perempuan · 25 Th · Ramah & Cerdas'],
                ['label' => 'Scope Aktif', 'value' => $line === 'ALL' ? 'Semua Line' : 'Line '.$line],
            ],
            [
                'Bagaimana hasil produksi hari kemarin?',
                'Bagaimana OEE semua line bulan ini?',
                'Jadwal Preventive Maintenance tanggal 15 Desember?',
                'Cek masalah kualitas QCPC di PZ6',
            ],
            $line,
            $monthName
        );
    }

    /**
     * Rangkuman hasil produksi harian (hari ini / kemarin / tanggal tertentu):
     * hasil produksi per line (dm²), % NG dalam dm², kondisi chemical, dan parameter proses.
     */
    private function handleDailyProduction(
        string $qLower,
        string $firstName,
        string $timeGreeting,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?Carbon $refDate
    ): array {
        $today = ($refDate ? $refDate->copy() : now('Asia/Jakarta'))->startOfDay();
        $targetDate = $today->copy();
        $dateLabel = 'Hari Ini ('.$targetDate->format('d M Y').')';

        if (str_contains($qLower, 'kemarin')) {
            $targetDate = $today->copy()->subDay();
            $dateLabel = 'Kemarin ('.$targetDate->format('d M Y').')';
        } elseif (preg_match('/(\d+)\s*hari\s*(yang\s*)?lalu/u', $qLower, $dm)) {
            $daysAgo = max(1, min(60, (int) $dm[1]));
            $targetDate = $today->copy()->subDays($daysAgo);
            $dateLabel = "{$daysAgo} Hari Lalu (".$targetDate->format('d M Y').')';
        } elseif (preg_match('/(?:tanggal|tgl)\s*(\d{1,2})/u', $qLower, $dm)) {
            $dNum = max(1, min(31, (int) $dm[1]));
            try {
                $targetDate = Carbon::create($year, $month, min($dNum, Carbon::create($year, $month, 1)->daysInMonth));
                $dateLabel = 'Tanggal '.$targetDate->format('d M Y');
            } catch (\Throwable) {
            }
        }

        $dateStr = $targetDate->format('Y-m-d');
        $linesToShow = $line === 'ALL' ? ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] : [$line];

        $shiftsByLine = \App\Models\LoadingShift::whereDate('shift_date', $dateStr)
            ->whereIn('line', $linesToShow)
            ->get()
            ->groupBy(fn ($s) => strtoupper((string) $s->line));

        // Jika lokal kosong pada tanggal tersebut, fallback langsung ke epindo_master
        $lineStats = [];
        $totalDm = 0.0;
        $totalInspDm = 0.0;
        $totalNgDm = 0.0;

        foreach ($linesToShow as $lCode) {
            $lShifts = $shiftsByLine->get($lCode, collect());
            $dm = round((float) $lShifts->sum('hasil_loading_dm'), 1);
            $inspDm = round((float) $lShifts->sum('inspeksi_total_dm'), 1);
            $ngDm = round((float) $lShifts->sum('inspeksi_ng_dm'), 1);
            $ngPct = $inspDm > 0
                ? round(($ngDm / $inspDm) * 100, 2)
                : ($lShifts->isNotEmpty() ? round((float) $lShifts->avg('ng_pct'), 2) : 0.0);

            $totalDm += $dm;
            $totalInspDm += $inspDm;
            $totalNgDm += $ngDm;

            $lineStats[$lCode] = [
                'dm' => $dm,
                'insp_dm' => $inspDm,
                'ng_dm' => $ngDm,
                'ng_pct' => $ngPct,
                'shifts' => $lShifts->count(),
            ];
        }

        $overallNgPct = $totalInspDm > 0 ? round(($totalNgDm / $totalInspDm) * 100, 2) : 0.0;

        // Ambil kondisi chemical & parameter proses (QCPC) untuk periode tanggal tersebut
        $qcpcParam = $this->tableApi->qcpcParameters((int) $targetDate->year, (int) $targetDate->month, $line);
        $qcpcChem = $this->tableApi->qcpcChemical((int) $targetDate->year, (int) $targetDate->month, $line);

        $chemSum = $qcpcChem['summary'] ?? [];
        $paramSum = $qcpcParam['summary'] ?? [];
        $chemCompliancePct = (float) ($chemSum['compliance_pct'] ?? 0);
        $chemOosCount = (int) ($chemSum['total_oos'] ?? 0);
        $chemChecks = (int) ($chemSum['total_checks'] ?? 0);

        $phPct = (float) ($paramSum['avg_ph_pct'] ?? 0);
        $tempPct = (float) ($paramSum['avg_temp_pct'] ?? 0);
        $ampPct = (float) ($paramSum['avg_amp_pct'] ?? 0);
        $qcpcOverallPct = round(($phPct + $tempPct + $ampPct) / 3, 1);
        $paramOosCount = (int) ($paramSum['total_param_oos'] ?? 0);

        $bullets = [];
        foreach ($lineStats as $lCode => $st) {
            $dmFmt = number_format($st['dm'], 1, ',', '.');
            $ngFmt = number_format($st['ng_pct'], 2, ',', '.');
            $ngDmFmt = number_format($st['ng_dm'], 1, ',', '.');
            $bullets[] = "• **{$lCode}**: **{$dmFmt} dm²** · NG **{$ngFmt}%** ({$ngDmFmt} dm²)";
        }

        $totalDmFmt = number_format($totalDm, 1, ',', '.');
        $overallNgFmt = number_format($overallNgPct, 2, ',', '.');
        $chemStatus = $chemOosCount > 0
            ? "Perlu perhatian — kepatuhan **{$this->idNum($chemCompliancePct)}%** ({$chemOosCount} OOS dari {$chemChecks} cek)"
            : "Stabil — kepatuhan **{$this->idNum($chemCompliancePct)}%**";
        $paramStatus = $paramOosCount > 0
            ? "Rata-rata **{$this->idNum($qcpcOverallPct)}%** (pH {$this->idNum($phPct)}%, Suhu {$this->idNum($tempPct)}%, Ampere {$this->idNum($ampPct)}% · {$paramOosCount} OOS)"
            : "Normal / On-Spec — rata-rata **{$this->idNum($qcpcOverallPct)}%** (pH {$this->idNum($phPct)}%, Suhu {$this->idNum($tempPct)}%, Ampere {$this->idNum($ampPct)}%)";

        $reply = "🏭 **Rangkuman Hasil Produksi — {$dateLabel}**\n\n"
            ."**1. Hasil Produksi & Persentase NG per Line (dm²):**\n"
            .implode("\n", $bullets)."\n"
            ."• **Total Plant:** **{$totalDmFmt} dm²** · Rata-rata NG **{$overallNgFmt}%**\n\n"
            ."**2. Kondisi Chemical:** {$chemStatus}\n"
            ."**3. Kondisi Parameter Proses (QCPC):** {$paramStatus}";

        // Ringkas untuk suara agar natural & enak didengar
        $topLine = collect($lineStats)->sortByDesc('dm')->keys()->first();
        $topDm = $topLine ? $lineStats[$topLine]['dm'] : 0;
        $worstNgLine = collect($lineStats)->filter(fn ($s) => $s['dm'] > 0)->sortByDesc('ng_pct')->keys()->first();

        $speech = "{$timeGreeting} {$firstName}! Untuk hasil produksi {$dateLabel}, total output seluruh line mencapai {$this->idNum($totalDm, 1)} desimeter persegi dengan rata-rata en ge {$this->idNum($overallNgPct, 2)} persen. ";
        if ($topLine && $topDm > 0) {
            $speech .= "Produksi tertinggi ada di {$this->speakLine($topLine)} sebesar {$this->idNum($topDm, 1)} desimeter persegi. ";
        }
        if ($worstNgLine && $lineStats[$worstNgLine]['ng_pct'] > 0) {
            $speech .= "Persentase en ge tertinggi di {$this->speakLine($worstNgLine)} sebesar {$this->idNum($lineStats[$worstNgLine]['ng_pct'], 2)} persen. ";
        }
        $speech .= "Untuk kondisi chemical kepatuhannya {$this->idNum($chemCompliancePct)} persen, dan kondisi parameter proses Q C P C berada di {$this->idNum($qcpcOverallPct)} persen. Detail per line sudah Epi tampilkan di layar ya, {$firstName}.";

        return $this->pack(
            'daily_production',
            $reply,
            $speech,
            ['loading-shifts', 'qcpc-chemical', 'qcpc-parameters'],
            [
                ['label' => 'Total Output', 'value' => $totalDmFmt.' dm²'],
                ['label' => 'NG (dm²)', 'value' => $overallNgFmt.'%'],
                ['label' => 'Chemical', 'value' => $this->idNum($chemCompliancePct).'%'],
                ['label' => 'Param Proses', 'value' => $this->idNum($qcpcOverallPct).'%'],
            ],
            [
                'Cek masalah kualitas QCPC di PZ6',
                'Bagaimana OEE semua line bulan ini?',
                'Ada berapa SPP overdue dan downtime tertinggi?',
            ],
            $line,
            $this->monthName((int) $targetDate->month)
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

    private function handleTeachPronunciation(string $question, string $firstName, string $line, string $monthName, ?User $user, EpiLearningService $learning): array
    {
        if (preg_match('/^(?:baca|ucap|lafalkan|pelafalan)\s+["\']?([a-z0-9\-\s]{2,40})["\']?\s+(?:sebagai|adalah|jadi|menjadi|=)\s+["\']?(.+?)["\']?$/iu', trim($question), $m)) {
            $word = trim($m[1]);
            $phonetic = trim($m[2], " .!\"'");
            $learning->teachPronunciation($word, $phonetic, $user);

            $reply = "Siap {$firstName}! Saya sudah belajar pelafalan baru:\n• Kata **{$word}** sekarang akan saya baca sebagai **\"{$phonetic}\"**.\n\nCoba dengarkan: \"Proses {$word} berjalan normal.\"";
            $speech = "Siap {$firstName}, saya sudah catat. Kata {$phonetic} sekarang akan saya baca sebagai {$phonetic}. Contoh kalimatnya, proses {$phonetic} berjalan normal.";

            return $this->pack(
                'teach_pronunciation',
                $reply,
                $speech,
                ['epi-learning'],
                [['label' => 'Belajar Pelafalan', 'value' => "{$word} -> {$phonetic}"]],
                ['Bagaimana OEE semua line bulan ini?', 'Cek masalah kualitas QCPC di PZ6'],
                $line,
                $monthName
            );
        }

        return $this->pack(
            'teach_pronunciation',
            "Untuk mengajari pelafalan baru, ketik format: **baca [kata] sebagai [pelafalan]**.\nContoh: `baca chromate sebagai kromeit` atau `baca sealing sebagai siling`.",
            "Untuk mengajari pelafalan baru, ketik format: baca kata sebagai pelafalannya. Contohnya, baca chromate sebagai kromeit.",
            ['epi-learning'],
            [],
            ['baca chromate sebagai kromeit', 'baca sealer sebagai siler'],
            $line,
            $monthName
        );
    }

    private function handleTeachKnowledge(string $question, string $firstName, string $line, string $monthName, ?User $user, EpiLearningService $learning): array
    {
        $body = trim((string) preg_replace('/^(ingatlah|ingat bahwa|ingat:|ingat|catat bahwa|catat:|catat|pelajari bahwa|pelajari:|pelajari|ajari epi:|ajari)\s*/iu', '', $question));
        if ($body === '' || mb_strlen($body) < 5) {
            return $this->pack(
                'teach_knowledge',
                "Silakan tulis informasi yang ingin saya ingat, misalnya:\n• `Ingat bahwa chromate yellow dipakai di line PZ6 untuk ketahanan korosi`\n• `Pelajari: sealing adalah proses penutupan pori lapisan plating`",
                "Silakan tulis informasi yang ingin saya ingat ya {$firstName}. Misalnya, ingat bahwa chromate yellow dipakai di line P Z 6.",
                ['epi-learning'],
                [],
                ['Ingat bahwa sealer dipakai setelah chromate'],
                $line,
                $monthName
            );
        }

        $trigger = $body;
        if (preg_match('/^([^:=\n]{2,60}?)\s+(?:adalah|artinya|merupakan|dipakai|berfungsi|=)\s+(.+)$/iu', $body, $m)) {
            $trigger = trim($m[1]);
        }

        $learning->teachKnowledge($trigger, $body, $user);

        return $this->pack(
            'teach_knowledge',
            "Terima kasih {$firstName}! Saya sudah mempelajari dan menyimpan pengetahuan baru ini untuk **{$trigger}**:\n> {$body}\n\nLain kali jika ada yang menanyakan tentang **{$trigger}**, saya akan langsung menjawab dari catatan ini.",
            "Terima kasih {$firstName}, saya sudah mencatat dan mempelajari informasi tentang {$trigger}.",
            ['epi-learning'],
            [['label' => 'Pengetahuan Tersimpan', 'value' => $trigger]],
            ["Apa itu {$trigger}?", 'Bagaimana OEE semua line bulan ini?'],
            $line,
            $monthName
        );
    }

    private function handleUtilityEnergy(string $qLower, int $year, int $month, string $monthName, string $line, ?string $dateFrom = null, ?string $dateTo = null, ?Carbon $referenceDate = null): array
    {
        [$fromIso, $toIso, $periodLabel] = $this->detectPeriodRange($qLower, $year, $month, $monthName, $dateFrom, $dateTo, $referenceDate);
        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $solar = (float) ($db->table('solar')->whereBetween('tgl', [$fromIso, $toIso])->sum('solar_pakai') ?? 0);
            $cng = (float) ($db->table('cng')->whereBetween('tgl', [$fromIso, $toIso])->sum('cng') ?? 0);
            $air = (float) ($db->table('air')->whereBetween('tgl', [$fromIso, $toIso])->sum('total_total') ?? 0);

            $kwh = 0.0;
            foreach ([
                'listrik_pz6' => 'kwh_pakaitotal_pz6',
                'listrik_pbr' => 'kwh_pakaitotal_pbr',
                'listrik_pn1' => 'kwh_pakaitotal_pn1',
                'listrik_phc1' => 'kwh_pakaitotal_phc1',
                'listrik_pen' => 'kwh_pakaitotal_pen',
                'listrik_chiller' => 'kwh_pakaitotal_chiller',
                'listrik_figc' => 'kwh_pakaitotal_figc',
            ] as $tbl => $col) {
                try {
                    $kwh += (float) $db->table($tbl)->whereBetween('tgl', [$fromIso, $toIso])->sum($col);
                } catch (Throwable) {
                }
            }

            $reply = "**Monitoring Utility & Energi — {$periodLabel}**\n"
                ."• **Solar:** ".$this->idNum($solar, 1)." Liter\n"
                ."• **CNG:** ".$this->idNum($cng, 1)." m³\n"
                ."• **Listrik:** ".$this->idNum($kwh, 0)." kWh\n"
                ."• **Air:** ".$this->idNum($air, 1)." m³";

            $speech = "Laporan utility periode {$periodLabel}: pemakaian solar ".$this->idNum($solar, 0)." liter, C N G ".$this->idNum($cng, 0)." meter kubik, listrik ".$this->idNum($kwh, 0)." kilowatt hour, dan air ".$this->idNum($air, 0)." meter kubik.";

            return $this->pack(
                'utility_energy',
                $reply,
                $speech,
                ['epindo-utility'],
                [
                    ['label' => 'Solar', 'value' => $this->idNum($solar, 0).' L'],
                    ['label' => 'CNG', 'value' => $this->idNum($cng, 0).' m³'],
                    ['label' => 'Listrik', 'value' => $this->idNum($kwh, 0).' kWh'],
                ],
                ['Bagaimana OEE semua line bulan ini?', 'Berapa SPP overdue bulan ini?'],
                $line,
                $monthName
            );
        } catch (Throwable $e) {
            return $this->pack(
                'utility_energy',
                'Data utility (Solar/CNG/Listrik/Air) sedang tidak dapat diakses dari database master.',
                'Maaf, data utility sedang tidak dapat diakses dari server.',
                ['epindo-utility'],
                [],
                ['Bagaimana OEE semua line bulan ini?'],
                $line,
                $monthName
            );
        }
    }

    private function handleMachinePerformance(string $qLower, int $year, int $month, string $monthName, string $line, ?string $dateFrom = null, ?string $dateTo = null, ?Carbon $referenceDate = null): array
    {
        [$fromIso, $toIso, $periodLabel] = $this->detectPeriodRange($qLower, $year, $month, $monthName, $dateFrom, $dateTo, $referenceDate);
        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $rows = $db->table('mtc_mesin as m')
                ->leftJoin('listmesin_mtc as lm', 'lm.id', '=', 'm.id_mesin')
                ->whereBetween('m.tgl', [$fromIso, $toIso])
                ->selectRaw("COALESCE(lm.nama_mesin, CONCAT('Mesin #', m.id_mesin)) as mesin, COUNT(*) as cases, SUM(CASE WHEN m.tgl_mulai IS NOT NULL AND m.jam_mulai IS NOT NULL AND m.tgl_selesai IS NOT NULL AND m.jam_selesai IS NOT NULL THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, CONCAT(m.tgl_mulai,' ',m.jam_mulai), CONCAT(m.tgl_selesai,' ',m.jam_selesai))/60) ELSE 0 END) as dt")
                ->groupBy('m.id_mesin', 'lm.nama_mesin')
                ->orderByDesc('dt')
                ->limit(5)
                ->get();

            $totalCases = (int) $rows->sum('cases');
            $totalDt = (float) $rows->sum('dt');
            $mttr = $totalCases > 0 ? $totalDt / $totalCases : 0.0;

            $topList = $rows->map(fn ($r, $idx) => ($idx + 1).". **{$r->mesin}**: {$r->cases}x rusak (".$this->idNum((float) $r->dt, 1)." jam)")->implode("\n");
            $reply = "**Machine Performance (MTTR & Top Downtime) — {$periodLabel}**\n"
                ."• **Rata-rata MTTR:** ".$this->idNum($mttr, 1)." jam/kasus\n"
                ."• **Top Mesin Bermasalah:**\n".($topList ?: '- Tidak ada downtime tercatat.');
            $top1 = $rows->first();
            $speech = "Performa mesin periode {$periodLabel}: rata-rata M T T R ".$this->idNum($mttr, 1)." jam. "
                .($top1 ? "Mesin dengan downtime tertinggi adalah {$top1->mesin} sebanyak {$top1->cases} kasus." : 'Belum ada catatan downtime.');

            return $this->pack(
                'machine_performance',
                $reply,
                $speech,
                ['mtc_mesin'],
                [
                    ['label' => 'Rata-rata MTTR', 'value' => $this->idNum($mttr, 1).' jam'],
                    ['label' => 'Top Mesin', 'value' => $top1?->mesin ?? '-'],
                ],
                ['Bagaimana jadwal preventive maintenance hari ini?', 'Berapa SPP overdue bulan ini?'],
                $line,
                $monthName
            );
        } catch (Throwable) {
            return $this->pack(
                'machine_performance',
                'Data Machine Performance (MTBF/MTTR) sedang tidak dapat diakses.',
                'Maaf, data performa mesin sedang tidak dapat diakses.',
                ['mtc_mesin'],
                [],
                ['Bagaimana jadwal preventive maintenance hari ini?'],
                $line,
                $monthName
            );
        }
    }

    private function handleSurfaceAreaDm2(
        string $qLower,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $referenceDate
    ): array {
        $loadingTables = [
            'PZ6' => 'loading_pz6',
            'PZIR' => 'loading_pzir',
            'PBR' => 'loading_barrel',
            'PN1' => 'loading_nikel',
            'PHC' => 'loading_phc',
            'PEN' => 'loading_pen',
        ];

        [$fromIso, $toIso, $periodLabel] = $this->detectPeriodRange($qLower, $year, $month, $monthName, $dateFrom, $dateTo, $referenceDate);
        [$colorFilter, $colorLabel] = $this->detectChromateFilter($qLower);

        $targetLines = $line === 'ALL' ? $loadingTables : [$line => $loadingTables[$line] ?? null];
        $targetLines = array_filter($targetLines);

        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $grandDm2 = 0.0;
            $grandLots = 0;
            $perLine = [];
            $perColor = [];

            foreach ($targetLines as $ln => $tbl) {
                $q = $db->table($tbl)
                    ->whereNull('deleted_at')
                    ->whereBetween('tgl_input_loading', [$fromIso, $toIso]);

                if ($colorFilter !== null) {
                    $q->whereRaw('LOWER(TRIM(COALESCE(color, ""))) LIKE ?', [$colorFilter]);
                }

                $rows = $q->selectRaw('COALESCE(NULLIF(TRIM(color), ""), "Tanpa Warna") as clr, COUNT(*) as cnt, SUM(COALESCE(total_luas_permukaan, 0)) as dm2')
                    ->groupBy('clr')
                    ->get();

                $lineDm2 = 0.0;
                $lineLots = 0;
                foreach ($rows as $r) {
                    $dm2 = (float) $r->dm2;
                    $cnt = (int) $r->cnt;
                    $clr = (string) $r->clr;
                    if (strtolower($clr) === 'null') {
                        $clr = 'Tanpa Warna';
                    }
                    $lineDm2 += $dm2;
                    $lineLots += $cnt;
                    $perColor[$clr] = ($perColor[$clr] ?? 0.0) + $dm2;
                }

                $perLine[$ln] = ['dm2' => $lineDm2, 'lots' => $lineLots];
                $grandDm2 += $lineDm2;
                $grandLots += $lineLots;
            }

            arsort($perColor);
            $scopeText = $line === 'ALL' ? 'Seluruh EPINDO (6 Line)' : "Line {$line}";
            $colorTitle = $colorLabel ? " — Chromate / Warna {$colorLabel}" : '';

            $reply = "**Perhitungan Luas Permukaan (dm²) — {$scopeText}{$colorTitle}**\n"
                ."Periode: **{$periodLabel}**\n"
                ."• **Total Luas:** **".$this->idNum($grandDm2, 1)." dm²** (".$this->idNum($grandLots, 0)." lot loading)\n";

            if ($line === 'ALL' && $perLine !== []) {
                $lineStr = collect($perLine)
                    ->sortByDesc('dm2')
                    ->map(fn ($v, $ln) => "• **{$ln}:** ".$this->idNum($v['dm2'], 1).' dm² ('.$this->idNum($v['lots'], 0).' lot)')
                    ->implode("\n");
                $reply .= "\n**Rincian per Line:**\n{$lineStr}\n";
            }

            if ($perColor !== []) {
                $colorStr = collect($perColor)
                    ->take(8)
                    ->map(function ($dm2, $clr) use ($grandDm2) {
                        $pct = $grandDm2 > 0 ? round(($dm2 / $grandDm2) * 100, 1) : 0;

                        return "• **{$clr}:** ".$this->idNum($dm2, 1)." dm² ({$pct}%)";
                    })
                    ->implode("\n");
                $reply .= "\n**Rincian per Jenis Chromate / Warna:**\n{$colorStr}";
            } else {
                $reply .= "\n_Tidak ada data loading yang cocok pada periode dan filter tersebut._";
            }

            $spokenScope = $line === 'ALL' ? 'seluruh Epindo' : $this->speakLine($line);
            $spokenColor = $colorLabel ? " khusus {$colorLabel}" : '';
            $speech = "Total luas permukaan{$spokenColor} untuk {$spokenScope} pada periode {$periodLabel} adalah ".$this->idNum($grandDm2, 0)." desimeter persegi dari ".$this->idNum($grandLots, 0)." lot.";
            if ($perColor !== [] && $colorLabel === null) {
                $topClr = array_key_first($perColor);
                $topVal = $perColor[$topClr];
                $speech .= " Paling banyak adalah {$topClr} sebesar ".$this->idNum($topVal, 0)." desimeter persegi.";
            }

            $highlights = [
                ['label' => 'Total Luas', 'value' => $this->idNum($grandDm2, 1).' dm²'],
                ['label' => 'Jumlah Lot', 'value' => $this->idNum($grandLots, 0).' lot'],
            ];
            if ($perColor !== []) {
                $topClr = array_key_first($perColor);
                $highlights[] = ['label' => 'Terbanyak', 'value' => "{$topClr}: ".$this->idNum($perColor[$topClr], 0).' dm²'];
            }

            return $this->pack(
                'surface_area_dm2',
                $reply,
                $speech,
                array_values($targetLines),
                $highlights,
                ['Hitung luas dm2 Chromate Yellow di PZ6', 'Total luas dm2 seluruh EPINDO bulan ini', 'Hitung luas Black Chromate di PBR'],
                $line,
                $monthName
            );
        } catch (Throwable $e) {
            return $this->pack(
                'surface_area_dm2',
                'Data luas dm² dari database loading sedang tidak dapat diakses.',
                'Maaf, data luas desimeter persegi sedang tidak dapat diakses dari server.',
                ['loading'],
                [],
                ['Total luas dm2 seluruh EPINDO bulan ini'],
                $line,
                $monthName
            );
        }
    }

    /** @return array{0: string, 1: string, 2: string} [fromIso, toIso, label] */
    private function detectPeriodRange(string $q, int $year, int $month, string $monthName, ?string $dateFrom, ?string $dateTo, ?Carbon $ref): array
    {
        $anchor = ($ref ?? now())->copy();
        if (preg_match('/\b(hari ini|today)\b/u', $q)) {
            $iso = $anchor->format('Y-m-d');

            return [$iso, $iso, $anchor->format('d-m-Y')];
        }
        if (preg_match('/\b(kemarin|yesterday)\b/u', $q)) {
            $y = $anchor->copy()->subDay();
            $iso = $y->format('Y-m-d');

            return [$iso, $iso, $y->format('d-m-Y')];
        }
        // 1) Rentang tanggal ISO: 2026-10-15 s/d 2026-11-10
        if (preg_match('/(\d{4}-\d{2}-\d{2})\s*(?:s\/?d|sampai(?:\s+dengan)?|hingga|-|ke)\s*(\d{4}-\d{2}-\d{2})/u', $q, $m)) {
            return [$m[1], $m[2], "{$m[1]} s/d {$m[2]}"];
        }
        // 2) Rentang tanggal DD-MM-YYYY atau DD/MM/YYYY
        if (preg_match('/(\d{1,2}[-\/]\d{1,2}[-\/]20\d{2})\s*(?:s\/?d|sampai(?:\s+dengan)?|hingga|-|ke)\s*(\d{1,2}[-\/]\d{1,2}[-\/]20\d{2})/u', $q, $m)) {
            $d1 = Carbon::parse(str_replace('/', '-', $m[1]));
            $d2 = Carbon::parse(str_replace('/', '-', $m[2]));

            return [$d1->format('Y-m-d'), $d2->format('Y-m-d'), $d1->format('d-m-Y').' s/d '.$d2->format('d-m-Y')];
        }
        if (preg_match('/\b(20\d{2})\b/u', $q, $ym)) {
            $year = (int) $ym[1];
        }
        $monthPattern = implode('|', array_keys(self::MONTH_MAP));
        // 3) Rentang tanggal lintas bulan/tahun: "(dari) (tanggal) 15 oktober (2026) sampai (tanggal) 10 november (2026)"
        if (preg_match('/(?:tanggal|tgl)?\s*(\d{1,2})\s+('.$monthPattern.')(?:\s+(20\d{2}))?\s*(?:s\/?d|sampai(?:\s+dengan)?|hingga|-|ke)\s*(?:tanggal|tgl)?\s*(\d{1,2})\s+('.$monthPattern.')(?:\s+(20\d{2}))?/u', $q, $dm)) {
            $m1 = self::MONTH_MAP[strtolower($dm[2])] ?? $month;
            $y1 = ! empty($dm[3]) ? (int) $dm[3] : $year;
            $m2 = self::MONTH_MAP[strtolower($dm[5])] ?? $month;
            $y2 = ! empty($dm[6]) ? (int) $dm[6] : $y1;
            $d1 = Carbon::create($y1, $m1, max(1, min(31, (int) $dm[1])));
            $d2 = Carbon::create($y2, $m2, max(1, min(31, (int) $dm[4])));

            return [$d1->format('Y-m-d'), $d2->format('Y-m-d'), $d1->format('d').' '.$this->monthName($m1)." {$y1} s/d ".$d2->format('d').' '.$this->monthName($m2)." {$y2}"];
        }
        // 4) Rentang tanggal dalam bulan yang sama: "tanggal 5 sampai 20 november 2026"
        if (preg_match('/(?:tanggal|tgl)\s*(\d{1,2})\s*(?:-|s\/?d|sampai(?:\s+dengan)?|hingga|ke)\s*(?:tanggal|tgl)?\s*(\d{1,2})\s*(?:('.$monthPattern.'))?(?:\s+(20\d{2}))?/u', $q, $dm)) {
            $mNum = ! empty($dm[3]) ? (self::MONTH_MAP[strtolower($dm[3])] ?? $month) : $month;
            $yNum = ! empty($dm[4]) ? (int) $dm[4] : $year;
            $d1 = Carbon::create($yNum, $mNum, max(1, min(31, (int) $dm[1])));
            $d2 = Carbon::create($yNum, $mNum, max(1, min(31, (int) $dm[2])));

            return [$d1->format('Y-m-d'), $d2->format('Y-m-d'), $d1->format('d').'–'.$d2->format('d').' '.$this->monthName($mNum)." {$yNum}"];
        }
        // 5) Rentang bulan ke bulan: "(dari) (bulan) januari (2026) sampai (bulan) juni (2026)"
        if (preg_match('/(?:bulan\s+)?('.$monthPattern.')(?:\s+(20\d{2}))?\s*(?:s\/?d|sampai(?:\s+dengan)?|hingga|-|ke)\s*(?:bulan\s+)?('.$monthPattern.')(?:\s+(20\d{2}))?/u', $q, $mm)) {
            $m1 = self::MONTH_MAP[strtolower($mm[1])] ?? 1;
            $y1 = ! empty($mm[2]) ? (int) $mm[2] : $year;
            $m2 = self::MONTH_MAP[strtolower($mm[3])] ?? 12;
            $y2 = ! empty($mm[4]) ? (int) $mm[4] : ($m2 < $m1 ? $y1 + 1 : $y1);
            $d1 = Carbon::create($y1, $m1, 1);
            $d2 = Carbon::create($y2, $m2, 1)->endOfMonth();

            return [$d1->format('Y-m-d'), $d2->format('Y-m-d'), $this->monthName($m1)." {$y1} s/d ".$this->monthName($m2)." {$y2}"];
        }
        // 6) Rentang tahun ke tahun: "(dari) (tahun) 2024 sampai (tahun) 2026"
        if (preg_match('/(?:tahun\s+)?(20\d{2})\s*(?:s\/?d|sampai(?:\s+dengan)?|hingga|-|ke)\s*(?:tahun\s+)?(20\d{2})/u', $q, $yy)) {
            $y1 = min((int) $yy[1], (int) $yy[2]);
            $y2 = max((int) $yy[1], (int) $yy[2]);

            return ["{$y1}-01-01", "{$y2}-12-31", "Tahun {$y1} s/d {$y2}"];
        }
        if (preg_match('/\b(tahun|seluruh tahun|sepanjang)\s+20\d{2}\b/u', $q) && $this->detectMonth($q) === null) {
            return ["{$year}-01-01", "{$year}-12-31", "Tahun {$year}"];
        }
        if ($dateFrom && $dateTo && $this->detectMonth($q) === null) {
            return [$dateFrom, $dateTo, "{$dateFrom} s/d {$dateTo}"];
        }

        $start = Carbon::create($year, $month, 1);

        return [$start->format('Y-m-d'), $start->copy()->endOfMonth()->format('Y-m-d'), "{$monthName} {$year}"];
    }

    private function handleChemicalByProcess(
        string $qLower,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $referenceDate
    ): array {
        [$fromIso, $toIso, $periodLabel] = $this->detectPeriodRange($qLower, $year, $month, $monthName, $dateFrom, $dateTo, $referenceDate);
        $dbLine = $line === 'PHC' ? 'PHC1' : $line;

        // Deteksi filter nama proses/chemical dari pertanyaan user
        $processKeyword = null;
        foreach ([
            'degresing' => 'degres', 'degreasing' => 'degres',
            'anodic' => 'anodic', 'cathodic' => 'cathodic',
            'pickling' => 'pickl', 'activation' => 'activat',
            'neutral' => 'neutral', 'yellow chromate' => 'yellow',
            'black chromate' => 'black', 'blue chromate' => 'blue',
            'chromate' => 'chromat', 'sealing' => 'seal', 'sealer' => 'seal',
            'plating' => 'plat', 'nickel' => 'nick', 'nikel' => 'nick',
            'hard chrome' => 'chrome', 'etching' => 'etch',
        ] as $kw => $likeVal) {
            if (str_contains($qLower, $kw)) {
                $processKeyword = $likeVal;
                break;
            }
        }

        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $q = $db->table('analisa_dan_proses as a')
                ->leftJoin('proses_chemical as p', 'p.id', '=', 'a.id_proses')
                ->where('a.aktif', 1)
                ->whereRaw('LOWER(a.chemical) NOT IN ("temperature", "ampere", "oil content", "ph", "voltage", "voltase")');

            if ($line !== 'ALL') {
                $q->whereIn('a.line', array_unique([$line, $dbLine]));
            }
            if ($processKeyword !== null) {
                $q->where(function ($sub) use ($processKeyword) {
                    $sub->whereRaw('LOWER(COALESCE(p.nama_proses, "")) LIKE ?', ["%{$processKeyword}%"])
                        ->orWhereRaw('LOWER(COALESCE(a.chemical, "")) LIKE ?', ["%{$processKeyword}%"]);
                });
            }

            $qcpcRows = $q->orderBy('a.line')
                ->orderBy('p.urutan')
                ->select('a.line', 'p.nama_proses', 'a.chemical', 'a.std_min', 'a.std_max', 'a.satuan', 'a.frekuensi')
                ->get();

            // Ambil juga pemakaian aktual chemical pada periode tersebut (jika ada)
            $usageQuery = $db->table('usage_chemical as u')
                ->leftJoin('chemical as c', 'c.id', '=', 'u.id_chemical')
                ->leftJoin('proses_chemical as p', 'p.id', '=', 'c.proses')
                ->whereNull('u.deleted_at')
                ->whereBetween('u.tgl', [$fromIso, $toIso]);
            if ($line !== 'ALL') {
                $usageQuery->whereIn('u.line', array_unique([$line, $dbLine]));
            }
            if ($processKeyword !== null) {
                $usageQuery->where(function ($sub) use ($processKeyword) {
                    $sub->whereRaw('LOWER(COALESCE(p.nama_proses, "")) LIKE ?', ["%{$processKeyword}%"])
                        ->orWhereRaw('LOWER(COALESCE(c.chemical, "")) LIKE ?', ["%{$processKeyword}%"]);
                });
            }
            $usageRows = $usageQuery
                ->selectRaw("COALESCE(p.nama_proses, 'Proses') as proses, COALESCE(c.chemical, CONCAT('Chem #', u.id_chemical)) as chem, SUM(COALESCE(NULLIF(u.jml_chemical_aktual,0), u.jml_pemakaian_line, 0)) as qty, MAX(u.satuan) as sat")
                ->groupBy('p.nama_proses', 'c.chemical', 'u.id_chemical')
                ->havingRaw('qty > 0')
                ->orderByDesc('qty')
                ->limit(8)
                ->get();

            $grouped = [];
            foreach ($qcpcRows as $r) {
                $ln = $r->line === 'PHC1' ? 'PHC' : $r->line;
                $proc = $r->nama_proses ?: 'Umum';
                $std = ($r->std_min !== null || $r->std_max !== null)
                    ? " ({$r->std_min}–{$r->std_max} {$r->satuan})"
                    : '';
                $grouped[$ln][$proc][] = "{$r->chemical}{$std}";
            }

            $scopeText = $line === 'ALL' ? 'Semua Line' : "Line {$line}";
            $procTitle = $processKeyword ? ' (Filter Proses/Chemical)' : '';
            $reply = "**Daftar Chemical per Proses Berdasarkan QCPC — {$scopeText}{$procTitle}**\n";

            if ($grouped === []) {
                $reply .= "• Tidak ditemukan data chemical QCPC yang cocok untuk filter tersebut.\n";
            } else {
                foreach (array_slice($grouped, 0, 6, true) as $ln => $procs) {
                    $reply .= "\n**[{$ln}]**\n";
                    foreach (array_slice($procs, 0, 8, true) as $proc => $chems) {
                        $uniqueChems = array_values(array_unique($chems));
                        $reply .= "• **{$proc}:** ".implode(', ', $uniqueChems)."\n";
                    }
                }
            }

            if ($usageRows->isNotEmpty()) {
                $reply .= "\n**Pemakaian Aktual Periode {$periodLabel}:**\n"
                    .$usageRows->map(fn ($u) => "• **{$u->proses} — {$u->chem}:** ".$this->idNum((float) $u->qty, 1)." {$u->sat}")->implode("\n");
            }

            $procCount = collect($grouped)->sum(fn ($p) => count($p));
            $chemCount = $qcpcRows->pluck('chemical')->unique()->count();
            $spokenLine = $line === 'ALL' ? 'semua line' : $this->speakLine($line);
            $speech = "Berdasarkan standar Q C P C pada {$spokenLine}, tercatat {$chemCount} jenis chemical di {$procCount} proses.";
            if ($grouped !== []) {
                $firstLn = array_key_first($grouped);
                $firstProc = array_key_first($grouped[$firstLn]);
                $sampleChem = implode(', ', array_slice(array_unique($grouped[$firstLn][$firstProc]), 0, 3));
                $speech .= " Contohnya pada proses {$firstProc} menggunakan {$sampleChem}.";
            }

            return $this->pack(
                'chemical_by_process',
                $reply,
                $speech,
                ['analisa_dan_proses', 'proses_chemical', 'usage_chemical'],
                [
                    ['label' => 'Jenis Chemical QCPC', 'value' => "{$chemCount} chemical"],
                    ['label' => 'Jumlah Proses', 'value' => "{$procCount} proses"],
                ],
                ['Chemical apa saja di proses Degreasing PZ6?', 'Chemical untuk Yellow Chromate PZ6', 'Total luas dm2 seluruh EPINDO bulan ini'],
                $line,
                $monthName
            );
        } catch (Throwable) {
            return $this->pack(
                'chemical_by_process',
                'Data chemical QCPC per proses sedang tidak dapat diakses.',
                'Maaf, data chemical Q C P C sedang tidak dapat diakses dari server.',
                ['analisa_dan_proses'],
                [],
                ['Cek masalah kualitas QCPC di PZ6'],
                $line,
                $monthName
            );
        }
    }

    /** @return array{0: ?string, 1: ?string} [SQL LIKE pattern, Display Label] */
    private function detectChromateFilter(string $q): array
    {
        if (preg_match('/yellow\s*iron/u', $q)) {
            return ['yellow iron%', 'Yellow Iron'];
        }
        if (preg_match('/black\s*iron/u', $q)) {
            return ['black iron%', 'Black Iron'];
        }
        if (preg_match('/hard\s*chrome/u', $q)) {
            return ['hard chrome%', 'Hard Chrome'];
        }
        if (preg_match('/no\s*chrome/u', $q)) {
            return ['no chrome%', 'No Chrome'];
        }
        if (preg_match('/\b(yellow|kuning)\b/u', $q)) {
            return ['yellow%', 'Yellow'];
        }
        if (preg_match('/\b(black|hitam)\b/u', $q)) {
            return ['black%', 'Black'];
        }
        if (preg_match('/\b(blue|biru|clear)\b/u', $q)) {
            return ['blue%', 'Blue'];
        }
        if (preg_match('/\bnimuden\b/u', $q)) {
            return ['nimuden%', 'Nimuden'];
        }
        if (preg_match('/(?<!no\s)(?<!hard\s)\bchrome\b/u', $q)) {
            return ['%chrome%', 'Chrome'];
        }

        return [null, null];
    }

    private function handlePartReturnStatus(
        string $question,
        string $qLower,
        int $year,
        int $month,
        string $monthName,
        string $line,
        ?string $dateFrom,
        ?string $dateTo,
        ?Carbon $referenceDate
    ): array {
        [$fromIso, $toIso, $periodLabel] = $this->detectPeriodRange($qLower, $year, $month, $monthName, $dateFrom, $dateTo, $referenceDate);

        // Jika tidak menyebut bulan/tanggal eksplisit tapi menyebut status/part tertentu, gunakan rentang 90 hari terakhir agar data terbaru ikut terbaca
        $hasExplicitPeriod = $this->detectMonth($qLower) !== null || preg_match('/\b(20\d{2}|hari ini|kemarin|tanggal|tgl)\b/u', $qLower);
        if (! $hasExplicitPeriod && ! $dateFrom) {
            $anchor = ($referenceDate ?? now())->copy();
            $fromIso = $anchor->copy()->subDays(90)->format('Y-m-d');
            $toIso = $anchor->format('Y-m-d');
            $periodLabel = '90 Hari Terakhir';
        }

        $filterStatus = null;
        if (preg_match('/belum\s*(di\s*)?kirim/u', $qLower)) {
            $filterStatus = 'pending';
        } elseif (preg_match('/sudah\s*(di\s*)?kirim/u', $qLower)) {
            $filterStatus = 'sent';
        }

        // Deteksi kata kunci pencarian part / customer / no SJ (jika ada)
        $searchTerm = null;
        $monthWords = implode('|', array_keys(self::MONTH_MAP));
        $cleaned = trim((string) preg_replace('/\b(cek|lihat|tampilkan|status|part|return|retur|customer|dari|apakah|sudah|belum|dikirim|kirim|lagi|kembali|saat|ini|di|ke|pada|bulan|tahun|tanggal|tgl|line|pz6|pzir|pn1|pbr|phc|pen|yang|ada|berapa|total|dan|untuk|bagaimana|apa|mana|saja|sj|20\d{2}|'.$monthWords.')\b/iu', ' ', $question));
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $cleaned), " ?!.,\"'");
        if (mb_strlen($cleaned) >= 3 && ! preg_match('/^\d{4}$/', $cleaned)) {
            $searchTerm = $cleaned;
        }

        try {
            $db = \Illuminate\Support\Facades\DB::connection('epindo_master');
            $q = $db->table('do_cus_replatting as d')
                ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'd.cus_id')
                ->leftJoin('part_all as p', 'p.part_id', '=', 'd.part_id')
                ->whereBetween('d.tgl_incoming', [$fromIso, $toIso])
                ->select([
                    'd.id', 'd.no_surat_jalan', 'd.tgl_incoming', 'd.qty_aktual', 'd.tipe_qty',
                    'd.jenis_part', 'd.sisa_blm_dikirim', 'd.qty_sisa_inspeksi',
                    'c.cus_code', 'c.cus_name', 'p.partname', 'p.partno', 'p.processline1',
                ]);

            if ($line !== 'ALL') {
                $q->whereRaw('UPPER(COALESCE(p.processline1, "")) = ?', [$line]);
            }
            if ($filterStatus === 'pending') {
                $q->where('d.sisa_blm_dikirim', '>', 0);
            } elseif ($filterStatus === 'sent') {
                $q->where('d.sisa_blm_dikirim', '<=', 0);
            }
            if ($searchTerm !== null) {
                $like = '%'.mb_strtolower($searchTerm).'%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(COALESCE(p.partname, "")) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(p.partno, "")) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(c.cus_name, "")) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(c.cus_code, "")) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(d.no_surat_jalan, "")) LIKE ?', [$like]);
                });
            }

            $rows = $q->orderByDesc('d.tgl_incoming')->orderByDesc('d.id')->get();
            $doIds = $rows->pluck('id')->all();

            $sjByDo = collect();
            $inspByDo = collect();
            if ($doIds !== []) {
                $sjByDo = $db->table('item_sj_replating_customer as isj')
                    ->join('sj_replating_customer as sj', 'sj.id', '=', 'isj.sj_id')
                    ->whereNull('isj.deleted_at')
                    ->whereNull('sj.deleted_at')
                    ->whereIn('isj.id_do_replating', $doIds)
                    ->select('isj.id_do_replating', 'isj.qty', 'sj.no_surat_jalan', 'sj.tgl_terbit', 'sj.status_print')
                    ->orderByDesc('sj.tgl_terbit')
                    ->get()
                    ->groupBy('id_do_replating');

                $inspByDo = $db->table('inspeksi_return')
                    ->whereIn('id_do', $doIds)
                    ->select('id_do', 'status', 'qty')
                    ->get()
                    ->groupBy('id_do');
            }

            $totalCases = $rows->count();
            $totalQtyIn = (float) $rows->sum('qty_aktual');
            $totalQtyRemain = (float) $rows->sum(fn ($r) => max(0, (float) $r->sisa_blm_dikirim));
            $sentAllCount = $rows->filter(fn ($r) => (float) $r->sisa_blm_dikirim <= 0)->count();
            $partialCount = $rows->filter(fn ($r) => (float) $r->sisa_blm_dikirim > 0 && (float) $r->sisa_blm_dikirim < (float) $r->qty_aktual)->count();
            $unsentCount = $rows->filter(fn ($r) => (float) $r->sisa_blm_dikirim >= (float) $r->qty_aktual && (float) $r->qty_aktual > 0)->count();

            $scopeText = $line === 'ALL' ? 'Semua Line' : "Line {$line}";
            $filterNote = $searchTerm ? " · Filter: \"{$searchTerm}\"" : '';
            $reply = "**Status Part Return Customer (`project_epindo`) — {$scopeText} ({$periodLabel}{$filterNote})**\n"
                ."• **Total Return:** **{$totalCases} item** (".$this->idNum($totalQtyIn, 0)." pcs) | **Belum Dikirim:** ".$this->idNum($totalQtyRemain, 0)." pcs\n"
                ."• **Ringkasan Pengiriman Balik:** Sudah dikirim semua **{$sentAllCount}** · Dikirim sebagian **{$partialCount}** · Belum dikirim **{$unsentCount}**\n";

            if ($rows->isEmpty()) {
                $reply .= "\n_Tidak ada data part return customer pada periode / filter tersebut._";
            } else {
                $detail = $rows->take(8)->map(function ($r) use ($sjByDo, $inspByDo) {
                    $qty = (float) $r->qty_aktual;
                    $sisa = max(0.0, (float) $r->sisa_blm_dikirim);
                    $sentQty = max(0.0, $qty - $sisa);
                    $sjs = $sjByDo->get($r->id) ?? collect();
                    $insps = $inspByDo->get($r->id) ?? collect();

                    if ($sisa <= 0) {
                        $shipLabel = '✅ **Sudah Dikirim Semua**';
                    } elseif ($sentQty > 0) {
                        $shipLabel = '🟡 **Dikirim Sebagian** (terkirim '.$this->idNum($sentQty, 0).', sisa '.$this->idNum($sisa, 0).' '.$r->tipe_qty.')';
                    } elseif ((float) $r->qty_sisa_inspeksi <= 0 || $insps->isNotEmpty()) {
                        $shipLabel = '🔵 **Sudah Inspeksi (Siap Kirim / Menunggu SJ)**';
                    } else {
                        $shipLabel = '⏳ **Proses / Menunggu Inspeksi** (sisa inspeksi '.$this->idNum((float) $r->qty_sisa_inspeksi, 0).')';
                    }

                    $sjText = $sjs->isNotEmpty()
                        ? ' | SJ Balik: '.$sjs->map(fn ($s) => "{$s->no_surat_jalan} ({$s->tgl_terbit}, {$s->qty} pcs)")->implode(', ')
                        : '';
                    $cust = $r->cus_code ?: ($r->cus_name ?: '-');
                    $part = $r->partname ?: ($r->partno ?: "Part #{$r->part_id}");

                    return "• **[{$r->tgl_incoming}] {$cust} — {$part}** (SJ Masuk: `{$r->no_surat_jalan}`, Qty: ".$this->idNum($qty, 0)." {$r->tipe_qty}, {$r->jenis_part})\n  Status: {$shipLabel}{$sjText}";
                })->implode("\n");
                $reply .= "\n**Rincian Terbaru (maks. 8 item):**\n{$detail}";
            }

            $speech = "Status part return customer periode {$periodLabel}: tercatat {$totalCases} item dengan total ".$this->idNum($totalQtyIn, 0)." pieces. "
                ."{$sentAllCount} item sudah dikirim kembali semua, {$partialCount} item dikirim sebagian, dan {$unsentCount} item belum dikirim dengan sisa ".$this->idNum($totalQtyRemain, 0)." pieces.";

            return $this->pack(
                'part_return_status',
                $reply,
                $speech,
                ['do_cus_replatting', 'sj_replating_customer', 'inspeksi_return'],
                [
                    ['label' => 'Total Return', 'value' => "{$totalCases} item"],
                    ['label' => 'Sudah Kirim Semua', 'value' => "{$sentAllCount} item"],
                    ['label' => 'Belum / Sebagian', 'value' => ($unsentCount + $partialCount).' item'],
                ],
                ['Part return yang belum dikirim bulan ini', 'Part return yang sudah dikirim kembali', 'Bagaimana stok finish good?'],
                $line,
                $monthName
            );
        } catch (Throwable) {
            return $this->pack(
                'part_return_status',
                'Data part return customer di `project_epindo` sedang tidak dapat diakses.',
                'Maaf, data part return customer sedang tidak dapat diakses dari server.',
                ['do_cus_replatting'],
                [],
                ['Bagaimana material customer di PZ6?'],
                $line,
                $monthName
            );
        }
    }

    private function handleEmployeeProfile(string $question, string $qLower, string $firstName, string $line, string $monthName, EpiLearningService $learning): array
    {
        // Batasi pertanyaan data pribadi sensitif (tanggal lahir, NPWP, No Rekening, No KTP, No KK)
        if (preg_match('/(tanggal\s*lahir|tgl\s*lahir|lahir\s*kapan|ulang\s*tahun|\bultah\b|\bumur\b|\busia\b|\bbirthday\b|\bdob\b|\bttl\b|\bnpwp\b|no\.?\s*rek(?:ening)?|nomor\s*rekening|\brekening\b|no\.?\s*ktp|nomor\s*ktp|\bktp\b|no\.?\s*kk|nomor\s*kk|kartu\s*keluarga)/u', $qLower)) {
            $reply = "Maaf {$firstName}, akses informasi **data pribadi sensitif (Tanggal Lahir, NPWP, No Rekening, No KTP, dan No KK)** karyawan dibatasi oleh kebijakan privasi EPINDO.\n\n"
                ."Saya tetap bisa membantu atribut karyawan lainnya dari memori EPI: **NIK, Jabatan, Divisi, Line, Status Kerja, Masa Kontrak, Pendidikan/Jurusan, Sisa Cuti, No HP, Alamat, atau BPJS**.";
            $speech = "Maaf {$firstName}, informasi tanggal lahir, N P W P, nomor rekening, K T P, dan K K karyawan dibatasi demi privasi data. Saya bisa membantu info lainnya seperti N I K, jabatan, divisi, line, sisa cuti, atau masa kontrak.";

            return $this->pack(
                'employee_profile_restricted',
                $reply,
                $speech,
                ['epi-employee-memory'],
                [['label' => 'Kebijakan Privasi', 'value' => 'Data Sensitif Dibatasi']],
                ['Cek jabatan dan sisa cuti Deni Aripiandi', 'Siapa supervisor line PBR?'],
                $line,
                $monthName
            );
        }

        if (preg_match('/(sinkron|update|refresh).*karyawan/u', $qLower)) {
            $sync = $learning->syncEmployeesFromMaster(true);
            $reply = "**Sinkronisasi Memori Karyawan Selesai**\n"
                ."• Total karyawan di memori EPI: **{$sync['total']}**\n"
                ."• Baru ditambahkan: **{$sync['inserted']}** · Diperbarui: **{$sync['updated']}** · Tidak berubah: **{$sync['unchanged']}**\n"
                ."• Atribut sensitif (`tgl_lahir`, `npwp`, `no_rek`, `no_ktp`, `no_kk`) dikecualikan secara otomatis.";
            $speech = "Sinkronisasi data karyawan ke memori Epi selesai. Total {$sync['total']} karyawan, {$sync['inserted']} baru, {$sync['updated']} diperbarui.";

            return $this->pack('employee_profile', $reply, $speech, ['karyawan_all', 'epi-employee-memory'], [['label' => 'Total Karyawan', 'value' => (string) $sync['total']]], ['Cek info karyawan Deni Aripiandi'], $line, $monthName);
        }

        $matches = $learning->searchEmployeesInMemory($question);
        if ($matches === []) {
            return $this->pack(
                'employee_profile',
                "Maaf {$firstName}, saya belum menemukan nama atau NIK karyawan yang dimaksud di memori EPI (`karyawan_all`). Coba sebutkan nama lengkap atau NIK karyawan.",
                "Maaf {$firstName}, nama atau N I K karyawan tersebut belum ditemukan di memori Epi.",
                ['epi-employee-memory'],
                [],
                ['Cek data karyawan Kasmin Gurning', 'Update data karyawan'],
                $line,
                $monthName
            );
        }

        $emp = $matches[0];
        $val = fn (string $k) => ($emp[$k] ?? '') !== '' && $emp[$k] !== null ? (string) $emp[$k] : '-';

        $reply = "**Profil Karyawan (Memori EPI) — {$emp['nama']}**\n"
            ."• **NIK:** {$val('nik')} | **Status:** {$val('status')}\n"
            ."• **Jabatan / Posisi:** {$val('jabatan')}".($val('posisi') !== '-' ? " ({$val('posisi')})" : '')."\n"
            ."• **Divisi / Sub-Dept / Line:** {$val('divisi')} / {$val('sub_departemen')} / {$val('lane')}\n"
            ."• **Bergabung / Kontrak:** Masuk {$val('waktu_bergabung')} | Kontrak {$val('tgl_mulai_kontrak')} s/d {$val('tgl_berakhir_kontrak')}\n"
            ."• **Pendidikan & Jurusan:** {$val('pendidikan')} — {$val('jurusan')}\n"
            ."• **Pernikahan & Anak:** {$val('status_pernikahan')} (Anak: {$val('jumlah_anak')})\n"
            ."• **Cuti:** Total {$val('cuti_total')} | Terpakai {$val('cuti_terpakai')} | **Sisa {$val('cuti_sisa')}** (Biasa: {$val('cuti_biasa')}, Bersama: {$val('cuti_bersama')}, Khusus: {$val('cuti_khusus')})\n"
            ."• **No HP:** {$val('no_hp')}\n"
            ."• **Alamat KTP:** {$val('alamat_ktp')}\n"
            ."• **Alamat Domisili:** {$val('alamat_domisili')}\n"
            ."• **BPJS Kesehatan / Ketenagakerjaan:** {$val('no_bpjs_kesehatan')} / {$val('no_bpjs')}";

        if (count($matches) > 1) {
            $others = collect(array_slice($matches, 1))->map(fn ($m) => "{$m['nama']} (NIK {$m['nik']})")->implode(', ');
            $reply .= "\n\n_Kandidat lain yang mirip: {$others}_";
        }

        $speech = "{$emp['nama']}, N I K {$val('nik')}, jabatan {$val('jabatan')} di divisi {$val('divisi')} {$val('lane')}, status {$val('status')}. Pendidikan {$val('pendidikan')} {$val('jurusan')}, sisa cuti {$val('cuti_sisa')} hari.";

        return $this->pack(
            'employee_profile',
            $reply,
            $speech,
            ['karyawan_all', 'epi-employee-memory'],
            [
                ['label' => 'NIK', 'value' => $val('nik')],
                ['label' => 'Jabatan', 'value' => $val('jabatan')],
                ['label' => 'Sisa Cuti', 'value' => $val('cuti_sisa').' hr'],
            ],
            ["Berapa sisa cuti {$emp['nama']}?", "Update data karyawan"],
            $line,
            $monthName
        );
    }

    private function handleExternalKnowledge(string $question, string $firstName, string $line, string $monthName, ?User $user = null, ?EpiLearningService $learning = null): array
    {
        $learning ??= $this->learning ?? app(EpiLearningService::class);

        $learned = $learning->findKnowledge($question);
        if ($learned !== null) {
            $reply = "**Dari Catatan Belajar EPI ({$learned->trigger_phrase}):**\n{$learned->answer_text}";
            $speech = $learned->speech_text ?: (string) $learned->answer_text;

            return $this->pack(
                'learned_knowledge',
                $reply,
                $speech,
                ['epi-learning'],
                [['label' => 'Sumber', 'value' => 'Memori Belajar EPI']],
                ['Bagaimana OEE semua line bulan ini?', 'Cek masalah kualitas QCPC di PZ6'],
                $line,
                $monthName
            );
        }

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
            $learning->teachKnowledge($wiki['title'], $wiki['extract'], $user);

            return $this->pack(
                'external_knowledge',
                "**{$wiki['title']}**\n{$wiki['extract']}\n\n_Sumber: Wikipedia ({$wiki['lang']}) • Disimpan ke memori EPI_",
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
        if (preg_match('/^(baca|ucap|lafalkan|pelafalan)\s+.+\s+(sebagai|adalah|jadi|menjadi|=)\s+/iu', $q)) {
            return 'teach_pronunciation';
        }
        if (preg_match('/^(ingatlah|ingat bahwa|ingat:|catat bahwa|catat:|pelajari bahwa|pelajari:|pelajari|ajari epi:|ajari)\b/iu', $q)) {
            return 'teach_knowledge';
        }
        if (preg_match('/\b(halo|hai|hello|hi|pagi|siang|sore|malam|siapa kamu|kenalan|bantuan|help)\b/u', $q) && mb_strlen($q) < 40) {
            return 'greeting';
        }
        if (preg_match('/(apa\s+saja.*bisa|bisa\s+apa\s+saja|bisa\s+(kamu\s+)?(jawab|bantu|cek|lakukan)|fitur\s+(apa|epi)|kemampuan\s+epi|menu\s+apa\s+saja|tanya\s+apa\s+saja)/u', $q)) {
            return 'greeting';
        }
        if (preg_match('/(hasil\s+produksi|laporan\s+produksi|output\s+produksi|rangkuman\s+produksi|produksi\s+(hari\s+ini|kemarin|tadi|bulan\s+ini|tanggal|tgl)|loading\s+(hari\s+ini|kemarin|tanggal|tgl))/u', $q)) {
            return 'daily_production';
        }
        // Cek pertanyaan finansial/Rupiah lebih dulu agar guard RBAC selalu berjalan.
        if (preg_match('/(\bharga\b|\bsales\b|penjualan|omzet|omset|\bbiaya\b|\bcost\b|cost\s*down|\bcbd\b|\bbudget\b|anggaran|invoice|tagihan|rupiah|\brp\b|\btarif\b|margin|profit|laba|rugi|pendapatan|revenue)/u', $q)) {
            return 'financial_sales';
        }
        if (preg_match('/(\bsolar\b|\bcng\b|\blistrik\b|\bkwh\b|pemakaian air|utility)/u', $q)) {
            return 'utility_energy';
        }
        if (preg_match('/(\bmtbf\b|\bmttr\b|machine performance|mesin.*rusak|sering rusak)/u', $q)) {
            return 'machine_performance';
        }
        if (preg_match('/(luas\s*(permukaan|dm|area)?|\bdm2\b|\bdm²\b|desimeter\s*persegi|warna\s*chromate|chromate\s*(yellow|black|blue|clear)|yellow\s*iron|black\s*iron|\bno\s*chrome\b|\bnimuden\b)/u', $q)
            && ! preg_match('/(\bqcpc\b|chemical|kimia|\bph\b|titrasi|\bng\b|cacat|reject|\boos\b)/u', $q)) {
            return 'surface_area_dm2';
        }
        if (preg_match('/(chemical|kimia|obat|larutan|degres|degreas|pickl|anodic|cathodic|activat|sealing|sealer|passivat)/u', $q)
            && ! preg_match('/(kepatuhan|\boos\b|\bng\b|cacat|reject|persentase)/u', $q)) {
            return 'chemical_by_process';
        }
        if (preg_match('/(tanggal\s*lahir|tgl\s*lahir|ulang\s*tahun|\bultah\b|lahir\s*kapan|\bbirthday\b|\bdob\b|sisa\s*cuti|\bcuti\b|\bnik\b|no\s*hp|nomor\s*hp|domisili|alamat\s*ktp|bpjs|\bnpwp\b|no\s*rek|rekening|pendidikan|jurusan|status\s*pernikahan|jumlah\s*anak|mulai\s*kontrak|akhir\s*kontrak|habis\s*kontrak|data\s*karyawan|profil\s*karyawan|sinkron.*karyawan|update.*karyawan)/u', $q)) {
            return 'employee_profile';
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
        if (preg_match('/(part\s*return|\bretur\b|\breturn\b|replat|replating|dikirim\s*lagi|kirim\s*balik|kembali\s*ke\s*customer)/u', $q)) {
            return 'part_return_status';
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
