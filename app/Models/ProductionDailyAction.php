<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionDailyAction extends Model
{
    protected $table = 'production_daily_actions';

    protected $fillable = [
        'report_id', 'problem', 'activity', 'pic_name', 'pic_user_id',
        'due_date', 'status', 'priority', 'reminder_sent_on', 'completed_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'reminder_sent_on' => 'date',
        'completed_at' => 'datetime',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProductionDailyReport::class, 'report_id');
    }

    public function picUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', 'done');
    }

    public function scopeDueWithin(Builder $query, int $days): Builder
    {
        return $query->whereDate('due_date', '<=', now()->addDays($days)->toDateString());
    }

    public function isOverdue(): bool
    {
        return $this->due_date !== null && $this->due_date->lt(today());
    }
}
