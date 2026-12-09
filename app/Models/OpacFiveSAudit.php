<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'opac_plan_id',
    'month',
    'line',
    'seiri',
    'seiton',
    'seiso',
    'seiketsu',
    'shitsuke',
    'avg_score',
    'auditor_name',
    'findings',
    'created_by',
])]
class OpacFiveSAudit extends Model
{
    protected function casts(): array
    {
        return [
            'seiri' => 'float',
            'seiton' => 'float',
            'seiso' => 'float',
            'seiketsu' => 'float',
            'shitsuke' => 'float',
            'avg_score' => 'float',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(OpacPlan::class, 'opac_plan_id');
    }
}
