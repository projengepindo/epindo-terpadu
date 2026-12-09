<?php

namespace App\Models;

use App\Enums\Polarity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Kpi extends Model
{
    use HasFactory;

    protected $fillable = [
        'department_id', 'production_line_id', 'code', 'name', 'description', 'perspective', 'unit', 'polarity',
        'weight', 'default_target', 'cap_percent', 'frequency', 'data_source',
        'formula_note', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'polarity' => Polarity::class,
        'weight' => 'decimal:2',
        'default_target' => 'decimal:4',
        'cap_percent' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function erpMapping(): HasOne
    {
        return $this->hasOne(ErpMetricMapping::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(KpiTarget::class);
    }

    public function actuals(): HasMany
    {
        return $this->hasMany(KpiActual::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function targetFor(KpiPeriod|int|null $period): ?float
    {
        $periodId = $period instanceof KpiPeriod ? $period->id : $period;

        $target = $periodId
            ? $this->targets()->where('kpi_period_id', $periodId)->value('target_value')
            : null;

        if ($target === null) {
            $target = $this->default_target;
        }

        return $target === null ? null : (float) $target;
    }

    public function actualFor(KpiPeriod|int|null $period): ?KpiActual
    {
        $periodId = $period instanceof KpiPeriod ? $period->id : $period;

        if (! $periodId) {
            return null;
        }

        return $this->actuals()->where('kpi_period_id', $periodId)->first();
    }

    public function perspectiveLabel(): string
    {
        return config('kpi.perspectives')[$this->perspective] ?? $this->perspective;
    }

    public function weightPercent(): float
    {
        return (float) $this->weight;
    }
}
