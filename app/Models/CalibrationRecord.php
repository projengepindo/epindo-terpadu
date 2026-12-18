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
    'calibration_vendor_id',
    'sent_date',
    'received_date',
    'calibration_date',
    'next_due_date',
    'certificate_no',
    'certificate_file_path',
    'traceability',
    'uncertainty',
    'result',
    'cost',
    'po_number',
    'budget_year',
    'notes',
    'approval_status',
    'approved_by',
    'approved_at',
    'is_locked',
    'created_by',
])]
class CalibrationRecord extends Model
{
    protected function casts(): array
    {
        return [
            'sent_date' => 'date',
            'received_date' => 'date',
            'calibration_date' => 'date',
            'next_due_date' => 'date',
            'uncertainty' => 'float',
            'cost' => 'float',
            'budget_year' => 'integer',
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

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(CalibrationVendor::class, 'calibration_vendor_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(CalibrationRecordPoint::class)->orderBy('sort_order');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
