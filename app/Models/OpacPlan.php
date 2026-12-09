<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'year',
    'form_code',
    'revision',
    'period_label',
    'division',
    'page_label',
    'vision',
    'diketahui_name',
    'diketahui_title',
    'disetujui_name',
    'disetujui_title',
    'diperiksa_name',
    'diperiksa_title',
    'dibuat_name',
    'dibuat_title',
    'policy_text',
    'current_condition_text',
    'challenge_text',
    'planned_hours_per_month',
    'active_headcount',
    'last_synced_at',
])]
class OpacPlan extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'planned_hours_per_month' => 'float',
            'active_headcount' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OpacItem::class)->orderBy('sort_order');
    }

    public function costDowns(): HasMany
    {
        return $this->hasMany(OpacCostDown::class)->orderBy('month')->orderByDesc('id');
    }

    public function fiveSAudits(): HasMany
    {
        return $this->hasMany(OpacFiveSAudit::class)->orderBy('month')->orderBy('line');
    }

    public function safetyRecords(): HasMany
    {
        return $this->hasMany(OpacSafetyRecord::class)->orderBy('month')->orderBy('line');
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(OpacSuggestion::class)->orderBy('month')->orderByDesc('id');
    }
}
