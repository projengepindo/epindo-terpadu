<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingNotification extends Model
{
    protected $fillable = [
        'meeting_audit_id',
        'action_item_id',
        'production_action_id',
        'department_id',
        'user_id',
        'notif_type',
        'title',
        'message',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function meetingAudit(): BelongsTo
    {
        return $this->belongsTo(MeetingAudit::class, 'meeting_audit_id');
    }

    public function actionItem(): BelongsTo
    {
        return $this->belongsTo(MeetingActionItem::class, 'action_item_id');
    }

    public function productionAction(): BelongsTo
    {
        return $this->belongsTo(ProductionDailyAction::class, 'production_action_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
