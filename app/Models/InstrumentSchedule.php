<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'document_no',
    'measuring_instrument_id',
    'type',
    'planned_date',
    'due_date',
    'status',
    'rescheduled_from',
    'reschedule_reason',
    'created_by',
])]
class InstrumentSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'planned_date' => 'date',
            'due_date' => 'date',
            'rescheduled_from' => 'date',
        ];
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MeasuringInstrument::class, 'measuring_instrument_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function calibrationRecord(): HasOne
    {
        return $this->hasOne(CalibrationRecord::class, 'instrument_schedule_id');
    }

    public function verificationRecord(): HasOne
    {
        return $this->hasOne(VerificationRecord::class, 'instrument_schedule_id');
    }
}
