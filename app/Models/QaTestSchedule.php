<?php

namespace App\Models;

use App\Enums\Role;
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
        'document_no', 'qa_program_id', 'line_code', 'qa_color_group_id', 'part_id', 'part_name',
        'test_date', 'due_date', 'status', 'started_at', 'executed_at', 'executed_by',
        'approval_status', 'approved_by', 'approved_at', 'is_locked', 'notes',
    ];

    protected $casts = [
        'test_date' => 'date',
        'due_date' => 'date',
        'started_at' => 'datetime',
        'executed_at' => 'datetime',
        'approved_at' => 'datetime',
        'is_locked' => 'boolean',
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

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApprovedLocked(): bool
    {
        return (bool) $this->is_locked || $this->approval_status === 'approved';
    }

    public function canBeEditedBy(?User $user): bool
    {
        if (! $user || ! $user->is_active || $user->hasRole(Role::Viewer->value)) {
            return false;
        }
        if ($this->isApprovedLocked()) {
            return $user->isSuperAdmin();
        }

        return true;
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
