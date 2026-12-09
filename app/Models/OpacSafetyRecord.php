<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'opac_plan_id',
    'month',
    'line',
    'work_days',
    'incidents_count',
    'near_miss_count',
    'apd_compliance_pct',
    'safety_score_pct',
    'pic_name',
    'notes',
    'created_by',
])]
class OpacSafetyRecord extends Model
{
    protected function casts(): array
    {
        return [
            'apd_compliance_pct' => 'float',
            'safety_score_pct' => 'float',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(OpacPlan::class, 'opac_plan_id');
    }
}
