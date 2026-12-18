<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'document_no',
    'instrument_schedule_id',
    'measuring_instrument_id',
    'reference_instrument_id',
    'reference_calibration_record_id',
    'verification_date',
    'next_due_date',
    'method_ref',
    'ambient_temperature',
    'ambient_humidity',
    'result',
    'impact_status',
    'notes',
    'verified_by',
    'checked_by',
    'approval_status',
    'approved_by',
    'approved_at',
    'is_locked',
])]
class VerificationRecord extends Model
{
    protected function casts(): array
    {
        return [
            'verification_date' => 'date',
            'next_due_date' => 'date',
            'ambient_temperature' => 'float',
            'ambient_humidity' => 'float',
            'approved_at' => 'datetime',
            'is_locked' => 'boolean',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(InstrumentSchedule::class, 'instrument_schedule_id');
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MeasuringInstrument::class, 'measuring_instrument_id');
    }

    public function referenceInstrument(): BelongsTo
    {
        return $this->belongsTo(MeasuringInstrument::class, 'reference_instrument_id');
    }

    public function referenceCalibration(): BelongsTo
    {
        return $this->belongsTo(CalibrationRecord::class, 'reference_calibration_record_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(VerificationRecordPoint::class)->orderBy('sort_order');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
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
        if (! $user || ! $user->is_active || $user->hasRole(Role::Viewer->value)) {
            return false;
        }
        if ($this->isApprovedLocked()) {
            return $user->isSuperAdmin();
        }

        return true;
    }
}
