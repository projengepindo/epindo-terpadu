<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'document_no',
    'measuring_instrument_id',
    'calibration_record_id',
    'verification_record_id',
    'found_date',
    'last_good_date',
    'impact_assessment',
    'action',
    'repair_order_id',
    'status',
    'closed_by',
    'closed_at',
])]
class InstrumentNonconformity extends Model
{
    protected function casts(): array
    {
        return [
            'found_date' => 'date',
            'last_good_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(MeasuringInstrument::class, 'measuring_instrument_id');
    }

    public function calibrationRecord(): BelongsTo
    {
        return $this->belongsTo(CalibrationRecord::class);
    }

    public function verificationRecord(): BelongsTo
    {
        return $this->belongsTo(VerificationRecord::class);
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
