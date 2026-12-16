<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'solution_analysis_schedule_id',
    'test_date',
    'shift',
    'parameter',
    'erp_analisa_id',
    'status',
    'actual_value',
    'verdict',
    'notes',
    'executed_at',
    'executed_by',
    'verified_by',
    'verified_at',
])]
class SolutionAnalysisItem extends Model
{
    protected function casts(): array
    {
        return [
            'test_date' => 'date',
            'actual_value' => 'float',
            'executed_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(SolutionAnalysisSchedule::class, 'solution_analysis_schedule_id');
    }

    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeDone($query)
    {
        return $query->where('status', 'done');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'pending')->where('test_date', '<', today());
    }
}