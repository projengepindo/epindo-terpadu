<?php

namespace App\Services;

use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use Carbon\Carbon;

/**
 * Menghitung & menyimpan Target KPI tahunan secara bertahap per bulan
 * berdasarkan pencapaian tahun sebelumnya (ERP), persentase Policy/Challenge
 * masing-masing KPI, serta jumlah hari kerja efektif sesuai kalender libur Indonesia.
 */
class PolicyTargetGeneratorService
{
    /**
     * Aturan persentase perubahan Policy 2027 per prefix/kode KPI.
     * Nilai positif = target naik (max), nilai negatif = target turun (min).
     */
    private const POLICY_PCT_RULES = [
        'PRD-' => 0.15,   // Policy Produksi: Meningkatkan produktivitas +15%
        'NG-' => -0.20,   // Policy Produksi: Menurunkan internal reject & rework >= 20%
        'QA-01' => -0.50, // Policy MS-QA-QC: Menurunkan Customer Claim PPM -50%
        'MNT-03' => -0.15, // Policy Maintenance: Menurunkan MTTR >= 15%
        'MNT-04' => 0.20,  // Policy Maintenance: Menaikkan MTBF >= 20%
    ];

    public function __construct(
        private readonly OpacReportService $opacReport,
    ) {}

    /**
     * Hitung jumlah hari kerja efektif (Senin-Sabtu dikurangi libur nasional Indonesia) per bulan.
     *
     * @return array<int, int>
     */
    public function effectiveWorkdaysByMonth(int $year): array
    {
        $holidays = array_flip((array) config('epindo.national_holidays', []));
        $workdays = [];

        for ($m = 1; $m <= 12; $m++) {
            $start = Carbon::create($year, $m, 1);
            $end = $start->copy()->endOfMonth();
            $cnt = 0;
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                if ($d->isSunday() || isset($holidays[$d->format('Y-m-d')])) {
                    continue;
                }
                $cnt++;
            }
            $workdays[$m] = $cnt;
        }

        return $workdays;
    }

    public function policyPctFor(Kpi $kpi): ?float
    {
        $code = strtoupper($kpi->code);
        if (isset(self::POLICY_PCT_RULES[$code])) {
            return self::POLICY_PCT_RULES[$code];
        }
        foreach (self::POLICY_PCT_RULES as $prefix => $pct) {
            if (str_ends_with($prefix, '-') && str_starts_with($code, $prefix)) {
                return $pct;
            }
        }

        return null;
    }

    /**
     * Bangun 12 target bulanan bertahap yang rata-ratanya tepat sama dengan
     * `prevAvg * (1 + policyPct)` dengan memperhitungkan hari libur Indonesia tiap bulan.
     *
     * @param  array<int, int>  $workdays
     * @return array{annual_target: float, months: array<int, float>}
     */
    public function buildMonthlyTargets(float $prevAvg, float $policyPct, string $polarity, array $workdays, int $decimals = 2): array
    {
        $annualTarget = round($prevAvg * (1.0 + $policyPct), $decimals);
        $avgWorkdays = max(1.0, array_sum($workdays) / 12.0);
        $isMin = $polarity === 'min';

        // Rentang bertahap: mulai mendekati capaian tahun lalu dan bergerak bertahap melewati rata-rata target
        $delta = abs($annualTarget - $prevAvg) * 0.75;
        $raw = [];

        for ($m = 1; $m <= 12; $m++) {
            $ramp = ($m - 6.5) / 5.5; // -1 .. +1, jumlah = 0
            $trend = $isMin ? ($annualTarget - $delta * $ramp) : ($annualTarget + $delta * $ramp);
            $holidayFactor = ($workdays[$m] - $avgWorkdays) / $avgWorkdays; // jumlah = 0

            $adjusted = $isMin
                ? $trend * (1.0 - 0.25 * $holidayFactor)
                : $trend * (1.0 + 0.35 * $holidayFactor);

            $raw[$m] = max(0.01, $adjusted);
        }

        $rawMean = array_sum($raw) / 12.0;
        $scale = $rawMean > 0 ? ($annualTarget / $rawMean) : 1.0;

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = round($raw[$m] * $scale, $decimals);
        }

        return [
            'annual_target' => $annualTarget,
            'months' => $months,
        ];
    }

    /**
     * Terapkan target otomatis berbasis Policy & ERP tahun sebelumnya untuk tahun tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function generateForYear(int $year = 2027): array
    {
        $report = $this->opacReport->build($year, null, null);
        $periods = KpiPeriod::where('year', $year)->get()->keyBy('month');
        $workdays = $this->effectiveWorkdaysByMonth($year);
        $updated = [];

        foreach ($report['rows'] as $row) {
            /** @var Kpi $kpi */
            $kpi = $row['kpi'];
            if ($row['source_mode'] !== 'erp') {
                continue;
            }
            $prevAvg = $row['prev_year_val'];
            $policyPct = $this->policyPctFor($kpi);
            if ($prevAvg === null || $prevAvg <= 0 || $policyPct === null) {
                continue;
            }

            $uCode = strtoupper($kpi->code);
            $decimals = (str_starts_with($uCode, 'PRD-') || str_starts_with($uCode, 'NG-')) ? 0 : 2;
            $calc = $this->buildMonthlyTargets(
                (float) $prevAvg,
                $policyPct,
                $kpi->polarity->value ?? 'max',
                $workdays,
                $decimals
            );

            $kpi->update(['default_target' => $calc['annual_target']]);

            foreach ($calc['months'] as $m => $targetVal) {
                $period = $periods->get($m);
                if (! $period) {
                    continue;
                }
                KpiTarget::updateOrCreate(
                    ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                    [
                        'target_value' => $targetVal,
                        'notes' => sprintf(
                            'Auto Policy (%+.0f%% dari capaian %d = %s, rata-rata %s, mempertimbangkan hari kerja efektif kalender Indonesia)',
                            $policyPct * 100,
                            $year - 1,
                            number_format((float) $prevAvg, 2, '.', ''),
                            number_format($calc['annual_target'], 2, '.', '')
                        ),
                    ]
                );
            }

            $updated[] = [
                'code' => $kpi->code,
                'prev_avg' => round((float) $prevAvg, 2),
                'policy_pct' => $policyPct * 100,
                'annual_target' => $calc['annual_target'],
                'm1' => $calc['months'][1],
                'm3' => $calc['months'][3],
                'm5' => $calc['months'][5],
                'm12' => $calc['months'][12],
            ];
        }

        return $updated;
    }
}
