<?php

namespace App\Services;

use App\Enums\ActualStatus;
use App\Models\Department;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use Illuminate\Support\Collection;

class KpiScoringService
{
    public function achievement(Kpi $kpi, ?float $target, ?float $actual): ?float
    {
        if ($target === null || $actual === null) {
            return null;
        }

        return max(0.0, $kpi->polarity->achievement($target, $actual));
    }

    public function score(Kpi $kpi, ?float $achievement): ?float
    {
        if ($achievement === null) {
            return null;
        }

        $capPercent = $kpi->cap_percent !== null
            ? (float) $kpi->cap_percent
            : (float) config('kpi.default_cap_percent', 120);
        $cap = $capPercent / 100;

        return round((float) $kpi->weight * min($achievement, $cap), 2);
    }

    public function grade(float $score): array
    {
        foreach (config('kpi.grades') as $grade) {
            if ($score >= $grade['min']) {
                return $grade;
            }
        }

        return ['min' => 0, 'label' => 'E', 'name' => 'Kritis', 'color' => 'rose'];
    }

    /**
     * Evaluasi satu KPI pada satu periode.
     */
    public function evaluate(Kpi $kpi, KpiPeriod $period, ?KpiActual $actual = null): array
    {
        $actual ??= $kpi->relationLoaded('actuals')
            ? $kpi->actuals->first()
            : $kpi->actualFor($period);

        $target = $kpi->relationLoaded('targets')
            ? (($t = $kpi->targets->first()) ? (float) $t->target_value : ($kpi->default_target !== null ? (float) $kpi->default_target : null))
            : $kpi->targetFor($period);

        $value = $actual?->actual_value !== null ? (float) $actual->actual_value : null;
        $achievement = $this->achievement($kpi, $target, $value);

        return [
            'kpi' => $kpi,
            'actual' => $actual,
            'target' => $target,
            'value' => $value,
            'achievement' => $achievement,
            'achievement_percent' => $achievement === null ? null : round($achievement * 100, 2),
            'score' => $this->score($kpi, $achievement),
            'weight' => (float) $kpi->weight,
            'status' => $actual?->status,
            'source' => $actual?->source,
            'has_value' => $value !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function departmentSummary(Department $department, KpiPeriod $period): array
    {
        $kpis = $department->kpis()
            ->where('is_active', true)
            ->with([
                'productionLine',
                'targets' => fn ($q) => $q->where('kpi_period_id', $period->id),
                'actuals' => fn ($q) => $q->where('kpi_period_id', $period->id),
            ])
            ->get();

        $items = $kpis->map(fn (Kpi $kpi) => $this->evaluate($kpi, $period))->values();

        return $this->summarize($department, $period, $items);
    }

    /**
     * @return array<string, mixed>
     */
    public function divisionSummary(Division $division, KpiPeriod $period): array
    {
        $departments = $division->departments()->where('is_active', true)->get()
            ->map(fn (Department $department) => $this->departmentSummary($department, $period));

        $scored = $departments->filter(fn ($d) => $d['filled_count'] > 0);

        $score = $scored->isEmpty() ? 0.0 : round($scored->avg('score'), 2);
        $approvedScore = $scored->isEmpty() ? 0.0 : round($scored->avg('approved_score'), 2);

        return [
            'division' => $division,
            'departments' => $departments,
            'score' => $score,
            'approved_score' => $approvedScore,
            'grade' => $this->grade($approvedScore > 0 ? $approvedScore : $score),
            'kpi_count' => $departments->sum('kpi_count'),
            'filled_count' => $departments->sum('filled_count'),
            'approved_count' => $departments->sum('approved_count'),
            'submitted_count' => $departments->sum('submitted_count'),
            'weight_covered' => $departments->isEmpty() ? 0.0 : round($departments->avg('weight_covered'), 2),
        ];
    }

    /**
     * Ringkasan seluruh perusahaan untuk satu periode.
     *
     * @return array<string, mixed>
     */
    public function companySummary(KpiPeriod $period, ?Collection $divisions = null): array
    {
        $divisions ??= Division::active()->ordered()->get();

        $summaries = $divisions->map(fn (Division $division) => $this->divisionSummary($division, $period));
        $scored = $summaries->filter(fn ($d) => $d['filled_count'] > 0);

        $score = $scored->isEmpty() ? 0.0 : round($scored->avg('score'), 2);
        $approvedScore = $scored->isEmpty() ? 0.0 : round($scored->avg('approved_score'), 2);

        return [
            'period' => $period,
            'divisions' => $summaries,
            'score' => $score,
            'approved_score' => $approvedScore,
            'grade' => $this->grade($approvedScore > 0 ? $approvedScore : $score),
            'kpi_count' => $summaries->sum('kpi_count'),
            'filled_count' => $summaries->sum('filled_count'),
            'approved_count' => $summaries->sum('approved_count'),
            'submitted_count' => $summaries->sum('submitted_count'),
            'completion' => $summaries->sum('kpi_count') > 0
                ? round($summaries->sum('filled_count') / $summaries->sum('kpi_count') * 100, 1)
                : 0.0,
        ];
    }

    /**
     * Tren skor perusahaan beberapa periode terakhir.
     *
     * @return array<int, array{label: string, score: float, approved_score: float}>
     */
    public function companyTrend(int $months = 6): array
    {
        $periods = KpiPeriod::orderByDesc('year')->orderByDesc('month')->limit($months)->get()->reverse();

        return $periods->map(function (KpiPeriod $period) {
            $summary = $this->companySummary($period);

            return [
                'label' => $period->short_label,
                'score' => $summary['score'],
                'approved_score' => $summary['approved_score'],
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    protected function summarize(Department $department, KpiPeriod $period, Collection $items): array
    {
        $filled = $items->where('has_value', true);
        $approved = $filled->filter(fn ($i) => $i['status'] === ActualStatus::Approved);

        $score = round($filled->sum(fn ($i) => (float) $i['score']), 2);
        $approvedScore = round($approved->sum(fn ($i) => (float) $i['score']), 2);

        return [
            'department' => $department,
            'period' => $period,
            'items' => $items,
            'score' => $score,
            'approved_score' => $approvedScore,
            'grade' => $this->grade($approved->isNotEmpty() ? $approvedScore : $score),
            'kpi_count' => $items->count(),
            'filled_count' => $filled->count(),
            'approved_count' => $approved->count(),
            'submitted_count' => $filled->filter(fn ($i) => $i['status'] === ActualStatus::Submitted)->count(),
            'rejected_count' => $filled->filter(fn ($i) => $i['status'] === ActualStatus::Rejected)->count(),
            'draft_count' => $filled->filter(fn ($i) => $i['status'] === ActualStatus::Draft)->count(),
            'weight_total' => round($items->sum('weight'), 2),
            'weight_covered' => round($filled->sum('weight'), 2),
            'completion' => $items->count() > 0 ? round($filled->count() / $items->count() * 100, 1) : 0.0,
        ];
    }
}
