<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingAudit extends Model
{
    protected $table = 'meetings_audits';

    public const TYPES = [
        'meeting' => 'Minute of Meeting (MoM)',
        'meeting_customer' => 'Minute of Meeting Customer',
        'iso_9001' => 'Audit ISO 9001',
        'iso_14001' => 'Audit ISO 14001',
        'audit_customer' => 'Audit Customer',
    ];

    protected $fillable = [
        'code',
        'type',
        'title',
        'meeting_date',
        'start_time',
        'end_time',
        'location',
        'auditor_or_leader',
        'customer_name',
        'agenda',
        'summary',
        'discussion_sections',
        'notes_for_epindo',
        'notes_for_customer',
        'attachment_path',
        'attachment_original_name',
        'department_ids',
        'attendees',
        'customer_attendees',
        'status',
        'approval_status',
        'checked_by',
        'checked_at',
        'approved_by',
        'approved_at',
        'is_locked',
        'confirmed_by_creator_at',
        'created_by',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'confirmed_by_creator_at' => 'datetime',
        'checked_at' => 'datetime',
        'approved_at' => 'datetime',
        'is_locked' => 'boolean',
        'department_ids' => 'array',
        'attendees' => 'array',
        'customer_attendees' => 'array',
        'discussion_sections' => 'array',
    ];

    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class, 'meeting_audit_id')->orderBy('item_no');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(MeetingNotification::class, 'meeting_audit_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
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
        if (! $user || ! $user->is_active) {
            return false;
        }
        if ($this->isApprovedLocked()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function departments()
    {
        $ids = $this->department_ids ?? [];

        return $ids ? Department::whereIn('id', $ids)->get() : collect();
    }
}
