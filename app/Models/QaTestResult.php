<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil uji QA dengan verdict (pass/fail).
 */
class QaTestResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_test_schedule_id', 'verdict', 'white_rust_before', 'red_rust_before',
        'actual_hours', 'measured_mikron', 'min_required_mikron', 'notes',
        'report_data', 'illustration_72h_path', 'illustration_240h_path',
    ];

    protected $casts = [
        'verdict' => 'string',
        'white_rust_before' => 'boolean',
        'red_rust_before' => 'boolean',
        'actual_hours' => 'integer',
        'measured_mikron' => 'decimal:2',
        'min_required_mikron' => 'decimal:2',
        'report_data' => 'array',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(QaTestSchedule::class, 'qa_test_schedule_id');
    }

    public function scopePass($query)
    {
        return $query->where('verdict', 'pass');
    }

    public function scopeFail($query)
    {
        return $query->where('verdict', 'fail');
    }
}
