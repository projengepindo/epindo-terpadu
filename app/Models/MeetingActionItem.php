<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingActionItem extends Model
{
    protected $fillable = [
        'meeting_audit_id',
        'item_no',
        'topic_or_clause',
        'category',
        'action_plan',
        'department_id',
        'pic_user_id',
        'pic_name',
        'due_date',
        'status',
        'progress_pct',
        'closing_notes',
        'evidence_path',
        'closed_at',
        'closed_by',
    ];

    protected $casts = [
        'due_date' => 'date',
        'closed_at' => 'datetime',
        'progress_pct' => 'integer',
    ];

    public function meetingAudit(): BelongsTo
    {
        return $this->belongsTo(MeetingAudit::class, 'meeting_audit_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function picUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOverdue(?Carbon $ref = null): bool
    {
        if ($this->status === 'closed') {
            return false;
        }
        $today = ($ref ?? now())->startOfDay();

        return $this->due_date->lt($today);
    }

    public function isDueSoon(?Carbon $ref = null): bool
    {
        if ($this->status === 'closed') {
            return false;
        }
        $today = ($ref ?? now())->startOfDay();

        return $this->due_date->gte($today) && $this->due_date->lte($today->copy()->addDays(3));
    }
}
