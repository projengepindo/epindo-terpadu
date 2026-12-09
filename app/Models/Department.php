<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'division_id', 'code', 'name', 'head_name', 'description', 'sort_order', 'is_active',
        'sales_target_annual',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'sales_target_annual' => 'decimal:2',
    ];

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function kpis(): HasMany
    {
        return $this->hasMany(Kpi::class)->orderBy('sort_order')->orderBy('code');
    }

    public function salesTargetsMonthly(): HasMany
    {
        return $this->hasMany(SalesTargetMonthly::class)
            ->orderBy('year')->orderBy('month');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function totalWeight(): float
    {
        return (float) $this->kpis()->where('is_active', true)->sum('weight');
    }
}
