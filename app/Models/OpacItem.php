<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'opac_plan_id',
    'sort_order',
    'section_code',
    'is_header_row',
    'production_line',
    'theme',
    'sub_note',
    'unit_type',
    'decimals',
    'direction',
    'prev_year_achievement',
    'target_year_achievement',
    'target_year_extra',
    'monthly_targets',
    'monthly_actuals',
])]
class OpacItem extends Model
{
    protected function casts(): array
    {
        return [
            'is_header_row' => 'boolean',
            'decimals' => 'integer',
            'prev_year_achievement' => 'float',
            'target_year_achievement' => 'float',
            'target_year_extra' => 'float',
            'monthly_targets' => 'array',
            'monthly_actuals' => 'array',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(OpacPlan::class, 'opac_plan_id');
    }

    public function targetForMonth(int $month): ?float
    {
        $val = $this->monthly_targets[(string) $month] ?? null;

        return ($val === null || $val === '') ? null : (float) $val;
    }

    public function actualForMonth(int $month): ?float
    {
        $val = $this->monthly_actuals[(string) $month] ?? null;

        return ($val === null || $val === '') ? null : (float) $val;
    }

    public function isAlertMonth(int $month): bool
    {
        $target = $this->targetForMonth($month);
        $actual = $this->actualForMonth($month);

        if ($target === null || $actual === null) {
            return false;
        }

        if ($this->direction === 'lower_better') {
            return $actual > $target;
        }

        return $actual < $target;
    }

    public function formatValue(?float $val): string
    {
        if ($val === null) {
            return '';
        }

        $formatted = number_format($val, $this->decimals, ',', '.');

        return $this->unit_type === 'percent' ? $formatted.'%' : $formatted;
    }
}
