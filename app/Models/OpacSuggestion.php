<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'opac_plan_id',
    'month',
    'line',
    'employee_name',
    'submitter_name', // alias kompatibilitas untuk employee_name
    'title',
    'category',
    'idea_count',
    'status',
    'benefit_summary',
    'created_by',
])]
class OpacSuggestion extends Model
{
    public function setSubmitterNameAttribute(?string $value): void
    {
        if (blank($this->attributes['employee_name'] ?? null)) {
            $this->attributes['employee_name'] = $value;
        }
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(OpacPlan::class, 'opac_plan_id');
    }
}
