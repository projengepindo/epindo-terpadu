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
        'agenda',
        'summary',
        'department_ids',
        'status',
        'created_by',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'department_ids' => 'array',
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
