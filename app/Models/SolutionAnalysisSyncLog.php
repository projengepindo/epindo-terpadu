<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'solution_analysis_schedule_id',
    'erp_table',
    'erp_line_code',
    'data_date',
    'status',
    'records_read',
    'records_synced',
    'records_failed',
    'error_details',
    'synced_at',
])]
class SolutionAnalysisSyncLog extends Model
{
    protected function casts(): array
    {
        return [
            'data_date' => 'date',
            'error_details' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(SolutionAnalysisSchedule::class, 'solution_analysis_schedule_id');
    }
}