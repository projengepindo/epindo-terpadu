<?php

namespace App\Services\EngAi;

use App\Models\EngAiDocument;
use App\Models\LoadingShift;
use App\Models\MasterLineMetric;
use App\Models\ProductionDailyReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class InternalIndexer
{
    protected CarbonImmutable $runAt;

    public function __construct()
    {
        $this->runAt = CarbonImmutable::now();
    }

    public function indexAll(?string $line = null, int $months = 6, bool $prune = false): array
    {
        $stats = [
            'qcpc' => $this->indexQcpc($line, $months),
            'loading' => $this->indexLoading($line, $months),
            'daily' => $this->indexDailyReports($line, $months),
        ];

        if ($prune) {
            $stats['pruned'] = EngAiDocument::query()
                ->whereIn('source_type', ['qcpc', 'loading', 'daily'])
                ->where('indexed_at', '<', $this->runAt)
                ->delete();
        }

        $stats['total_documents'] = EngAiDocument::query()->count();

        return $stats;
    }

    protected function fromDate(int $months): CarbonImmutable
    {
        return CarbonImmutable::now()->subMonths(max(1, $months))->startOfMonth();
    }

    protected function store(string $type, string $sourcePath, string $title, string $content, array $metadata, float $credibility): int
    {
        $metadata['content_hash'] = md5($content);

        $existing = EngAiDocument::query()->where('source_path', $sourcePath)->first();

        if ($existing && (string) $existing->content === $content) {
            $previous = (array) $existing->metadata;

            foreach (['embedded_at', 'embedded_hash'] as $key) {
                if (filled($previous[$key] ?? null)) {
                    $metadata[$key] = $previous[$key];
                }
            }
        }

        EngAiDocument::query()->updateOrCreate(
            ['source_path' => $sourcePath],
            [
                'source_type' => $type,
                'title' => $title,
                'content' => $content,
                'metadata' => $metadata,
                'language' => 'id',
                'credibility' => $credibility,
                'indexed_at' => $this->runAt,
            ]
        );

        return 1;
    }

    public function indexQcpc(?string $line = null, int $months = 6): int
    {
        $from = $this->fromDate($months);
        $count = 0;

        MasterLineMetric::query()
            ->when($line, fn ($query) => $query->where('line', $line))
            ->where(function ($query) use ($from) {
                $query->where('year', '>', $from->year)
                    ->orWhere(function ($inner) use ($from) {
                        $inner->where('year', $from->year)->where('month', '>=', $from->month);
                    });
            })
            ->orderBy('year')
            ->orderBy('month')
            ->chunk(50, function (Collection $rows) use (&$count) {
                foreach ($rows as $row) {
                    $period = $this->periodLabel((int) $row->year, (int) $row->month);

                    $count += $this->store(
                        'qcpc',
                        'qcpc:'.$period.':'.$row->line,
                        'QCPC '.$row->line.' '.$period,
                        $this->qcpcContent($row, $period),
                        [
                            'line' => $row->line,
                            'period' => $period,
                            'year' => (int) $row->year,
                            'month' => (int) $row->month,
                            'table' => 'master_line_metrics',
                        ],
                        0.92
                    );
                }
            });

        return $count;
    }

    protected function qcpcContent(MasterLineMetric $row, string $period): string
    {
        $lines = [];
        $lines[] = 'Ringkasan QCPC line '.$row->line.' periode '.$period.'.';
        $lines[] = 'Kepatuhan QCPC keseluruhan '.$this->num($row->qcpc_overall_pct).' persen.';
        $lines[] = 'Pengecekan kimia '.$row->qcpc_chem_checks.' kali, OK '.$row->qcpc_chem_ok.' ('.$this->num($row->qcpc_chem_pct).' persen).';
        $lines[] = 'Pengecekan pH '.$row->qcpc_ph_checks.' kali, OK '.$row->qcpc_ph_ok.' ('.$this->num($row->qcpc_ph_pct).' persen).';
        $lines[] = 'Pengecekan suhu '.$row->qcpc_temp_checks.' kali, OK '.$row->qcpc_temp_ok.' ('.$this->num($row->qcpc_temp_pct).' persen).';
        $lines[] = 'Pengecekan ampere '.$row->qcpc_amp_checks.' kali, OK '.$row->qcpc_amp_ok.' ('.$this->num($row->qcpc_amp_pct).' persen).';
        $lines[] = 'Efisiensi kapasitas '.$this->num($row->capacity_efficiency_pct).' persen, realisasi '.$this->num($row->realisasi_dmh).' DM per jam terhadap target '.$this->num($row->forecast_dmh).' DM per jam.';

        foreach ($this->violations($row) as $index => $violation) {
            $lines[] = 'Pelanggaran '.($index + 1).': proses '.($violation['process'] ?? '-').', parameter '.($violation['parameter'] ?? $violation['category'] ?? '-').', standar '.($violation['standard'] ?? '-').', aktual '.($violation['actual'] ?? '-').', out of spec '.($violation['oos'] ?? '-').' dari '.($violation['total'] ?? '-').' pengecekan, dampak '.($violation['impact'] ?? '-').'.';
        }

        return implode(PHP_EOL, $lines);
    }

    protected function violations(MasterLineMetric $row): array
    {
        $violations = $row->qcpc_top_violations;

        if (is_string($violations)) {
            $violations = json_decode($violations, true);
        }

        return is_array($violations) ? $violations : [];
    }

    protected function num($value, int $decimals = 1): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        $formatted = number_format((float) $value, $decimals, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    protected function periodLabel(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }

    public function indexLoading(?string $line = null, int $months = 6): int
    {
        $from = $this->fromDate($months);
        $count = 0;

        $shifts = LoadingShift::query()
            ->when($line, fn ($query) => $query->where('line', $line))
            ->where('shift_date', '>=', $from->toDateString())
            ->get([
                'line', 'shift_date', 'target_dm', 'hasil_loading_dm',
                'inspeksi_total_dm', 'inspeksi_ng_dm', 'ng_pct',
                'planning_match_pct', 'unplanned_pct',
                'catatan_loading', 'catatan_inspeksi', 'catatan_planning',
            ]);

        $groups = $shifts->groupBy(fn ($shift) => $shift->line.'|'.$shift->shift_date->format('Y-m'));

        foreach ($groups as $key => $group) {
            $lineCode = $group->first()->line;
            $period = $group->first()->shift_date->format('Y-m');
            $target = (float) $group->sum('target_dm');
            $loading = (float) $group->sum('hasil_loading_dm');
            $inspected = (float) $group->sum('inspeksi_total_dm');
            $ng = (float) $group->sum('inspeksi_ng_dm');
            $ngPct = $inspected > 0 ? $ng / $inspected * 100 : 0.0;

            $notes = $group
                ->flatMap(fn ($shift) => [$shift->catatan_loading, $shift->catatan_inspeksi, $shift->catatan_planning])
                ->filter(fn ($note) => filled($note))
                ->unique()
                ->take(5)
                ->values();

            $lines = [];
            $lines[] = 'Ringkasan loading line '.$lineCode.' periode '.$period.'.';
            $lines[] = 'Jumlah shift '.$group->count().', target '.$this->num($target, 0).' DM, hasil loading '.$this->num($loading, 0).' DM.';
            $lines[] = 'Inspeksi '.$this->num($inspected, 0).' DM, NG '.$this->num($ng, 0).' DM ('.$this->num($ngPct).' persen).';
            $lines[] = 'Rata-rata kecocokan planning '.$this->num((float) $group->avg('planning_match_pct')).' persen, unplanned '.$this->num((float) $group->avg('unplanned_pct')).' persen.';

            foreach ($notes as $note) {
                $lines[] = 'Catatan operator: '.$note;
            }

            $count += $this->store(
                'loading',
                'loading:'.$key,
                'Loading '.$lineCode.' '.$period,
                implode(PHP_EOL, $lines),
                [
                    'line' => $lineCode,
                    'period' => $period,
                    'shifts' => $group->count(),
                    'table' => 'loading_shifts',
                ],
                0.78
            );
        }

        return $count;
    }

    public function indexDailyReports(?string $line = null, int $months = 6): int
    {
        $from = $this->fromDate($months);
        $count = 0;

        ProductionDailyReport::query()
            ->when($line, fn ($query) => $query->where('line', $line))
            ->where('report_date', '>=', $from->toDateString())
            ->with(['parameters', 'chemicals'])
            ->orderBy('report_date')
            ->chunk(100, function (Collection $reports) use (&$count) {
                foreach ($reports as $report) {
                    $count += $this->store(
                        'daily',
                        'daily:'.$report->line.':'.$report->report_date->format('Y-m-d').':'.$report->shift_code,
                        'Laporan harian '.$report->line.' '.$report->report_date->format('Y-m-d'),
                        $this->dailyContent($report),
                        [
                            'line' => $report->line,
                            'period' => $report->report_date->format('Y-m'),
                            'date' => $report->report_date->format('Y-m-d'),
                            'shift' => $report->shift_code,
                            'table' => 'production_daily_reports',
                        ],
                        0.86
                    );
                }
            });

        return $count;
    }

    protected function dailyContent(ProductionDailyReport $report): string
    {
        $lines = [];
        $lines[] = 'Laporan harian produksi line '.$report->line.' tanggal '.$report->report_date->format('Y-m-d').' shift '.$report->shift_code.'.';
        $lines[] = 'Planning '.$this->num($report->planning_dm, 0).' DM, aktual '.$this->num($report->actual_dm, 0).' DM, pencapaian '.$this->num($report->planningAchievementPct()).' persen.';
        $lines[] = 'Inspeksi '.$this->num($report->inspection_dm, 0).' DM, NG '.$this->num($report->ng_dm, 0).' DM ('.$this->num($report->ng_pct).' persen).';
        $lines[] = 'Produktivitas '.$this->num($report->productivity_dmh).' DM per jam terhadap target '.$this->num($report->productivity_target).'.';
        $lines[] = 'Kepatuhan kimia '.$this->num($report->chemical_compliance_pct).' persen, kepatuhan parameter '.$this->num($report->parameter_compliance_pct).' persen.';

        foreach ($report->parameters as $parameter) {
            if (strtolower((string) $parameter->status) === 'ok') {
                continue;
            }

            $lines[] = 'Parameter '.$parameter->parameter.' aktual '.$this->num($parameter->actual_value).' '.$parameter->unit.' (standar '.$this->num($parameter->std_min).' sampai '.$this->num($parameter->std_max).'), status '.($parameter->status ?? '-').'.';
        }

        foreach ($report->chemicals as $chemical) {
            if (strtolower((string) $chemical->status) === 'ok') {
                continue;
            }

            $lines[] = 'Kimia '.$chemical->chemical.' proses '.$chemical->process.' aktual '.$this->num($chemical->actual_value).' '.$chemical->unit.' (standar '.$this->num($chemical->std_min).' sampai '.$this->num($chemical->std_max).'), status '.($chemical->status ?? '-').'.';
        }

        foreach (['chemical_note', 'parameter_note', 'notes'] as $field) {
            if (filled($report->{$field})) {
                $lines[] = 'Catatan '.$field.': '.$report->{$field};
            }
        }

        return implode(PHP_EOL, $lines);
    }
}
