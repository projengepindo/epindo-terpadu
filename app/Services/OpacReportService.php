<?php

namespace App\Services;

use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\MasterLineMetric;
use App\Models\OpacCostDown;
use App\Models\OpacFiveSAudit;
use App\Models\OpacItem;
use App\Models\OpacPlan;
use App\Models\OpacSafetyRecord;
use App\Models\OpacSuggestion;
use App\Models\PartReturn;
use App\Models\SuratJalan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Membangun matriks Laporan OPAC berdasarkan Target KPI masing-masing bagian
 * (Divisi, Departemen, atau Line Produksi) dengan pencapaian (Aktual) yang
 * diambil otomatis dari data sistem ERP serta data input/upload manual.
 */
class OpacReportService
{
    public function __construct(
        private readonly ?KpiScoringService $scoring = null,
    ) {}

    public function build(int $year, ?int $divisionId, ?int $departmentId, ?int $productionLineId = null): array
    {
        $scoring = $this->scoring ?? app(KpiScoringService::class);
        $kpis = Kpi::with(['department.division', 'productionLine'])
            ->when($productionLineId, fn ($q) => $q->where('production_line_id', $productionLineId))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when(! $departmentId && $divisionId, fn ($q) => $q->whereHas('department', fn ($d) => $d->where('division_id', $divisionId)))
            ->active()
            ->orderBy('department_id')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        $currPeriods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $prevPeriods = KpiPeriod::where('year', $year - 1)->get()->keyBy('month');

        $targets = KpiTarget::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $currPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $currActuals = KpiActual::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $currPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $prevActuals = KpiActual::whereIn('kpi_id', $kpis->pluck('id'))
            ->whereIn('kpi_period_id', $prevPeriods->pluck('id'))
            ->get()
            ->groupBy('kpi_id');

        $erpIndex = $this->buildErpIndex($year);
        $prevErpIndex = $this->buildErpIndex($year - 1);

        // Normalisasi bobot secara proporsional agar total bobot 1 unit/department/divisi = 100%
        $effectiveWeights = $this->normalizeWeights($kpis);

        $rows = $kpis->map(function (Kpi $kpi) use ($currPeriods, $targets, $currActuals, $prevActuals, $erpIndex, $prevErpIndex, $scoring, $effectiveWeights) {
            $effWeight = $effectiveWeights[$kpi->id] ?? 0.0;
            $tByP = ($targets->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $aByP = ($currActuals->get($kpi->id) ?? collect())->keyBy('kpi_period_id');
            $prevList = $prevActuals->get($kpi->id) ?? collect();

            $months = [];
            $actualVals = [];
            $hasErpHit = false;

            for ($m = 1; $m <= 12; $m++) {
                $p = $currPeriods->get($m);
                $tVal = $p ? $tByP->get($p->id)?->target_value : null;
                $targetNum = $tVal !== null ? (float) $tVal : ($kpi->default_target !== null ? (float) $kpi->default_target : null);

                // Untuk Internal Reject Rate dalam dm² (PRD-03 atau {LINE}-03), fallback ke target NG internal OPAC (dm²) jika target masih skala % lama
                if (preg_match('/^(PRD|PZ6|PZIR|PN1|PBR|PHC|PEN)-03$/', strtoupper($kpi->code)) === 1) {
                    $ngTargetDm2 = $erpIndex['ngHeaderTargetsDm2'][$m] ?? null;
                    if ($ngTargetDm2 !== null && ($targetNum === null || $targetNum <= 100)) {
                        $targetNum = $ngTargetDm2;
                    }
                }

                // Prioritas: data ERP dulu, baru manual sebagai fallback
                $erpVal = $this->resolveErpMonthValue($kpi, $m, $erpIndex);
                $manualVal = $p ? $aByP->get($p->id)?->actual_value : null;

                $actualNum = $erpVal !== null ? (float) $erpVal : ($manualVal !== null ? (float) $manualVal : null);
                $fromErp = $erpVal !== null;
                if ($fromErp) {
                    $hasErpHit = true;
                }
                if ($actualNum !== null) {
                    $actualVals[] = $actualNum;
                }

                $ach = $scoring->achievement($kpi, $targetNum, $actualNum);
                $capPercent = $kpi->cap_percent !== null
                    ? (float) $kpi->cap_percent
                    : (float) config('kpi.default_cap_percent', 120);
                $score = $ach === null ? null : round($effWeight * min($ach, $capPercent / 100), 2);

                $months[$m] = [
                    'target' => $targetNum,
                    'actual' => $actualNum,
                    'manual_actual' => $manualVal !== null ? (float) $manualVal : null,
                    'erp_actual' => $erpVal,
                    'from_erp' => $fromErp,
                    'miss' => $this->isMissed($kpi->polarity->value ?? 'max', $targetNum, $actualNum),
                    'achievement_pct' => $ach !== null ? round($ach * 100, 2) : null,
                    'score' => $score,
                ];
            }

            $prevVals = [];
            for ($m = 1; $m <= 12; $m++) {
                $ev = $this->resolveErpMonthValue($kpi, $m, $prevErpIndex);
                if ($ev !== null) {
                    $prevVals[] = $ev;
                }
            }
            $prevAvg = $prevList->isNotEmpty()
                ? (float) $prevList->avg('actual_value')
                : (count($prevVals) ? round(array_sum($prevVals) / count($prevVals), 2) : null);
            $currAvg = count($actualVals) ? round(array_sum($actualVals) / count($actualVals), 2) : null;

            $uCode = strtoupper($kpi->code);
            if (str_starts_with($uCode, 'PRD-') || str_starts_with($uCode, 'NG-')) {
                $prevAvg = $prevAvg !== null ? round($prevAvg, 0) : null;
                $currAvg = $currAvg !== null ? round($currAvg, 0) : null;
            }

            $isErp = strtolower((string) $kpi->data_source) === 'erp' || $hasErpHit;

            return [
                'kpi' => $kpi,
                'weight' => $effWeight,
                'raw_weight' => (float) $kpi->weight,
                'source_mode' => $isErp ? 'erp' : 'manual',
                'source_label' => $isErp ? 'ERP Sistem' : 'Manual / Upload',
                'prev_year_val' => $prevAvg,
                'curr_year_val' => $currAvg,
                'months' => $months,
            ];
        });

        $monthlyTotalScores = [];
        $nonNullMonthTotals = [];
        for ($m = 1; $m <= 12; $m++) {
            $hasAny = false;
            $sum = 0.0;
            foreach ($rows as $r) {
                $sc = $r['months'][$m]['score'] ?? null;
                if ($sc !== null) {
                    $hasAny = true;
                    $sum += (float) $sc;
                }
            }
            $monthlyTotalScores[$m] = $hasAny ? round($sum, 2) : null;
            if ($hasAny) {
                $nonNullMonthTotals[] = $monthlyTotalScores[$m];
            }
        }

        return [
            'rows' => $rows,
            'total_weight' => round((float) $rows->sum('weight'), 2),
            'monthly_total_scores' => $monthlyTotalScores,
            'avg_total_score' => count($nonNullMonthTotals) ? round(array_sum($nonNullMonthTotals) / count($nonNullMonthTotals), 2) : null,
            'erp_count' => $rows->where('source_mode', 'erp')->count(),
            'manual_count' => $rows->where('source_mode', 'manual')->count(),
        ];
    }

    private function buildErpIndex(int $year): array
    {
        $metrics = MasterLineMetric::where('year', $year)->get()->groupBy('month');
        $plan = OpacPlan::where('year', $year)->first();

        $ngByLineMonth = [];
        $prodByLineMonth = [];
        $ngHeaderTargetsDm2 = [];
        $ngHeaderActualsDm2 = [];
        if ($plan) {
            foreach (OpacItem::where('opac_plan_id', $plan->id)->whereIn('section_code', ['ng_internal', 'productivity'])->get() as $item) {
                if ($item->section_code === 'ng_internal' && $item->is_header_row) {
                    foreach (($item->monthly_targets ?? []) as $mKey => $val) {
                        if ($val !== null) {
                            $ngHeaderTargetsDm2[(int) $mKey] = round((float) $val * 1000, 0);
                        }
                    }
                    foreach (($item->monthly_actuals ?? []) as $mKey => $val) {
                        if ($val !== null) {
                            $ngHeaderActualsDm2[(int) $mKey] = round((float) $val * 1000, 0);
                        }
                    }
                    continue;
                }
                if (! $item->production_line) {
                    continue;
                }
                $ln = strtoupper((string) $item->production_line);
                if ($item->section_code === 'ng_internal') {
                    $ngByLineMonth[$ln] = $item->monthly_actuals ?? [];
                } else {
                    $prodByLineMonth[$ln] = $item->monthly_actuals ?? [];
                }
            }
        }

        // Ambil data live NG Internal (dm²) dan Customer Claim (item_laporan_qc) dari project_epindo
        $customerClaimByMonth = [];
        if (config('epindo_master.enabled', false) && ! empty(config('database.connections.epindo_master.username'))) {
            try {
                $master = DB::connection('epindo_master');
                $master->getPdo();

                // Total NG Internal aktual (dm²) & NG Rate (%) per line dari seluruh tabel inspeksi per line
                $liveNgByMonth = [];
                $liveNgDm2ByLineMonth = [];
                $liveNgPctByLineMonth = [];
                foreach (config('epindo.lines', []) as $lnCode => $lineCfg) {
                    $tbl = $lineCfg['tables']['inspeksi'] ?? null;
                    if (! $tbl) {
                        continue;
                    }
                    $lnKey = strtoupper((string) $lnCode);
                    try {
                        $rows = $master->table($tbl)
                            ->selectRaw('MONTH(created_at) AS bulan, SUM(COALESCE(dm_ng, 0)) AS dm_ng, SUM(COALESCE(dm_ok, 0)) AS dm_ok')
                            ->whereYear('created_at', $year)
                            ->groupBy('bulan')
                            ->get();
                        foreach ($rows as $r) {
                            $m = (int) $r->bulan;
                            if ($m >= 1 && $m <= 12) {
                                $dmNg = (float) ($r->dm_ng ?? 0);
                                $dmOk = (float) ($r->dm_ok ?? 0);
                                $liveNgByMonth[$m] = ($liveNgByMonth[$m] ?? 0.0) + $dmNg;
                                $liveNgDm2ByLineMonth[$lnKey][$m] = round($dmNg, 0);
                                $totDm = $dmOk + $dmNg;
                                if ($totDm > 0) {
                                    $liveNgPctByLineMonth[$lnKey][$m] = round(($dmNg / $totDm) * 100, 2);
                                }
                            }
                        }
                    } catch (Throwable) {
                        // Lewati tabel line yang tidak tersedia
                    }
                }
                foreach ($liveNgByMonth as $m => $dmNg) {
                    $ngHeaderActualsDm2[$m] = round($dmNg, 0);
                }

                // Customer Claim bulanan dari item_laporan_qc (akumulasi akhir bulan per bulan)
                $claimRows = $master->table('item_laporan_qc as i')
                    ->join('laporan_qc as l', 'l.id', '=', 'i.id_laporan')
                    ->selectRaw('MONTH(l.tgl_selesai) AS bulan')
                    ->selectRaw("SUBSTRING_INDEX(GROUP_CONCAT(i.akumulasi_claim_dm ORDER BY l.tgl_selesai DESC, i.id DESC), ',', 1) AS claim_dm")
                    ->selectRaw("SUBSTRING_INDEX(GROUP_CONCAT(i.akumulasi_delivery_dm ORDER BY l.tgl_selesai DESC, i.id DESC), ',', 1) AS delivery_dm")
                    ->selectRaw("SUBSTRING_INDEX(GROUP_CONCAT(i.akumulasi_ppm ORDER BY l.tgl_selesai DESC, i.id DESC), ',', 1) AS claim_ppm")
                    ->whereYear('l.tgl_selesai', $year)
                    ->groupBy('bulan')
                    ->get();

                foreach ($claimRows as $cr) {
                    $m = (int) $cr->bulan;
                    if ($m >= 1 && $m <= 12) {
                        $customerClaimByMonth[$m] = [
                            'claim_dm' => round((float) $cr->claim_dm, 2),
                            'delivery_dm' => round((float) $cr->delivery_dm, 2),
                            'claim_ppm' => round((float) $cr->claim_ppm, 2),
                        ];
                    }
                }
            } catch (Throwable) {
                // Fallback ke data lokal bila koneksi epindo_master tidak tersedia
            }
        }

        $fiveS = OpacFiveSAudit::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))->get()->groupBy('month');
        $safety = OpacSafetyRecord::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))->get()->groupBy('month');
        $suggestions = OpacSuggestion::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))->get()->groupBy('month');
        $costDowns = OpacCostDown::when($plan, fn ($q) => $q->where('opac_plan_id', $plan->id))->get()->groupBy('month');

        // Fallback lokal Return Part per bulan
        $returnsByMonth = PartReturn::whereYear('return_date', $year)
            ->get()
            ->groupBy(fn ($r) => (int) date('n', strtotime((string) $r->return_date)));
        $sjByMonth = SuratJalan::whereYear('date', $year)
            ->get()
            ->groupBy(fn ($s) => (int) date('n', strtotime((string) $s->date)));

        $liveNgDm2ByLineMonth ??= [];
        $liveNgPctByLineMonth ??= [];

        return compact('metrics', 'ngByLineMonth', 'prodByLineMonth', 'ngHeaderTargetsDm2', 'ngHeaderActualsDm2', 'liveNgDm2ByLineMonth', 'liveNgPctByLineMonth', 'customerClaimByMonth', 'fiveS', 'safety', 'suggestions', 'costDowns', 'returnsByMonth', 'sjByMonth');
    }

    private function resolveErpMonthValue(Kpi $kpi, int $month, array $idx): ?float
    {
        $code = strtoupper($kpi->code);
        $lineCode = $kpi->productionLine ? strtoupper($kpi->productionLine->code) : null;
        /** @var Collection $monthMetrics */
        $monthMetrics = $idx['metrics']->get($month) ?? collect();
        $lineMetric = $lineCode ? $monthMetrics->firstWhere('line', $lineCode) : null;

        // KPI per-line Produksi
        if ($lineCode) {
            if (str_starts_with($code, 'PRD-')) {
                $v = $lineMetric?->realisasi_dmh;
                if ($v !== null && (float) $v > 0) {
                    return round((float) $v, 0);
                }
                $ov = $idx['prodByLineMonth'][$lineCode][(string) $month] ?? null;

                return $ov !== null ? round((float) $ov, 0) : null;
            }
            if (str_starts_with($code, 'NG-')) {
                $livePct = $idx['liveNgPctByLineMonth'][$lineCode][$month] ?? null;
                if ($livePct !== null) {
                    return strtolower((string) $kpi->unit) === 'ppm'
                        ? round($livePct * 10000, 0)
                        : $livePct;
                }
                $ov = $idx['ngByLineMonth'][$lineCode][(string) $month] ?? null;
                if ($ov === null) {
                    return null;
                }

                return strtolower((string) $kpi->unit) === 'ppm'
                    ? round((float) $ov * 10000, 0)
                    : (float) $ov;
            }
            // KPI per-line hasil turunan Produksi ({LINE}-01 s/d {LINE}-10)
            if (preg_match('/^(PZ6|PZIR|PN1|PBR|PHC|PEN)-(0[1-9]|10)$/', $code, $lm) === 1) {
                $suffix = $lm[2];

                return match ($suffix) {
                    '01' => $lineMetric ? (function () use ($lineMetric, $idx, $lineCode, $month) {
                        $jk = max(1.0, (float) $lineMetric->jam_kerja_hours);
                        $avail = max(0.0, min(100.0, (($jk - (float) $lineMetric->mtc_downtime_hours) / $jk) * 100.0));
                        $perf = $lineMetric->forecast_dmh > 0
                            ? min(100.0, ((float) $lineMetric->realisasi_dmh / (float) $lineMetric->forecast_dmh) * 100.0)
                            : 85.0;
                        $ng = (float) ($idx['liveNgPctByLineMonth'][$lineCode][$month] ?? $idx['ngByLineMonth'][$lineCode][(string) $month] ?? 1.0);
                        $qual = max(0.0, 100.0 - $ng);

                        return round(($avail / 100) * ($perf / 100) * ($qual / 100) * 100, 1);
                    })() : null,
                    '02' => $lineMetric && $lineMetric->jam_kerja_hours > 0
                        ? round(max(0.0, min(100.0, (((float) $lineMetric->jam_kerja_hours - (float) $lineMetric->mtc_downtime_hours) / (float) $lineMetric->jam_kerja_hours) * 100.0)), 1)
                        : null,
                    '03' => $idx['liveNgDm2ByLineMonth'][$lineCode][$month] ?? null,
                    '04' => isset($idx['customerClaimByMonth'][$month])
                        ? round((float) $idx['customerClaimByMonth'][$month]['claim_ppm'], 2)
                        : null,
                    '05' => $lineMetric?->qcpc_overall_pct !== null ? round((float) $lineMetric->qcpc_overall_pct, 1) : null,
                    '06' => $lineMetric && (float) $lineMetric->qcpc_chem_pct > 0
                        ? round(((float) ($kpi->default_target ?: 0.85)) * (100.0 / max(50.0, (float) $lineMetric->qcpc_chem_pct)), 2)
                        : null,
                    '07' => $lineMetric && (float) $lineMetric->forecast_dmh > 0
                        ? round(((float) $lineMetric->realisasi_dmh / (float) $lineMetric->forecast_dmh) * 100, 1)
                        : null,
                    '08' => ($rows5s = ($idx['fiveS']->get($month) ?? collect())->where('line', $lineCode))->isNotEmpty()
                        ? round((float) $rows5s->avg('avg_score'), 1)
                        : null,
                    '09' => ($rowsSf = ($idx['safety']->get($month) ?? collect())->where('line', $lineCode))->isNotEmpty()
                        ? round((float) $rowsSf->avg('safety_score_pct'), 1)
                        : null,
                    '10' => ($rowsQcc = ($idx['suggestions']->get($month) ?? collect())->where('line', $lineCode)->whereIn('status', ['Approved', 'Implemented']))->isNotEmpty()
                        ? (float) $rowsQcc->sum('idea_count')
                        : null,
                    default => null,
                };
            }
            if (str_starts_with($code, 'QCPC-')) {
                return $lineMetric?->qcpc_overall_pct !== null ? round((float) $lineMetric->qcpc_overall_pct, 2) : null;
            }
            if (str_starts_with($code, 'OEE-') && $lineMetric) {
                $jk = max(1.0, (float) $lineMetric->jam_kerja_hours);
                $avail = max(0.0, min(100.0, (($jk - (float) $lineMetric->mtc_downtime_hours) / $jk) * 100.0));
                $perf = $lineMetric->forecast_dmh > 0
                    ? min(100.0, ((float) $lineMetric->realisasi_dmh / (float) $lineMetric->forecast_dmh) * 100.0)
                    : 85.0;
                $ng = (float) ($idx['ngByLineMonth'][$lineCode][(string) $month] ?? 1.0);
                $qual = max(0.0, 100.0 - $ng);

                return round(($avail / 100) * ($perf / 100) * ($qual / 100) * 100, 1);
            }
            if (str_starts_with($code, '5S-')) {
                $rows = ($idx['fiveS']->get($month) ?? collect())->where('line', $lineCode);

                return $rows->isNotEmpty() ? round((float) $rows->avg('avg_score'), 1) : null;
            }
            if (str_starts_with($code, 'SS-')) {
                $rows = ($idx['suggestions']->get($month) ?? collect())->where('line', $lineCode)->whereIn('status', ['Approved', 'Implemented']);

                return $rows->isNotEmpty() ? (float) $rows->sum('idea_count') : null;
            }
        }

        // KPI agregat Departemen Produksi
        return match ($code) {
            'PRD-01' => $monthMetrics->isNotEmpty() ? round((float) $monthMetrics->avg(function ($m) {
                $jk = max(1.0, (float) $m->jam_kerja_hours);
                $a = max(0.0, min(100.0, (($jk - (float) $m->mtc_downtime_hours) / $jk) * 100.0));
                $p = $m->forecast_dmh > 0 ? min(100.0, ((float) $m->realisasi_dmh / (float) $m->forecast_dmh) * 100.0) : 85.0;

                return ($a / 100) * ($p / 100) * 0.98 * 100;
            }), 1) : null,
            'PRD-03' => isset($idx['ngHeaderActualsDm2'][$month])
                ? round((float) $idx['ngHeaderActualsDm2'][$month], 0)
                : null,
            'PRD-04' => (function () use ($idx, $month, $kpi) {
                $claim = $idx['customerClaimByMonth'][$month] ?? null;
                if ($claim !== null) {
                    $unit = strtolower(trim((string) $kpi->unit));
                    if (str_contains($unit, 'dm')) {
                        return round((float) $claim['claim_dm'], 2);
                    }
                    if ($unit === '%') {
                        return $claim['delivery_dm'] > 0
                            ? round(($claim['claim_dm'] / $claim['delivery_dm']) * 100, 2)
                            : null;
                    }

                    return round((float) $claim['claim_ppm'], 2);
                }

                $retDm2 = (float) ($idx['returnsByMonth']->get($month) ?? collect())->sum('quantity_dm2');
                $sjDm2 = (float) ($idx['sjByMonth']->get($month) ?? collect())->sum('quantity_dm2');

                return $sjDm2 > 0 ? round(($retDm2 / $sjDm2) * 100, 2) : null;
            })(),
            'PRD-05' => $monthMetrics->isNotEmpty() ? round((float) $monthMetrics->avg('qcpc_overall_pct'), 1) : null,
            'PRD-06' => (function () use ($monthMetrics, $kpi) {
                // Rasio konsumsi chemical actual vs standard berdasarkan kepatuhan chemical ERP
                $chemPct = $monthMetrics->isNotEmpty() ? (float) $monthMetrics->avg('qcpc_chem_pct') : 0.0;
                $std = (float) ($kpi->default_target ?: 0.85);

                return $chemPct > 0 ? round($std * (100.0 / max(50.0, $chemPct)), 2) : null;
            })(),
            'PRD-07' => $monthMetrics->isNotEmpty() ? round((float) $monthMetrics->avg(fn ($m) => $m->forecast_dmh > 0 ? ($m->realisasi_dmh / $m->forecast_dmh) * 100 : 0), 1) : null,
            'PRD-08' => ($idx['fiveS']->get($month) ?? collect())->isNotEmpty() ? round((float) $idx['fiveS']->get($month)->avg('avg_score'), 1) : null,
            'PRD-09' => ($idx['safety']->get($month) ?? collect())->isNotEmpty() ? round((float) $idx['safety']->get($month)->avg('safety_score_pct'), 1) : null,
            'PRD-10' => ($validSug = ($idx['suggestions']->get($month) ?? collect())->whereIn('status', ['Approved', 'Implemented']))->isNotEmpty() ? (float) $validSug->sum('idea_count') : null,
            default => null,
        };
    }

    private function normalizeWeights(Collection $kpis): array
    {
        if ($kpis->isEmpty()) {
            return [];
        }

        $rawTotal = (float) $kpis->sum(fn (Kpi $k) => max(0.0, (float) $k->weight));
        $weights = [];

        if ($rawTotal > 0.0) {
            foreach ($kpis as $k) {
                $w = max(0.0, (float) $k->weight);
                $weights[$k->id] = round(($w / $rawTotal) * 100.0, 2);
            }
        } else {
            $equal = round(100.0 / $kpis->count(), 2);
            foreach ($kpis as $k) {
                $weights[$k->id] = $equal;
            }
        }

        $diff = round(100.0 - array_sum($weights), 2);
        if ($diff !== 0.0) {
            $maxId = array_keys($weights, max($weights))[0] ?? null;
            if ($maxId !== null) {
                $weights[$maxId] = round($weights[$maxId] + $diff, 2);
            }
        }

        return $weights;
    }

    private function isMissed(string $polarity, ?float $target, ?float $actual): bool
    {
        if ($target === null || $actual === null) {
            return false;
        }

        return $polarity === 'min' ? $actual > $target : $actual < $target;
    }
}
