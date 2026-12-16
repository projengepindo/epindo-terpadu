<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'solution_analysis_schedule_id',
    'erp_table',
    'erp_column',
    'erp_line_code',
    'transform_type',
    'transform_expression',
    'is_primary',
    'notes',
])]
class SolutionAnalysisErpMapping extends Model
{
    protected $table = 'solution_analysis_erp_mapping';

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(SolutionAnalysisSchedule::class, 'solution_analysis_schedule_id');
    }
}