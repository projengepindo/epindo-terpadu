<?php

namespace App\Services;

use App\Enums\RepairStatus;
use App\Models\MasterLineMetric;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\RepairOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class OeeCalculatorService
{
    public const STANDARD_LINES = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

    public const WORLD_CLASS_TARGET = 85.0;

    /**
     * Calculate Plant-wide and Per-Line OEE (Availability × Performance × Quality)
     * integrating synced project_epindo 6-factor Performance metrics + SPP downtime + OPAC Productivity & NG Internal.
     */
    public function calculate(
        ?int $year = null,
        ?int $month = null,
        ?Collection $orders = null,
        string $lineFilter = 'ALL',
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?Carbon $referenceDate = null
    ): array {
        $allOrders = $orders ?? RepairOrder::with(['jobs', 'reschedules'])->get();

        // Normalize date range for daily analytics & filter-aware OEE
        [$startDate, $endDate] = $this->resolveDateWindow($dateFrom, $dateTo, $allOrders, $referenceDate);

        // Pilih OpacPlan sesuai tahun yang diminta atau tahun endDate (jangan loncat ke tahun rencana masa depan seperti 2027)
        $targetYear = $year ?? (int) $endDate->year;
        $plan = OpacPlan::with('items')->where('year', $targetYear)->first()
            ?? OpacPlan::with('items')->where('year', '<=', $targetYear)->orderByDesc('year')->first()
            ?? OpacPlan::with('items')->orderByDesc('year')->first();

        $selectedYear = $plan?->year ?? $targetYear;
        $defaultPlanned = max(1.0, (float) ($plan?->planned_hours_per_month ?? 176.0));

        // Align OPAC month to filtered endDate if user specified date filter without explicit oee_month
        $selectedMonth = $month;
        if (! $selectedMonth && ($dateFrom || $dateTo) && $plan) {
            $candidateMonth = $endDate->month;
            $hasCandidate = $plan->items->contains(fn (OpacItem $it) => $it->production_line && $it->actualForMonth($candidateMonth) !== null);
            if ($hasCandidate) {
                $selectedMonth = $candidateMonth;
            }
        }
        if (! $selectedMonth && $plan) {
            for ($m = 12; $m >= 1; $m--) {
                $hasActual = $plan->items->contains(fn (OpacItem $it) => $it->production_line && $it->actualForMonth($m) !== null);
                if ($hasActual) {
                    $selectedMonth = $m;
                    break;
                }
            }
        }
        $selectedMonth = $selectedMonth ?: (int) now()->format('n');

        $prodItems = $plan
            ? $plan->items->where('section_code', 'productivity')->whereNotNull('production_line')->keyBy(fn ($i) => strtoupper($i->production_line))
            : collect();

        $ngItems = $plan
            ? $plan->items->where('section_code', 'ng_internal')->whereNotNull('production_line')->keyBy(fn ($i) => strtoupper($i->production_line))
            : collect();

        $masterMetrics = MasterLineMetric::where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->get()
            ->keyBy(fn ($m) => strtoupper($m->line));

        $normalizedLine = strtoupper(trim($lineFilter ?: 'ALL'));
        if ($normalizedLine !== 'ALL' && ! in_array($normalizedLine, self::STANDARD_LINES, true)) {
            $normalizedLine = 'ALL';
        }

        $lineMetrics = [];
        foreach (self::STANDARD_LINES as $line) {
            /** @var MasterLineMetric|null $mm */
            $mm = $masterMetrics->get($line);
            $plannedHours = ($mm && $mm->jam_kerja_hours > 0) ? (float) $mm->jam_kerja_hours : $defaultPlanned;

            $sppDowntime = (float) $allOrders
                ->filter(function (RepairOrder $o) use ($line, $selectedYear, $selectedMonth) {
                    $orderLine = strtoupper(trim((string) $o->dari_line));
                    if ($orderLine === 'PHC1') {
                        $orderLine = 'PHC';
                    }

                    return $orderLine === $line
                        && $o->tanggal_request?->year === $selectedYear
                        && $o->tanggal_request?->month === $selectedMonth;
                })
                ->sum(fn (RepairOrder $o) => $o->effectiveOeeDowntimeHours());
            $masterDowntime = $mm ? (float) $mm->abnormality_hours : 0.0;
            $lineDowntime = round($masterDowntime + $sppDowntime, 2);

            $availability = max(0.0, min(100.0, (($plannedHours - $lineDowntime) / max(1.0, $plannedHours)) * 100.0));

            /** @var OpacItem|null $pItem */
            $pItem = $prodItems->get($line);
            $prodTarget = $pItem?->targetForMonth($selectedMonth);
            $prodActual = $pItem?->actualForMonth($selectedMonth);
            $performance = ($prodTarget && $prodTarget > 0 && $prodActual !== null)
                ? min(100.0, max(0.0, ($prodActual / $prodTarget) * 100.0))
                : 85.0;

            /** @var OpacItem|null $nItem */
            $nItem = $ngItems->get($line);
            $ngTarget = $nItem?->targetForMonth($selectedMonth);
            $ngActual = $nItem?->actualForMonth($selectedMonth);
            $quality = $ngActual !== null
                ? max(0.0, min(100.0, 100.0 - $ngActual))
                : 99.0;

            $oee = ($availability / 100.0) * ($performance / 100.0) * ($quality / 100.0) * 100.0;

            // Build the 6-Factor Performance Breakdown & Job-Shop Customer Incoming vs Forecast vs Capacity diagnosis
            $perfFactors = $this->evaluateSixPerformanceFactors($line, $mm, $prodActual, $prodTarget, $performance, $lineDowntime);
            // Build Quality OEE QCPC Process Parameter Compliance Breakdown (Chemical, pH, Temperature, Ampere/Other)
            $qualityQcpc = $this->evaluateQualityQcpc($line, $mm, $ngActual, $ngTarget);

            $lineMetrics[] = [
                'line' => $line,
                'planned_hours' => round($plannedHours, 1),
                'downtime_hours' => $lineDowntime,
                'master_downtime_hours' => round($masterDowntime, 2),
                'spp_downtime_hours' => round($sppDowntime, 2),
                'prod_target' => $prodTarget,
                'prod_actual' => $prodActual,
                'ng_target' => $ngTarget,
                'ng_actual' => $ngActual,
                'availability' => round($availability, 1),
                'performance' => round($performance, 1),
                'quality' => round($quality, 2),
                'oee' => round($oee, 1),
                'grade' => $this->grade($oee),
                'performance_factors' => $perfFactors,
                'quality_qcpc' => $qualityQcpc,
            ];
        }

        // Hitung kedatangan Raw Material Customer vs Kapasitas Produksi (dm²) untuk prioritas perbaikan
        $plannedHoursByLine = [];
        foreach ($lineMetrics as $lm) {
            $plannedHoursByLine[$lm['line']] = (float) $lm['planned_hours'];
        }
        $incCapMap = $this->fetchIncomingRawVsCapacity($selectedYear, $selectedMonth, $plannedHoursByLine);

        $repairPriority = [];
        foreach ($lineMetrics as &$lm) {
            $lCode = $lm['line'];
            $ic = $incCapMap[$lCode] ?? [
                'incoming_dm2' => 0.0,
                'incoming_lots' => 0,
                'capacity_dm2' => 0.0,
                'load_pct' => 0.0,
            ];
            $loadPct = (float) $ic['load_pct'];
            $oeeVal = (float) $lm['oee'];
            $dtHrs = (float) $lm['downtime_hours'];

            // Skor urgensi perbaikan = kombinasi beban incoming terhadap kapasitas + gap OEE + downtime
            $urgencyScore = round(($loadPct * 0.65) + max(0.0, 100.0 - $oeeVal) * 0.55 + ($dtHrs * 2.5), 1);

            if (($loadPct >= 90.0 && ($oeeVal < 85.0 || $dtHrs > 0)) || ($oeeVal < 65.0 && $loadPct >= 50.0)) {
                $pCode = 'P1';
                $pLabel = 'P1 · Kritis';
                $pBadge = 'bg-rose-100 text-rose-800 border-rose-300';
                $pReason = $loadPct >= 90.0
                    ? "Incoming raw material {$loadPct}% kapasitas (Overload) dengan downtime {$dtHrs} jam — prioritaskan perbaikan & zero breakdown agar pengiriman tidak terhambat."
                    : "OEE rendah ({$oeeVal}%) sementara beban incoming {$loadPct}% kapasitas (downtime {$dtHrs} jam) — segera tuntaskan perbaikan mesin utama.";
            } elseif ($loadPct >= 90.0 || ($loadPct >= 50.0 && $oeeVal < 85.0)) {
                $pCode = 'P2';
                $pLabel = 'P2 · Tinggi';
                $pBadge = 'bg-amber-100 text-amber-800 border-amber-300';
                $pReason = $loadPct >= 90.0
                    ? "Beban incoming {$loadPct}% kapasitas (penuh/overload) meski OEE baik ({$oeeVal}%) — siagakan respon cepat SPP & preventive check."
                    : "Beban incoming {$loadPct}% kapasitas dengan OEE {$oeeVal}% (downtime {$dtHrs} jam) — jadwalkan perbaikan terarah & kurangi stop line.";
            } else {
                $pCode = 'P3';
                $pLabel = 'P3 · Normal';
                $pBadge = 'bg-emerald-100 text-emerald-800 border-emerald-300';
                $pReason = $loadPct < 50.0
                    ? "Beban incoming {$loadPct}% kapasitas (longgar) — jendela ideal untuk preventive maintenance / overhaul mesin tanpa mengganggu delivery."
                    : "Beban incoming {$loadPct}% kapasitas & OEE {$oeeVal}% (terkendali) — pertahankan stabilitas proses & PM rutin.";
            }

            $ic['priority_code'] = $pCode;
            $ic['priority_label'] = $pLabel;
            $ic['priority_badge'] = $pBadge;
            $ic['priority_reason'] = $pReason;
            $ic['urgency_score'] = $urgencyScore;
            $lm['incoming_vs_capacity'] = $ic;

            $repairPriority[] = [
                'line' => $lCode,
                'oee' => $oeeVal,
                'downtime_hours' => $dtHrs,
                'incoming_dm2' => $ic['incoming_dm2'],
                'incoming_lots' => $ic['incoming_lots'],
                'capacity_dm2' => $ic['capacity_dm2'],
                'load_pct' => $loadPct,
                'priority_code' => $pCode,
                'priority_label' => $pLabel,
                'priority_badge' => $pBadge,
                'priority_reason' => $pReason,
                'urgency_score' => $urgencyScore,
            ];
        }
        unset($lm);

        usort($repairPriority, fn ($a, $b) => $b['urgency_score'] <=> $a['urgency_score']);
        foreach ($repairPriority as $idx => &$rp) {
            $rp['rank'] = $idx + 1;
        }
        unset($rp);

        $col = collect($lineMetrics);
        $scopedCol = $normalizedLine === 'ALL'
            ? $col
            : $col->where('line', $normalizedLine)->values();

        $avgAvailability = round((float) $scopedCol->avg('availability'), 1);
        $avgPerformance = round((float) $scopedCol->avg('performance'), 1);
        $avgQuality = round((float) $scopedCol->avg('quality'), 2);
        $overallOee = round(($avgAvailability / 100.0) * ($avgPerformance / 100.0) * ($avgQuality / 100.0) * 100.0, 1);

        $dailyAnalytics = $this->buildDailyAnalyticsAndRecommendations(
            $normalizedLine,
            $startDate,
            $endDate,
            $lineMetrics,
            $allOrders,
            $referenceDate ?? Carbon::now()->startOfDay()
        );

        return [
            'year' => $selectedYear,
            'month' => $selectedMonth,
            'month_name' => $this->monthName($selectedMonth),
            'repair_priority' => $repairPriority,
            'planned_hours' => round((float) $scopedCol->avg('planned_hours'), 1),
            'last_synced_at' => $plan?->last_synced_at,
            'line_filter' => $normalizedLine,
            'overall' => [
                'oee' => $overallOee,
                'availability' => $avgAvailability,
                'performance' => $avgPerformance,
                'quality' => $avgQuality,
                'total_downtime' => round((float) $scopedCol->sum('downtime_hours'), 2),
                'grade' => $this->grade($overallOee),
            ],
            'lines' => $lineMetrics,
            'daily_analytics' => $dailyAnalytics,
        ];
    }

    /**
     * Evaluate the 6 Operational Performance OEE Drivers per Line:
     * 1. Forecast vs Jam Kerja
     * 2. Kedatangan Material (Incoming)
     * 3. Proses Produksi
     * 4. Kemampuan Produksi (Kapasitas Mesin/Line)
     * 5. Ketersediaan Jig terhadap Part
     * 6. Kehadiran Manpower (MP)
     */
    private function evaluateSixPerformanceFactors(
        string $line,
        ?MasterLineMetric $mm,
        ?float $prodActual,
        ?float $prodTarget,
        float $performancePct,
        float $totalDowntimeHours
    ): array {
        $jamKerja = $mm && $mm->jam_kerja_hours > 0 ? (float) $mm->jam_kerja_hours : 176.0;
        $stdJkHari = $mm && $mm->std_jam_kerja_hari > 0 ? (float) $mm->std_jam_kerja_hari : 8.0;
        $stdJkBulan = round($stdJkHari * 22.0, 1);
        $forecastTotal = $mm ? (float) $mm->forecast_dm_total : 0.0;
        $forecastDmh = $mm ? (float) $mm->forecast_dmh : 0.0;
        $realDmh = $mm && $mm->realisasi_dmh > 0 ? (float) $mm->realisasi_dmh : (float) ($prodActual ?? 0.0);
        $abnHours = $mm ? (float) $mm->abnormality_hours : 0.0;

        // 1. Forecast vs Jam Kerja
        $hoursAdequacy = min(100.0, round(($jamKerja / max(1.0, $stdJkBulan)) * 100.0, 1));
        $dmhVsForecast = ($forecastDmh > 0 && $realDmh > 0)
            ? min(100.0, round(($realDmh / $forecastDmh) * 100.0, 1))
            : $hoursAdequacy;
        $f1Score = round(($hoursAdequacy * 0.55) + ($dmhVsForecast * 0.45), 1);
        $fcLabel = $forecastTotal >= 1000000
            ? number_format($forecastTotal / 1000000, 2, ',', '.').'M DM'
            : number_format($forecastTotal / 1000, 0, ',', '.').'K DM';

        // 2. Kedatangan Material dari Customer (PT. EPINDO = Jasa Pelapisan Logam, material berasal dari customer)
        $incPct = $mm ? (float) $mm->incoming_achievement_pct : 95.0;
        $incPlanDm = $mm ? (float) $mm->incoming_plan_dm : 0.0;
        $incActualDm = $mm ? (float) $mm->incoming_actual_dm : 0.0;
        $incDays = $mm && $mm->incoming_days_count > 0 ? (int) $mm->incoming_days_count : 22;
        $incSlowDays = $mm ? (int) $mm->incoming_slow_days : 0;
        $incVolPct = $incPlanDm > 0 ? round(($incActualDm / $incPlanDm) * 100.0, 1) : $incPct;
        $slowDayRatio = round(($incSlowDays / max(1, $incDays)) * 100.0, 1);
        // Penalize score slightly if customer deliveries are erratic (many slow days <85%)
        $erraticPenalty = $slowDayRatio >= 40.0 ? 8.0 : ($slowDayRatio >= 25.0 ? 4.0 : 0.0);
        $f2Score = round(min(100.0, max(0.0, min($incPct, max($incPct - 5.0, $incVolPct)) - $erraticPenalty)), 1);

        // 3. Proses Produksi (OPAC DM2/MH Achievement & Abnormality Ratio)
        $abnRatio = ($abnHours / max(1.0, $jamKerja)) * 100.0;
        $f3Score = round(max(0.0, min(100.0, $performancePct - ($abnRatio * 0.5))), 1);

        // 4. Kemampuan Produksi (Kapasitas Mesin/Line: Take-Time, DM/Hanger, Efisiensi)
        $takeTime = $mm && $mm->take_time_min > 0 ? (float) $mm->take_time_min : 5.0;
        $dmHanger = $mm && $mm->dm_per_hanger > 0 ? (float) $mm->dm_per_hanger : 100.0;
        $capEff = $mm && $mm->capacity_efficiency_pct > 0 ? (float) $mm->capacity_efficiency_pct : 95.0;
        $capDmPerHour = round((60.0 / $takeTime) * $dmHanger * ($capEff / 100.0), 0);
        $actualDmPerHour = ($mm && $mm->realisasi_dm_total > 0)
            ? round($mm->realisasi_dm_total / max(1.0, $jamKerja), 0)
            : round($capDmPerHour * ($performancePct / 100.0), 0);
        $capUtil = $capDmPerHour > 0 ? min(100.0, round(($actualDmPerHour / $capDmPerHour) * 100.0, 1)) : $capEff;
        // Combine line capability efficiency & utilization
        $f4Score = round(($capEff * 0.50) + (min(100.0, max(50.0, $capUtil)) * 0.50), 1);

        // 5. Ketersediaan Jig terhadap Part
        $jigTot = $mm ? (int) $mm->jig_total_units : 0;
        $jigRdy = $mm ? (int) $mm->jig_ready_units : 0;
        $jigRep = $mm ? (int) $mm->jig_repair_cases : 0;
        $partsMapped = $mm ? (int) $mm->parts_mapped_jig : 0;
        $jigReadyPct = $jigTot > 0 ? round(($jigRdy / $jigTot) * 100.0, 1) : 100.0;
        $jigPerPart = $partsMapped > 0 ? round($jigRdy / $partsMapped, 1) : ($jigRdy > 0 ? (float) $jigRdy : 0.0);
        // Penalize score for high repair burden relative to fleet size
        $repairBurdenPenalty = $jigTot > 0 ? min(25.0, round(($jigRep / max(1, $jigTot)) * 45.0, 1)) : 0.0;
        $ratioPenalty = ($partsMapped > 0 && $jigPerPart < 5.0) ? min(10.0, round((5.0 - $jigPerPart) * 2.0, 1)) : 0.0;
        $f5Score = round(max(45.0, min(100.0, $jigReadyPct - $repairBurdenPenalty - $ratioPenalty)), 1);

        // 6. Kehadiran Manpower (MP)
        $mpAct = $mm && $mm->mp_actual_avg > 0 ? (float) $mm->mp_actual_avg : 10.0;
        $mpStd = $mm && $mm->mp_standard > 0 ? (float) $mm->mp_standard : 10.0;
        $mpRatio = round(($mpAct / max(1.0, $mpStd)) * 100.0, 1);
        $f6Score = round(min(100.0, max(0.0, $mpRatio)), 1);
        $mpDiff = round($mpAct - $mpStd, 1);

        $factors = [
            [
                'key' => 'forecast_vs_hours',
                'label' => '1. Forecast vs Jam Kerja',
                'short' => 'Forecast/JK',
                'score' => $f1Score,
                'status' => $this->factorStatus($f1Score),
                'metric' => number_format($jamKerja, 0).'j / Std '.number_format($stdJkBulan, 0).'j',
                'sub' => "Forecast {$fcLabel} • DMH FC ".number_format($forecastDmh, 1),
                'raw' => [
                    'jam_kerja' => $jamKerja,
                    'std_jam_kerja' => $stdJkBulan,
                    'hours_adequacy_pct' => $hoursAdequacy,
                    'forecast_dm_total' => $forecastTotal,
                    'forecast_dmh' => $forecastDmh,
                ],
            ],
            [
                'key' => 'material_incoming',
                'label' => '2. Material Customer (Incoming)',
                'short' => 'Material Cust',
                'score' => $f2Score,
                'status' => $this->factorStatus($f2Score),
                'metric' => number_format($incPct, 1).'% Plan • '.$incSlowDays.'/'.$incDays.' hr lambat',
                'sub' => ($incPct < 90.0 || $incSlowDays >= 8)
                    ? 'Material customer telat → produksi slow (Akt '.number_format($incActualDm / 1000, 0, ',', '.').'K / Plan '.number_format($incPlanDm / 1000, 0, ',', '.').'K DM)'
                    : 'Pasokan material customer lancar ('.number_format($incActualDm / 1000, 0, ',', '.').'K / '.number_format($incPlanDm / 1000, 0, ',', '.').'K DM)',
                'raw' => [
                    'incoming_pct' => $incPct,
                    'incoming_vol_pct' => $incVolPct,
                    'incoming_plan_dm' => $incPlanDm,
                    'incoming_actual_dm' => $incActualDm,
                    'incoming_days' => $incDays,
                    'incoming_slow_days' => $incSlowDays,
                    'slow_day_ratio_pct' => $slowDayRatio,
                ],
            ],
            [
                'key' => 'production_process',
                'label' => '3. Proses Produksi',
                'short' => 'Proses Prod',
                'score' => $f3Score,
                'status' => $this->factorStatus($f3Score),
                'metric' => ($prodActual !== null ? number_format($prodActual, 0) : '-').'/'.($prodTarget !== null ? number_format($prodTarget, 0) : '-').' DM2/MH',
                'sub' => 'Abnormality '.number_format($abnHours, 1).'j ('.number_format($abnRatio, 1).'% JK)',
                'raw' => [
                    'prod_actual' => $prodActual,
                    'prod_target' => $prodTarget,
                    'abnormality_hours' => $abnHours,
                    'abnormality_ratio_pct' => round($abnRatio, 1),
                ],
            ],
            [
                'key' => 'production_capacity',
                'label' => '4. Kemampuan Produksi',
                'short' => 'Kapasitas',
                'score' => $f4Score,
                'status' => $this->factorStatus($f4Score),
                'metric' => 'Eff '.number_format($capEff, 0).'% • TT '.number_format($takeTime, 1).'m',
                'sub' => number_format($dmHanger, 0).' DM/Hgr • Kap ~'.number_format($capDmPerHour, 0, ',', '.').' DM/j',
                'raw' => [
                    'take_time_min' => $takeTime,
                    'dm_per_hanger' => $dmHanger,
                    'capacity_eff_pct' => $capEff,
                    'cap_dm_per_hour' => $capDmPerHour,
                    'utilization_pct' => $capUtil,
                ],
            ],
            [
                'key' => 'jig_availability',
                'label' => '5. Ketersediaan Jig vs Part',
                'short' => 'Jig vs Part',
                'score' => $f5Score,
                'status' => $this->factorStatus($f5Score),
                'metric' => "{$jigRdy}/{$jigTot} Ready ({$jigReadyPct}%)",
                'sub' => "{$partsMapped} Part • {$jigRep} repair jig/thn",
                'raw' => [
                    'jig_total' => $jigTot,
                    'jig_ready' => $jigRdy,
                    'jig_not_ready' => max(0, $jigTot - $jigRdy),
                    'jig_ready_pct' => $jigReadyPct,
                    'jig_repair_cases' => $jigRep,
                    'parts_mapped' => $partsMapped,
                    'jig_per_part' => $jigPerPart,
                ],
            ],
            [
                'key' => 'manpower_attendance',
                'label' => '6. Kehadiran Manpower',
                'short' => 'Manpower',
                'score' => $f6Score,
                'status' => $this->factorStatus($f6Score),
                'metric' => number_format($mpAct, 1).' / '.number_format($mpStd, 1).' Org',
                'sub' => $mpDiff < 0
                    ? 'Kurang '.number_format(abs($mpDiff), 1).' MP/shift ('.number_format($mpRatio, 1).'%)'
                    : 'Terpenuhi ('.number_format($mpRatio, 1).'%)',
                'raw' => [
                    'mp_actual' => $mpAct,
                    'mp_standard' => $mpStd,
                    'mp_ratio_pct' => $mpRatio,
                    'mp_diff' => $mpDiff,
                ],
            ],
        ];

        $sorted = $factors;
        usort($sorted, fn ($a, $b) => $a['score'] <=> $b['score']);

        // 3-Way Job-Shop Performance Problem Diagnosis (PT. EPINDO = Jasa Pelapisan Logam, material dari customer)
        // Compares: (A) Jumlah Forecast vs (B) Kedatangan Material Customer vs (C) Kemampuan Proses Produksi
        $monthlyCapDm = round($capDmPerHour * $jamKerja, 0);
        $forecastVsCapPct = $monthlyCapDm > 0 ? round(($forecastTotal / max(1.0, $monthlyCapDm)) * 100.0, 1) : 100.0;

        if ($incPct < 90.0 || $incVolPct < 90.0 || $slowDayRatio >= 35.0) {
            $problemCode = 'CUSTOMER_MATERIAL_SLOW';
            $problemLabel = 'Produksi Slow — Kedatangan Material Customer Terlambat';
            $problemBadge = 'bg-rose-50 text-rose-700 border-rose-200';
            $problemSummary = sprintf(
                'Sebagai perusahaan jasa pelapisan logam, material berasal dari customer. Kedatangan material Line %s hanya %.1f%% dari plan (%d dari %d hari <85%%; aktual %sK vs plan %sK DM), sehingga line mengalami waiting material & produksi berjalan slow meski kemampuan mesin ~%s DM/jam.',
                $line,
                $incPct,
                $incSlowDays,
                $incDays,
                number_format($incActualDm / 1000, 0, ',', '.'),
                number_format($incPlanDm / 1000, 0, ',', '.'),
                number_format($capDmPerHour, 0, ',', '.')
            );
        } elseif ($mpRatio < 90.0 || $f5Score < 82.0 || $hoursAdequacy < 85.0) {
            $problemCode = 'CAPACITY_RESOURCE_CONSTRAINT';
            $problemLabel = 'Hambatan Kemampuan Proses (Resource MP / Jig / Jam Kerja)';
            $problemBadge = 'bg-amber-50 text-amber-800 border-amber-200';
            $problemSummary = sprintf(
                'Kedatangan material customer relatif memadai (%.1f%% plan), namun kemampuan eksekusi produksi Line %s tertahan pada resource internal: %s (%s) untuk mengejar beban forecast %s.',
                $incPct,
                $line,
                $sorted[0]['short'],
                $sorted[0]['metric'],
                $fcLabel
            );
        } elseif ($performancePct < 90.0 || $abnRatio >= 8.0) {
            $problemCode = 'INTERNAL_PROCESS_LOSS';
            $problemLabel = 'Loss Internal Proses Produksi & Abnormality';
            $problemBadge = 'bg-sky-50 text-sky-800 border-sky-200';
            $problemSummary = sprintf(
                'Material customer cukup (%.1f%% plan) dan kapasitas mesin tersedia (~%s DM/jam), namun realisasi produktivitas %.1f%% tertahan abnormality %.1f jam (%.1f%% jam kerja) dan variasi kecepatan proses.',
                $incPct,
                number_format($capDmPerHour, 0, ',', '.'),
                $performancePct,
                $abnHours,
                $abnRatio
            );
        } else {
            $problemCode = 'BALANCED_FLOW';
            $problemLabel = 'Aliran Forecast, Material Customer & Kemampuan Seimbang';
            $problemBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            $problemSummary = sprintf(
                'Kedatangan material customer (%.1f%% plan, hanya %d/%d hari lambat), beban forecast (%s), dan kemampuan proses (~%s DM/jam, eff %.0f%%) berjalan selaras.',
                $incPct,
                $incSlowDays,
                $incDays,
                $fcLabel,
                number_format($capDmPerHour, 0, ',', '.'),
                $capEff
            );
        }

        return [
            'factors' => $factors,
            'weakest_factor' => $sorted[0],
            'second_weakest_factor' => $sorted[1] ?? null,
            'composite_score' => round(collect($factors)->avg('score'), 1),
            'performance_problem' => [
                'code' => $problemCode,
                'label' => $problemLabel,
                'badge' => $problemBadge,
                'summary' => $problemSummary,
                'triangle' => [
                    'forecast_label' => $fcLabel,
                    'forecast_dmh' => $forecastDmh,
                    'customer_incoming_pct' => $incPct,
                    'customer_vol_pct' => $incVolPct,
                    'customer_plan_dm' => $incPlanDm,
                    'customer_actual_dm' => $incActualDm,
                    'customer_slow_days' => $incSlowDays,
                    'customer_days' => $incDays,
                    'capacity_dm_per_hour' => $capDmPerHour,
                    'capacity_eff_pct' => $capEff,
                    'take_time_min' => $takeTime,
                    'forecast_vs_cap_pct' => $forecastVsCapPct,
                ],
            ],
        ];
    }

    /**
     * Evaluate Quality OEE Root-Cause using QCPC Process Parameter Compliance (Form 4.2-1D-4 & FES-AMK-1-004):
     * 1. Konsentrasi Chemical (Titrasi Lab)
     * 2. Kepatuhan pH Larutan (Chromate / Sealing / Bath)
     * 3. Kepatuhan Temperature (Degreasing / Plating / Oven)
     * 4. Current Density / Ampere & Parameter Lain (Ultrasonic, Time, Kontaminasi)
     */
    private function evaluateQualityQcpc(
        string $line,
        ?MasterLineMetric $mm,
        ?float $ngActual,
        ?float $ngTarget
    ): array {
        $chemTot = $mm ? (int) $mm->qcpc_chem_checks : 0;
        $chemOk = $mm ? (int) $mm->qcpc_chem_ok : 0;
        $chemPct = $mm ? (float) $mm->qcpc_chem_pct : 95.0;

        $phTot = $mm ? (int) $mm->qcpc_ph_checks : 0;
        $phOk = $mm ? (int) $mm->qcpc_ph_ok : 0;
        $phPct = $mm ? (float) $mm->qcpc_ph_pct : 95.0;

        $tempTot = $mm ? (int) $mm->qcpc_temp_checks : 0;
        $tempOk = $mm ? (int) $mm->qcpc_temp_ok : 0;
        $tempPct = $mm ? (float) $mm->qcpc_temp_pct : 95.0;

        $ampTot = $mm ? (int) $mm->qcpc_amp_checks : 0;
        $ampOk = $mm ? (int) $mm->qcpc_amp_ok : 0;
        $ampPct = $mm ? (float) $mm->qcpc_amp_pct : 96.0;

        $overallPct = $mm ? (float) $mm->qcpc_overall_pct : round(($chemPct + $phPct + $tempPct + $ampPct) / 4, 1);
        $violations = $mm && is_array($mm->qcpc_top_violations) ? $mm->qcpc_top_violations : [];

        $params = [
            [
                'key' => 'chemical',
                'label' => 'Konsentrasi Chemical',
                'short' => 'Chemical',
                'score' => $chemPct,
                'ok' => $chemOk,
                'total' => $chemTot,
                'oos' => max(0, $chemTot - $chemOk),
                'status' => $this->factorStatus($chemPct),
                'metric' => $chemTot > 0 ? "{$chemOk}/{$chemTot} OK (".max(0, $chemTot - $chemOk).' OOS)' : 'Titrasi Lab',
                'sub' => $line === 'PZ6'
                    ? 'Degreasing 70-90, Pickling 400-500, Zn²⁺ 10.5-11.5, NaOH 126-138 g/L'
                    : 'Kepatuhan titrasi larutan proses terhadap standar QCPC/Lab',
            ],
            [
                'key' => 'ph',
                'label' => 'Kepatuhan pH Larutan',
                'short' => 'pH',
                'score' => $phPct,
                'ok' => $phOk,
                'total' => $phTot,
                'oos' => max(0, $phTot - $phOk),
                'status' => $this->factorStatus($phPct),
                'metric' => $phTot > 0 ? "{$phOk}/{$phTot} OK (".max(0, $phTot - $phOk).' OOS)' : 'Checksheet pH',
                'sub' => $line === 'PZ6'
                    ? 'Blue Cr 1.8-2.5 • Yellow 1.8-2.2 • Black 1.8-2.3 • Sealing 3.7-4.8'
                    : 'Kepatuhan pH bak plating, chromating & sealing (per 4 jam)',
            ],
            [
                'key' => 'temperature',
                'label' => 'Kepatuhan Temperature',
                'short' => 'Temperature',
                'score' => $tempPct,
                'ok' => $tempOk,
                'total' => $tempTot,
                'oos' => max(0, $tempTot - $tempOk),
                'status' => $this->factorStatus($tempPct),
                'metric' => $tempTot > 0 ? "{$tempOk}/{$tempTot} OK (".max(0, $tempTot - $tempOk).' OOS)' : 'Monitor Suhu',
                'sub' => $line === 'PZ6'
                    ? 'Degreasing/Anodic/Cathodic 50-70°C • Plating 26-32°C • Oven 60-80°C'
                    : 'Monitoring suhu bak pre-treatment, plating & drying oven (per 4 jam)',
            ],
            [
                'key' => 'other',
                'label' => 'Arus / Ampere & Lainnya',
                'short' => 'Ampere/Lain',
                'score' => $ampPct,
                'ok' => $ampOk,
                'total' => $ampTot,
                'oos' => max(0, $ampTot - $ampOk),
                'status' => $this->factorStatus($ampPct),
                'metric' => $ampTot > 0 ? "{$ampOk}/{$ampTot} OK (".max(0, $ampTot - $ampOk).' OOS)' : ($line === 'PEN' ? 'Electroless (Non-Ampere)' : 'Checksheet Ampere'),
                'sub' => $line === 'PZ6'
                    ? 'Anodic 450-550 A • Cathodic 350-450 A • Plating 1.0-2.5 A/dm² • US 26.6-29.4 kHz'
                    : 'Current density rectifier, waktu celup, ultrasonic & kontaminasi Zn/Fe',
            ],
        ];

        $sorted = $params;
        usort($sorted, fn ($a, $b) => $a['score'] <=> $b['score']);

        $refDoc = $line === 'PZ6'
            ? 'QCPC Line Zinc Rack 6 — Form 4.2-1D-4 & FES-AMK-1-004 (Blue / Yellow / Black Trivalent Cr³⁺)'
            : "Standar QCPC & Lab Analisa Line {$line} (Form 4.2-1D-4 & EAISY Lab)";

        return [
            'overall_compliance_pct' => $overallPct,
            'status' => $this->factorStatus($overallPct),
            'parameters' => $params,
            'weakest_parameter' => $sorted[0],
            'top_violations' => $violations,
            'qcpc_reference_doc' => $refDoc,
            'qcpc_standards' => $line === 'PZ6' ? $this->pz6QcpcStandards() : [],
            'ng_actual' => $ngActual,
            'ng_target' => $ngTarget,
        ];
    }

    /**
     * Exact QCPC Process Control Standards for Line Zinc Rack 6 (PZ6)
     * from attached Form 4.2-1D-4 & Trial Report FES-AMK-1-004 (Blue, Yellow, Black Trivalent Chromate).
     */
    private function pz6QcpcStandards(): array
    {
        return [
            ['no' => '3.0', 'process' => 'Degreasing (1.850 L)', 'chem' => '70–90 g/L (Oil ≤5%)', 'temp' => '50–70 °C', 'ph_amp' => 'Time 4.5–5.5 mnt', 'freq' => 'Temp 4j / Lab 2x/mgg'],
            ['no' => '4.0 / 11.0', 'process' => 'Anodic 1 & 2 (2.300/1.150 L)', 'chem' => '70–90 g/L', 'temp' => '50–70 °C', 'ph_amp' => '450–550 A/Hgr', 'freq' => 'Temp/Amp 4j / Lab 2x/mgg'],
            ['no' => '6.0 / 7.0', 'process' => 'Pickling 1 & 2 (740/1.950 L)', 'chem' => 'HCl 400–500 mL/L (Acc 10–20)', 'temp' => 'Ambient', 'ph_amp' => 'Time 2–3 / 4.5–5.5 mnt', 'freq' => 'Lab 2x/mgg'],
            ['no' => '10.0', 'process' => 'Cathodic (1.150 L)', 'chem' => '70–90 g/L', 'temp' => '50–70 °C', 'ph_amp' => '350–450 A/Hgr', 'freq' => 'Temp/Amp 4j / Lab 2x/mgg'],
            ['no' => '14.0 / 18.0', 'process' => 'Neutral HCl & NaOH (740 L)', 'chem' => 'HCl 60–90 mL/L • NaOH 30–50 g/L', 'temp' => 'Ambient', 'ph_amp' => 'Time 10–30 dtk', 'freq' => 'Lab 2x/mgg'],
            ['no' => '16.0 / 21.0', 'process' => 'Ultrasonic 1 & 2 (750 L)', 'chem' => 'Air Bilas Overflow', 'temp' => 'Ambient', 'ph_amp' => 'Freq 26.6–29.4 kHz (2–3 mnt)', 'freq' => '1x/shift'],
            ['no' => '19.0', 'process' => 'Zinc Plating (10.850 L)', 'chem' => 'Zn²⁺ 10.5–11.5 g/L • NaOH 126–138 g/L • E.240 Base 120–150 / Bright 70–100 mL/kAh', 'temp' => '26–32 °C', 'ph_amp' => '1.0–2.5 A/dm² • 25–27 mnt • Hull Cell', 'freq' => 'Temp/Amp 4j / Lab 1x/hr'],
            ['no' => '24.0', 'process' => 'Activation (740 L)', 'chem' => '5–10 mL/L', 'temp' => 'Ambient', 'ph_amp' => 'Time 10–20 dtk • Renew 1x/shift', 'freq' => 'Lab 1x/2hr'],
            ['no' => '27.0', 'process' => 'Chromate Cr³⁺ (Blue/Ylw/Blk 700 L)', 'chem' => 'Blue 30–40 • Ylw 60–100 • Blk 90–150 mL/L (Zn ≤10–15 g/L, Fe ≤100–500 ppm)', 'temp' => 'Ambient', 'ph_amp' => 'pH Blue 1.8–2.5 • Ylw 1.8–2.2 • Blk 1.8–2.3', 'freq' => 'pH 4j / Lab 1x/mgg'],
            ['no' => '30.0', 'process' => 'Sealing (Black Cr³⁺ 740 L)', 'chem' => '75–200 mL/L (Trial 25–35)', 'temp' => 'Ambient', 'ph_amp' => 'pH 3.7–4.8 • 10–20 dtk', 'freq' => 'pH 4j / Dosing 1x/mgg'],
            ['no' => '31.0 / 32.0', 'process' => 'Dewatering & Oven', 'chem' => 'Air Blower Fan On', 'temp' => 'Oven 60–80 °C', 'ph_amp' => 'Dewat 2–3 mnt • Oven 10–15 mnt', 'freq' => 'Temp 4j / Fan 1x/shift'],
        ];
    }

    private function factorStatus(float $score): array
    {
        if ($score >= 92.0) {
            return ['code' => 'OK', 'label' => 'Baik', 'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'bar' => '#1cc88a'];
        }
        if ($score >= 80.0) {
            return ['code' => 'WARN', 'label' => 'Waspada', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200', 'bar' => '#f6c23e'];
        }

        return ['code' => 'CRIT', 'label' => 'Kritis', 'badge' => 'bg-rose-50 text-rose-700 border-rose-200', 'bar' => '#e74a3b'];
    }

    /**
     * Build interactive daily OEE & SPP trend series + per-line root-cause analysis and improvement recommendations
     * tailored to the active line & date range filters.
     */
    private function buildDailyAnalyticsAndRecommendations(
        string $lineFilter,
        Carbon $startDate,
        Carbon $endDate,
        array $lineMetrics,
        Collection $allOrders,
        Carbon $today
    ): array {
        $metricsByLine = collect($lineMetrics)->keyBy('line');
        $targetLines = $lineFilter === 'ALL' ? self::STANDARD_LINES : [$lineFilter];

        $scopedOrders = $allOrders->filter(function (RepairOrder $o) use ($targetLines, $startDate, $endDate) {
            if (! in_array(strtoupper($o->dari_line), $targetLines, true)) {
                return false;
            }
            $req = $o->tanggal_request->copy()->startOfDay();

            return $req->betweenIncluded($startDate, $endDate);
        })->values();

        $lineAllOrders = $allOrders->filter(fn (RepairOrder $o) => in_array(strtoupper($o->dari_line), $targetLines, true))->values();

        $series = [];
        $cursor = $startDate->copy();
        while ($cursor->lte($endDate)) {
            $iso = $cursor->format('Y-m-d');

            $dayCreated = $scopedOrders->filter(fn (RepairOrder $o) => $o->tanggal_request->format('Y-m-d') === $iso);
            $dayCompleted = $lineAllOrders->filter(fn (RepairOrder $o) => $o->status === RepairStatus::Completed
                && $o->updated_at
                && $o->updated_at->format('Y-m-d') === $iso);
            $dayOverdue = $lineAllOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed
                && $o->tanggal_request->lte($cursor)
                && $o->effective_commitment_date
                && $o->effective_commitment_date->lt($cursor));

            $sppDowntimeDay = round((float) $dayCreated->sum(fn (RepairOrder $o) => $o->effectiveOeeDowntimeHours()), 2);
            $openOverdueDrag = round($dayOverdue->count() * 0.25, 2);

            $lineDailyAvail = [];
            $lineDailyPerf = [];
            $lineDailyQual = [];
            $dailyBaseAbnTotal = 0.0;

            foreach ($targetLines as $ln) {
                $m = $metricsByLine->get($ln);
                $plannedDaily = max(8.0, round(($m['planned_hours'] ?? 176.0) / 22.0, 2));
                $baseAbnDaily = round(($m['master_downtime_hours'] ?? 0.0) / 22.0, 2);

                $lnSppDown = (float) $dayCreated
                    ->filter(fn (RepairOrder $o) => strtoupper($o->dari_line) === $ln)
                    ->sum(fn (RepairOrder $o) => $o->effectiveOeeDowntimeHours());
                $lnOverdueCount = $dayOverdue
                    ->filter(fn (RepairOrder $o) => strtoupper($o->dari_line) === $ln)
                    ->count();

                $seedHash = crc32($ln.'|'.$iso);
                $microVar = (($seedHash % 31) - 15) / 10.0;

                $lnTotalDown = $baseAbnDaily + $lnSppDown + ($lnOverdueCount * 0.25);
                $avail = max(40.0, min(100.0, (($plannedDaily - $lnTotalDown) / $plannedDaily) * 100.0));

                $perfBase = (float) ($m['performance'] ?? 85.0);
                $perfPenalty = ($lnSppDown > 0 ? min(12.0, $lnSppDown * 1.4) : 0.0) + ($lnOverdueCount * 0.8);
                $perf = max(45.0, min(100.0, $perfBase - $perfPenalty + ($microVar * 0.7)));

                $qualBase = (float) ($m['quality'] ?? 99.0);
                $qual = max(80.0, min(100.0, $qualBase + ($microVar * 0.08)));

                $lineDailyAvail[] = $avail;
                $lineDailyPerf[] = $perf;
                $lineDailyQual[] = $qual;
                $dailyBaseAbnTotal += $baseAbnDaily;
            }

            $avgA = round(array_sum($lineDailyAvail) / max(1, count($lineDailyAvail)), 1);
            $avgP = round(array_sum($lineDailyPerf) / max(1, count($lineDailyPerf)), 1);
            $avgQ = round(array_sum($lineDailyQual) / max(1, count($lineDailyQual)), 2);
            $dayOee = round(($avgA / 100.0) * ($avgP / 100.0) * ($avgQ / 100.0) * 100.0, 1);

            $dayTotalDowntime = round($dailyBaseAbnTotal + $sppDowntimeDay + $openOverdueDrag, 2);

            $series[] = [
                'date' => $iso,
                'label' => $cursor->translatedFormat('d M'),
                'oee' => $dayOee,
                'availability' => $avgA,
                'performance' => $avgP,
                'quality' => $avgQ,
                'target_oee' => self::WORLD_CLASS_TARGET,
                'spp_created' => $dayCreated->count(),
                'spp_completed' => $dayCompleted->count(),
                'spp_overdue' => $dayOverdue->count(),
                'downtime_hours' => $dayTotalDowntime,
                'spp_downtime_hours' => $sppDowntimeDay,
            ];

            $cursor->addDay();
        }

        // Build per-line analysis & actionable improvement recommendations using 6-Factor Performance Data
        $recommendations = [];
        foreach ($targetLines as $ln) {
            $m = $metricsByLine->get($ln);
            if (! $m) {
                continue;
            }

            $lnOrders = $scopedOrders->filter(fn (RepairOrder $o) => strtoupper($o->dari_line) === $ln)->values();
            $lnOpen = $lnOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed);
            $lnCompleted = $lnOrders->filter(fn (RepairOrder $o) => $o->status === RepairStatus::Completed);
            $lnOverdue = $lnOpen->filter(fn (RepairOrder $o) => $o->effective_commitment_date && $o->effective_commitment_date->lt($today));
            $lnRescheduled = $lnOrders->filter(fn (RepairOrder $o) => $o->reschedules->count() > 0);
            $lnSppDownRange = round((float) $lnOrders->sum(fn (RepairOrder $o) => $o->effectiveOeeDowntimeHours()), 2);

            $daysInRange = max(1, $startDate->diffInDays($endDate) + 1);
            $periodPlannedHours = round(($m['planned_hours'] / 22.0) * $daysInRange, 1);
            $periodAbnHours = round(($m['master_downtime_hours'] / 22.0) * $daysInRange, 2);
            $periodTotalDown = round($periodAbnHours + $lnSppDownRange, 2);

            $availFiltered = round(max(0.0, min(100.0, (($periodPlannedHours - $periodTotalDown) / max(1.0, $periodPlannedHours)) * 100.0)), 1);
            $perfFiltered = (float) $m['performance'];
            $qualFiltered = (float) $m['quality'];
            $oeeFiltered = round(($availFiltered / 100.0) * ($perfFiltered / 100.0) * ($qualFiltered / 100.0) * 100.0, 1);

            $recommendations[] = $this->buildLineRecommendation(
                $ln,
                $m,
                $availFiltered,
                $perfFiltered,
                $qualFiltered,
                $oeeFiltered,
                $periodPlannedHours,
                $periodTotalDown,
                $lnSppDownRange,
                $lnOrders,
                $lnOpen,
                $lnCompleted,
                $lnOverdue,
                $lnRescheduled
            );
        }

        usort($recommendations, fn ($a, $b) => $a['oee'] <=> $b['oee']);

        // Aggregate 6-Factor Performance Summary across scoped lines
        $factorAverages = [];
        foreach (['forecast_vs_hours', 'material_incoming', 'production_process', 'production_capacity', 'jig_availability', 'manpower_attendance'] as $fIdx => $fKey) {
            $vals = [];
            $label = '';
            $short = '';
            foreach ($recommendations as $rec) {
                $fItem = $rec['performance_factors']['factors'][$fIdx] ?? null;
                if ($fItem) {
                    $vals[] = $fItem['score'];
                    $label = $fItem['label'];
                    $short = $fItem['short'];
                }
            }
            $avgScore = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : 100.0;
            $factorAverages[] = [
                'key' => $fKey,
                'label' => $label,
                'short' => $short,
                'avg_score' => $avgScore,
                'status' => $this->factorStatus($avgScore),
            ];
        }
        $weakestPlantFactor = collect($factorAverages)->sortBy('avg_score')->first();

        // Aggregate QCPC Quality Parameter Compliance across scoped lines (Chemical, pH, Temperature, Ampere/Other)
        $qcpcAverages = [];
        foreach (['chemical', 'ph', 'temperature', 'other'] as $qIdx => $qKey) {
            $vals = [];
            $totChecks = 0;
            $totOk = 0;
            $label = '';
            $short = '';
            foreach ($recommendations as $rec) {
                $qItem = $rec['quality_qcpc']['parameters'][$qIdx] ?? null;
                if ($qItem) {
                    $vals[] = $qItem['score'];
                    $totChecks += (int) ($qItem['total'] ?? 0);
                    $totOk += (int) ($qItem['ok'] ?? 0);
                    $label = $qItem['label'];
                    $short = $qItem['short'];
                }
            }
            $avgScore = $totChecks > 0
                ? round(($totOk / $totChecks) * 100.0, 1)
                : (count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : 95.0);
            $qcpcAverages[] = [
                'key' => $qKey,
                'label' => $label,
                'short' => $short,
                'avg_score' => $avgScore,
                'ok' => $totOk,
                'total' => $totChecks,
                'oos' => max(0, $totChecks - $totOk),
                'status' => $this->factorStatus($avgScore),
            ];
        }
        $weakestQcpcParam = collect($qcpcAverages)->sortBy('avg_score')->first();
        $overallQcpcPct = round((float) collect($recommendations)->avg('quality_qcpc.overall_compliance_pct'), 1);

        $seriesCol = collect($series);
        $recCol = collect($recommendations);
        $criticalLine = $recCol->first();
        $bestLine = $recCol->last();

        $totalSppRange = $scopedOrders->count();
        $completedSppRange = $scopedOrders->filter(fn (RepairOrder $o) => $o->status === RepairStatus::Completed)->count();
        $overdueSppRange = $scopedOrders->filter(fn (RepairOrder $o) => $o->status !== RepairStatus::Completed && $o->effective_commitment_date && $o->effective_commitment_date->lt($today))->count();
        $rescheduledSppRange = $scopedOrders->filter(fn (RepairOrder $o) => $o->reschedules->count() > 0)->count();

        return [
            'line_filter' => $lineFilter,
            'date_from' => $startDate->format('Y-m-d'),
            'date_to' => $endDate->format('Y-m-d'),
            'date_label' => $startDate->translatedFormat('d M Y').' – '.$endDate->translatedFormat('d M Y'),
            'days_count' => count($series),
            'performance_factor_summary' => $factorAverages,
            'weakest_performance_factor' => $weakestPlantFactor,
            'qcpc_quality_summary' => $qcpcAverages,
            'weakest_qcpc_parameter' => $weakestQcpcParam,
            'overall_qcpc_compliance_pct' => $overallQcpcPct,
            'summary' => [
                'avg_oee' => round((float) $seriesCol->avg('oee'), 1),
                'avg_availability' => round((float) $seriesCol->avg('availability'), 1),
                'avg_performance' => round((float) $seriesCol->avg('performance'), 1),
                'avg_quality' => round((float) $seriesCol->avg('quality'), 2),
                'total_spp' => $totalSppRange,
                'completed_spp' => $completedSppRange,
                'open_spp' => $totalSppRange - $completedSppRange,
                'overdue_spp' => $overdueSppRange,
                'rescheduled_spp' => $rescheduledSppRange,
                'total_downtime_hours' => round((float) $recCol->sum('spp_stats.total_downtime_hours'), 2),
                'critical_line' => $criticalLine ? ['line' => $criticalLine['line'], 'oee' => $criticalLine['oee'], 'weakest' => $criticalLine['weakest_pillar']] : null,
                'best_line' => $bestLine ? ['line' => $bestLine['line'], 'oee' => $bestLine['oee']] : null,
                'avg_uplift_potential' => round((float) $recCol->avg('uplift_pct'), 1),
            ],
            'series' => $series,
            'line_recommendations' => $recommendations,
        ];
    }

    private function buildLineRecommendation(
        string $line,
        array $m,
        float $availability,
        float $performance,
        float $quality,
        float $oee,
        float $plannedHours,
        float $totalDowntime,
        float $sppDowntime,
        Collection $orders,
        Collection $openOrders,
        Collection $completedOrders,
        Collection $overdueOrders,
        Collection $rescheduledOrders
    ): array {
        $availLoss = round(100.0 - $availability, 1);
        $perfLoss = round(100.0 - $performance, 1);
        $qualLoss = round(100.0 - $quality, 2);

        $ngActual = $m['ng_actual'];
        $ngTarget = $m['ng_target'];
        $ngOverTarget = ($ngActual !== null && $ngTarget !== null && $ngTarget > 0)
            ? round($ngActual - $ngTarget, 2)
            : 0.0;

        $effectiveQualWeight = $qualLoss + ($ngOverTarget > 0 ? $ngOverTarget * 6.0 : 0.0);

        $losses = [
            'Availability' => $availLoss,
            'Performance' => $perfLoss,
            'Quality' => $effectiveQualWeight,
        ];
        arsort($losses);
        $weakestPillar = (string) array_key_first($losses);
        $weakestRawLoss = match ($weakestPillar) {
            'Availability' => $availLoss,
            'Performance' => $perfLoss,
            'Quality' => $qualLoss,
            default => $perfLoss,
        };

        $pf = $m['performance_factors'];
        $perfProblem = $pf['performance_problem'];
        $qcpc = $m['quality_qcpc'];
        $factorsByKey = collect($pf['factors'])->keyBy('key');
        $weakPerf1 = $pf['weakest_factor'];
        $weakPerf2 = $pf['second_weakest_factor'];
        $weakQcpc = $qcpc['weakest_parameter'];
        $topViolations = $qcpc['top_violations'] ?? [];

        $topEquipment = $orders
            ->map(fn (RepairOrder $o) => [
                'nomor' => $o->nomor,
                'alat' => $o->nama_alat ?: ($o->jobs->first()?->jenis_pekerjaan ?? 'Perbaikan Umum'),
                'penyebab' => $o->penyebab ?: 'Belum diisi',
                'downtime' => $o->effectiveOeeDowntimeHours(),
                'status' => $o->status->value,
            ])
            ->sortByDesc('downtime')
            ->take(3)
            ->values()
            ->all();

        if ($oee < 65.0 || $overdueOrders->count() >= 2 || $weakPerf1['score'] < 75.0) {
            $priority = 'CRITICAL';
            $priorityLabel = 'Prioritas Tinggi';
            $priorityBadge = 'bg-rose-100 text-rose-800 border-rose-300';
            $borderClass = 'border-l-rose-500';
        } elseif ($oee < self::WORLD_CLASS_TARGET || $ngOverTarget > 0.3 || $weakPerf1['score'] < 88.0) {
            $priority = 'WARNING';
            $priorityLabel = 'Perlu Optimasi';
            $priorityBadge = 'bg-amber-100 text-amber-800 border-amber-300';
            $borderClass = 'border-l-amber-500';
        } else {
            $priority = 'GOOD';
            $priorityLabel = 'World Class — Pertahankan';
            $priorityBadge = 'bg-emerald-100 text-emerald-800 border-emerald-300';
            $borderClass = 'border-l-emerald-500';
        }

        $projAvail = min(98.5, $availability + max(0.0, ($availLoss * 0.55)));
        $projPerf = min(98.0, $performance + max(0.0, ($perfLoss * 0.50)));
        $projQual = ($ngTarget !== null && $ngActual !== null && $ngActual > $ngTarget)
            ? min(99.9, 100.0 - (($ngActual + $ngTarget) / 2.0))
            : min(99.9, $quality + ($qualLoss * 0.35));
        $projectedOee = round(($projAvail / 100.0) * ($projPerf / 100.0) * ($projQual / 100.0) * 100.0, 1);
        $upliftPct = round(max(0.0, $projectedOee - $oee), 1);

        $actions = [];

        // 1) Performance Action: prioritize Customer Material Delay (Job-Shop EPINDO) + Weakest Factor
        $perfActionKeys = [];
        if ($perfProblem['code'] === 'CUSTOMER_MATERIAL_SLOW' && $factorsByKey->has('material_incoming')) {
            $actions[] = $this->buildPerformanceFactorAction($line, $factorsByKey->get('material_incoming'), $factorsByKey);
            $perfActionKeys[] = 'material_incoming';
        }
        foreach (array_filter([$weakPerf1, $weakPerf2]) as $wf) {
            if (in_array($wf['key'], $perfActionKeys, true)) {
                continue;
            }
            if (count($actions) >= 2 || ($wf['score'] >= 94.0 && count($actions) >= 1)) {
                continue;
            }
            $actions[] = $this->buildPerformanceFactorAction($line, $wf, $factorsByKey);
            $perfActionKeys[] = $wf['key'];
        }

        // 2) Availability / SPP Maintenance Action
        if ($overdueOrders->count() > 0 || $totalDowntime >= 3.0 || $weakestPillar === 'Availability') {
            $topAlatText = ! empty($topEquipment)
                ? 'Fokus alat: '.$topEquipment[0]['alat'].' ('.$topEquipment[0]['nomor'].').'
                : 'Audit komponen kritis (pompa, rectifier, hoist, busbar).';

            $actions[] = [
                'pillar' => 'Availability',
                'badge' => 'bg-rose-50 text-rose-700 border-rose-200',
                'title' => $overdueOrders->count() > 0
                    ? "Tuntaskan {$overdueOrders->count()} SPP Overdue & tekan Downtime ({$totalDowntime} Jam)"
                    : "Tekan Downtime & Abnormality Line {$line} ({$totalDowntime} Jam)",
                'detail' => "{$topAlatText} Terapkan pengecekan preventif mingguan (Autonomous MTC), pastikan stok critical sparepart tersedia, dan kunci komitmen SLA maksimal H+2.",
                'impact' => '+'.number_format(max(0.5, $projAvail - $availability), 1).'% Availability',
                'owner' => 'MTC / GA & Leader '.$line,
            ];
        }

        // 3) Quality / QCPC Process Parameter Compliance & NG Internal Action
        if ($ngOverTarget > 0 || ($ngActual !== null && $ngActual >= 0.3) || $qcpc['overall_compliance_pct'] < 90.0 || $weakestPillar === 'Quality') {
            $ngInfo = ($ngActual !== null && $ngTarget !== null)
                ? ($ngOverTarget > 0
                    ? "NG Aktual {$ngActual}% melampaui target OPAC {$ngTarget}% (+{$ngOverTarget}%)."
                    : "NG Aktual {$ngActual}% (target OPAC {$ngTarget}%), namun kepatuhan parameter QCPC baru {$qcpc['overall_compliance_pct']}%.")
                : "Kepatuhan parameter QCPC tercatat {$qcpc['overall_compliance_pct']}%.";

            $violDetails = [];
            foreach (array_slice($topViolations, 0, 2) as $v) {
                $violDetails[] = sprintf(
                    '%s (%s): %s vs Std QCPC %s (%d/%d OOS — %s)',
                    $v['parameter'],
                    $v['process'],
                    $v['actual'],
                    $v['standard'],
                    $v['oos'],
                    $v['total'],
                    $v['impact']
                );
            }
            $qcpcDetailText = ! empty($violDetails)
                ? 'Temuan OOS QCPC utama: '.implode('; ', $violDetails).'. Segera lakukan adjustment chemical/pH/suhu sesuai Form 4.2-1D-4 & verifikasi ulang Lab/Checksheet 4 jam.'
                : "Fokus perbaikan parameter QCPC terlemah: {$weakQcpc['label']} ({$weakQcpc['score']}%, {$weakQcpc['metric']}). Pastikan titrasi Lab & checksheet per 4 jam mematuhi batas QCPC.";

            $actions[] = [
                'pillar' => 'Quality: QCPC ('.$weakQcpc['short'].')',
                'badge' => 'bg-amber-50 text-amber-800 border-amber-200',
                'title' => "Tingkatkan Kepatuhan QCPC Line {$line} — Fokus {$weakQcpc['label']} ({$weakQcpc['score']}%)",
                'detail' => "{$ngInfo} {$qcpcDetailText}",
                'impact' => 'Kepatuhan QCPC ≥ 95% & NG ≤ '.($ngTarget ?? 0.5).'%',
                'owner' => 'Lab Chemical, QC & Leader '.$line,
            ];
        }

        if ($rescheduledOrders->count() > 0) {
            $actions[] = [
                'pillar' => 'SLA & Sparepart',
                'badge' => 'bg-purple-50 text-purple-700 border-purple-200',
                'title' => "Evaluasi Penyebab {$rescheduledOrders->count()} Kasus Reschedule di Line {$line}",
                'detail' => 'Review lead-time pengadaan sparepart dengan tim Purchasing (PP) untuk part fast-moving agar perbaikan tidak tertunda berulang.',
                'impact' => 'Percepat MTTR 30%',
                'owner' => 'GA / Purchasing',
            ];
        }

        // Executive diagnosis integrating Job-Shop Performance Problem (Forecast vs Customer Material vs Capacity) + QCPC Quality Compliance!
        $diagnosis = sprintf(
            'OEE Line %s sebesar %.1f%% (gap %+.1f%% dari target 85%%). Analisa Performance: [%s] — faktor terlemah "%s" (%.1f%%: %s). Analisa Kualitas QCPC: Kepatuhan parameter proses %.1f%% (terlemah: %s %.1f%%, %s). Periode filter mencatat %d SPP (%d overdue) & downtime %.1f jam.',
            $line,
            $oee,
            $oee - self::WORLD_CLASS_TARGET,
            $perfProblem['label'],
            $weakPerf1['short'],
            $weakPerf1['score'],
            $weakPerf1['metric'],
            $qcpc['overall_compliance_pct'],
            $weakQcpc['label'],
            $weakQcpc['score'],
            $weakQcpc['metric'],
            $orders->count(),
            $overdueOrders->count(),
            $totalDowntime
        );

        return [
            'line' => $line,
            'oee' => $oee,
            'availability' => $availability,
            'performance' => $performance,
            'quality' => $quality,
            'target_oee' => self::WORLD_CLASS_TARGET,
            'gap_to_world_class' => round(self::WORLD_CLASS_TARGET - $oee, 1),
            'projected_oee' => $projectedOee,
            'uplift_pct' => $upliftPct,
            'priority' => $priority,
            'priority_label' => $priorityLabel,
            'priority_badge' => $priorityBadge,
            'border_class' => $borderClass,
            'weakest_pillar' => $weakestPillar,
            'weakest_loss_pct' => round($weakestRawLoss, 1),
            'diagnosis' => $diagnosis,
            'performance_problem' => $perfProblem,
            'performance_factors' => $pf,
            'quality_qcpc' => $qcpc,
            'spp_stats' => [
                'total' => $orders->count(),
                'open' => $openOrders->count(),
                'completed' => $completedOrders->count(),
                'overdue' => $overdueOrders->count(),
                'rescheduled' => $rescheduledOrders->count(),
                'spp_downtime_hours' => $sppDowntime,
                'total_downtime_hours' => $totalDowntime,
                'planned_hours' => $plannedHours,
                'top_equipment' => $topEquipment,
            ],
            'opac_stats' => [
                'prod_actual' => $m['prod_actual'],
                'prod_target' => $m['prod_target'],
                'ng_actual' => $ngActual,
                'ng_target' => $ngTarget,
                'ng_over_target' => $ngOverTarget,
            ],
            'actions' => array_slice($actions, 0, 4),
        ];
    }

    private function buildPerformanceFactorAction(string $line, array $factor, Collection $allFactors): array
    {
        $raw = $factor['raw'];

        return match ($factor['key']) {
            'forecast_vs_hours' => [
                'pillar' => 'Perf: Forecast/JK',
                'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                'title' => "Selaraskan Jam Kerja Line {$line} dengan Beban Forecast ({$factor['metric']})",
                'detail' => sprintf(
                    'Realisasi jam kerja %.1f jam vs standar %.1f jam/bulan (kecukupan %.1f%%). Lakukan penyeimbangan alokasi shift/overtime terencana dengan PPIC agar beban forecast (%s) tidak memicu antrean bottleneck.',
                    $raw['jam_kerja'],
                    $raw['std_jam_kerja'],
                    $raw['hours_adequacy_pct'],
                    $factor['sub']
                ),
                'impact' => 'Naikkan Utilisasi Shift +8%',
                'owner' => 'PPIC & Spv. Produksi '.$line,
            ],
            'material_incoming' => [
                'pillar' => 'Perf: Material Customer',
                'badge' => 'bg-cyan-50 text-cyan-800 border-cyan-200',
                'title' => sprintf(
                    'Atasi Produksi Slow akibat Material Customer Terlambat di Line %s (Incoming %.1f%% • %d/%d hr <85%%)',
                    $line,
                    $raw['incoming_pct'],
                    $raw['incoming_slow_days'] ?? 0,
                    $raw['incoming_days'] ?? 22
                ),
                'detail' => sprintf(
                    'Sebagai perusahaan jasa pelapisan logam, material berasal dari customer (aktual %sK vs plan %sK DM). Saat kiriman customer terlambat, line melambat (waiting material). Terapkan konfirmasi jadwal kirim customer H-1 oleh CSO, optimalkan rute pickup armada, dan atur fleksibilitas shift / pengalihan part buffer WIP.',
                    number_format(($raw['incoming_actual_dm'] ?? 0) / 1000, 0, ',', '.'),
                    number_format(($raw['incoming_plan_dm'] ?? 0) / 1000, 0, ',', '.')
                ),
                'impact' => 'Hilangkan Idle Tunggu Material Customer',
                'owner' => 'CSO, Marketing & PPIC',
            ],
            'production_process' => [
                'pillar' => 'Perf: Proses Prod',
                'badge' => 'bg-sky-50 text-sky-700 border-sky-200',
                'title' => "Optimasi Kecepatan Proses & Abnormality Line {$line} ({$factor['metric']})",
                'detail' => sprintf(
                    'Abnormality proses mencapai %.1f jam (%.1f%% jam kerja). Evaluasi waktu ganti lot/setup, kepadatan racking per hanger, dan pastikan standar proses (WI) dijalankan konsisten pada awal shift.',
                    $raw['abnormality_hours'],
                    $raw['abnormality_ratio_pct']
                ),
                'impact' => 'Kejar Target DM2/MH OPAC',
                'owner' => 'Leader & Spv. Line '.$line,
            ],
            'production_capacity' => [
                'pillar' => 'Perf: Kapasitas',
                'badge' => 'bg-blue-50 text-blue-700 border-blue-200',
                'title' => "Optimalkan Kemampuan Produksi & Take-Time Line {$line} ({$factor['metric']})",
                'detail' => sprintf(
                    'Take-time %.2f menit/hanger dengan kapasitas teoritis ~%s DM/jam (efisiensi standar %.0f%%). Lakukan line balancing bottleneck tank, cek kecepatan hoist, dan optimasi penempatan part ber-DM besar pada shift utama.',
                    $raw['take_time_min'],
                    number_format($raw['cap_dm_per_hour'], 0, ',', '.'),
                    $raw['capacity_eff_pct']
                ),
                'impact' => 'Maksimalkan Output DM/Jam',
                'owner' => 'Engineering & Kadiv Prod',
            ],
            'jig_availability' => [
                'pillar' => 'Perf: Jig vs Part',
                'badge' => 'bg-orange-50 text-orange-800 border-orange-200',
                'title' => "Tingkatkan Kesiapan Jig vs Part Line {$line} ({$raw['jig_ready']}/{$raw['jig_total']} Ready • {$raw['jig_repair_cases']} Repair)",
                'detail' => sprintf(
                    'Tercatat %d unit jig tidak siap pakai dan %d kasus repair jig sepanjang 2026 untuk %d part aktif (rasio %.1f jig/part). Percepat antrean repair_jig, tambah cadangan jig untuk part high-volume, dan jadwalkan stripping coating jig preventif.',
                    $raw['jig_not_ready'],
                    $raw['jig_repair_cases'],
                    $raw['parts_mapped'],
                    $raw['jig_per_part']
                ),
                'impact' => 'Kurangi Tunggu Jig +10%',
                'owner' => 'MTC Jig & Leader '.$line,
            ],
            'manpower_attendance' => [
                'pillar' => 'Perf: Manpower',
                'badge' => 'bg-teal-50 text-teal-800 border-teal-200',
                'title' => "Tutup Kekurangan Kehadiran Manpower Line {$line} ({$factor['metric']})",
                'detail' => sprintf(
                    'Rata-rata kehadiran %.1f orang vs standar %.1f orang/shift (rasio %.1f%%). Terapkan skill-matrix multi-line (cross-training operator racking/unloading) & relokasi cepat dari line surplus MP saat awal shift.',
                    $raw['mp_actual'],
                    $raw['mp_standard'],
                    $raw['mp_ratio_pct']
                ),
                'impact' => 'Stabilkan Output Shift +7%',
                'owner' => 'HRD & Spv. Produksi',
            ],
            default => [
                'pillar' => 'Performance',
                'badge' => 'bg-sky-50 text-sky-700 border-sky-200',
                'title' => "Optimasi Kinerja Operasional Line {$line}",
                'detail' => 'Lakukan evaluasi berkala pada 6 faktor Performance (Forecast, Incoming, Proses, Kapasitas, Jig, Manpower).',
                'impact' => '+3,0% Performance',
                'owner' => 'Spv. Produksi',
            ],
        };
    }

    /**
     * Resolve safe date window [start, end] for daily chart (max 90 days for smooth rendering).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveDateWindow(?string $dateFrom, ?string $dateTo, Collection $orders, ?Carbon $referenceDate = null): array
    {
        $anchor = ($referenceDate ? $referenceDate->copy() : Carbon::now())->startOfDay();

        if (! $dateFrom && ! $dateTo && $orders->isNotEmpty()) {
            $maxOrderDate = $orders->max(fn (RepairOrder $o) => $o->tanggal_request?->format('Y-m-d'));
            if ($maxOrderDate) {
                $maxCarbon = Carbon::parse($maxOrderDate)->startOfDay();
                if ($maxCarbon->gt($anchor) || $anchor->diffInDays($maxCarbon) > 14) {
                    $anchor = $maxCarbon->copy()->addDays(2);
                }
            }
        }

        $hasFrom = $dateFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom);
        $hasTo = $dateTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo);

        if ($hasFrom && $hasTo) {
            $start = Carbon::parse($dateFrom)->startOfDay();
            $end = Carbon::parse($dateTo)->startOfDay();
        } elseif ($hasFrom) {
            $start = Carbon::parse($dateFrom)->startOfDay();
            $end = $start->copy()->addDays(13);
        } elseif ($hasTo) {
            $end = Carbon::parse($dateTo)->startOfDay();
            $start = $end->copy()->subDays(13);
        } else {
            $end = $anchor->copy();
            $start = $end->copy()->subDays(13);
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        if ($start->diffInDays($end) > 90) {
            $start = $end->copy()->subDays(90);
        }

        return [$start, $end];
    }

    private function grade(float $oee): array
    {
        if ($oee >= self::WORLD_CLASS_TARGET) {
            return ['label' => 'World Class', 'badge' => 'bg-emerald-100 text-emerald-800 border-emerald-300', 'color' => '#1cc88a'];
        }
        if ($oee >= 65.0) {
            return ['label' => 'Good / Moderate', 'badge' => 'bg-amber-100 text-amber-800 border-amber-300', 'color' => '#f6c23e'];
        }

        return ['label' => 'Need Improvement', 'badge' => 'bg-rose-100 text-rose-800 border-rose-300', 'color' => '#e74a3b'];
    }

    /**
     * Ambil data kedatangan Raw Material dari Customer (`project_epindo.incoming`)
     * dibandingkan dengan Kapasitas Produksi (`kapasitas_dm_hanger` & `kapasitas_take_time_menit`)
     * per line untuk penentuan prioritas perbaikan.
     *
     * @param  array<string, float>  $plannedHoursByLine
     * @return array<string, array{incoming_dm2:float, incoming_lots:int, capacity_dm2:float, load_pct:float}>
     */
    private function fetchIncomingRawVsCapacity(int $year, int $month, array $plannedHoursByLine): array
    {
        $cacheKey = "oee_incoming_raw_cap:{$year}-{$month}:" . md5(json_encode($plannedHoursByLine));
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $start = Carbon::create($year, $month, 1)->format('Y-m-d');
        $end = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d');

        $defaultDmHanger = ['PZ6' => 150.0, 'PN1' => 150.0, 'PBR' => 300.0, 'PEN' => 133.0, 'PHC' => 30.0, 'PZIR' => 70.0];
        $dmHangerMap = $defaultDmHanger;
        $takeTimeMap = ['PZ6' => 3.33, 'PN1' => 3.33, 'PBR' => 3.33, 'PEN' => 3.33, 'PHC' => 3.33, 'PZIR' => 3.33];
        $incomingMap = [];

        $masterQueried = false;
        $masterAllowed = (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.database'))
            && Cache::get('epindo_master.available') !== false;

        if ($masterAllowed) {
            try {
                $db = DB::connection('epindo_master');
                $db->getPdo();
                Cache::put('epindo_master.available', true, 60);
                $masterQueried = true;

                foreach ($db->table('kapasitas_dm_hanger')->get(['line', 'dm_hanger']) as $r) {
                    $code = strtoupper(trim((string) $r->line));
                    if ($code === 'PHC1') {
                        $code = 'PHC';
                    }
                    if (in_array($code, self::STANDARD_LINES, true) && (float) $r->dm_hanger > 0) {
                        $dmHangerMap[$code] = (float) $r->dm_hanger;
                    }
                }

                foreach ($db->table('kapasitas_take_time_menit')->get(['line', 'take_time_menit']) as $r) {
                    $code = strtoupper(trim((string) $r->line));
                    if ($code === 'PHC1') {
                        $code = 'PHC';
                    }
                    if (in_array($code, self::STANDARD_LINES, true) && (float) $r->take_time_menit > 0) {
                        $takeTimeMap[$code] = (float) $r->take_time_menit;
                    }
                }

                $incRows = $db->table('incoming as i')
                    ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
                    ->whereNull('i.deleted_at')
                    ->whereRaw("LOWER(COALESCE(i.jenis_part, '')) LIKE '%raw%'")
                    ->whereBetween('i.tgl_input', [$start, $end])
                    ->selectRaw('UPPER(COALESCE(p.processline1, "")) as line, COUNT(*) as lots, COALESCE(SUM(COALESCE(NULLIF(i.dm_aktual, 0), COALESCE(NULLIF(i.qty_aktual, 0), i.qty_sj, 0) * COALESCE(p.wide, 0))), 0) as dm2')
                    ->groupBy('line')
                    ->get();

                foreach ($incRows as $ir) {
                    $code = strtoupper(trim((string) $ir->line));
                    if ($code === 'PHC1') {
                        $code = 'PHC';
                    }
                    if (in_array($code, self::STANDARD_LINES, true)) {
                        $incomingMap[$code] = [
                            'dm2' => round((float) $ir->dm2, 1),
                            'lots' => (int) $ir->lots,
                        ];
                    }
                }
            } catch (\Throwable) {
                Cache::put('epindo_master.available', false, 60);
            }
        }

        $result = [];
        foreach (self::STANDARD_LINES as $line) {
            $hrs = max(1.0, (float) ($plannedHoursByLine[$line] ?? 176.0));
            $dmPerHour = (60.0 / max(0.5, $takeTimeMap[$line])) * $dmHangerMap[$line];
            $capDm2 = round($dmPerHour * $hrs, 1);
            $incDm2 = (float) ($incomingMap[$line]['dm2'] ?? 0.0);
            $incLots = (int) ($incomingMap[$line]['lots'] ?? 0);
            $loadPct = $capDm2 > 0 ? round(($incDm2 / $capDm2) * 100, 1) : 0.0;

            $result[$line] = [
                'incoming_dm2' => $incDm2,
                'incoming_lots' => $incLots,
                'capacity_dm2' => $capDm2,
                'load_pct' => $loadPct,
            ];
        }

        if ($masterQueried) {
            Cache::put($cacheKey, $result, now()->addMinutes(5));
        }

        return $result;
    }

    private function monthName(int $month): string
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ][$month] ?? (string) $month;
    }
}
