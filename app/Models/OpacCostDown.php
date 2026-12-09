<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'opac_plan_id',
    'month',
    'line',
    'category',
    'title',
    'saving_juta',
    'pic_name',
    'notes',
    'created_by',
])]
class OpacCostDown extends Model
{
    protected function casts(): array
    {
        return ['saving_juta' => 'float'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(OpacPlan::class, 'opac_plan_id');
    }
}
