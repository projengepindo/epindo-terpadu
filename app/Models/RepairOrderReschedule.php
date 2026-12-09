<?php

namespace App\Models;

use App\Enums\RescheduleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'repair_order_id',
    'old_date',
    'new_date',
    'category',
    'reason',
    'evidence_photo_path',
    'proposed_by',
    'proposed_by_name',
    'proposed_at',
    'status',
    'decided_by',
    'decided_by_name',
    'decided_at',
    'decision_note',
])]
class RepairOrderReschedule extends Model
{
    protected function casts(): array
    {
        return [
            'old_date' => 'date',
            'new_date' => 'date',
            'proposed_at' => 'datetime',
            'decided_at' => 'datetime',
            'status' => RescheduleStatus::class,
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function getDaysAddedAttribute(): int
    {
        return (int) $this->old_date->diffInDays($this->new_date, false);
    }

    public function getEvidencePhotoUrlAttribute(): ?string
    {
        return $this->evidence_photo_path ? Storage::disk('public')->url($this->evidence_photo_path) : null;
    }
}
