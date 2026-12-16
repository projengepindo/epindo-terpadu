<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Jadwal eksekusi uji QA yang di-generate oleh generator.
 */
class QaTestSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_program_id', 'line_code', 'qa_color_group_id', 'part_id', 'part_name',
        'test_date', 'due_date', 'status', 'executed_at', 'executed_by', 'notes',
    ];

    protected $casts = [
        'test_date' => 'date',
        'due_date' => 'date',
        'executed_at' => 'datetime',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(QaProgram::class, 'qa_program_id');
    }

    public function colorGroup(): BelongsTo
    {
        return $this->belongsTo(QaColorGroup::class, 'qa_color_group_id');
    }

    public function executedBy()
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function result(): HasOne
    {
        return $this->hasOne(QaTestResult::class, 'qa_test_schedule_id');
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }

    public function scopeDone($query)
    {
        return $query->where('status', 'done');
    }

    public function scopeSkipped($query)
    {
        return $query->where('status', 'skipped');
    }

    public function scopeDueBetween($query, $from, $to)
    {
        return $query->whereBetween('due_date', [$from, $to]);
    }
}
