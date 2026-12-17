<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'instrument_category_id',
    'name',
    'brand',
    'model',
    'serial_number',
    'range_text',
    'range_min',
    'range_max',
    'unit',
    'resolution',
    'tolerance',
    'line_code',
    'location',
    'department_id',
    'pic_user_id',
    'pic_employee_id',
    'pic_nik',
    'pic_name',
    'pic_position',
    'pic_synced_at',
    'control_method',
    'is_reference_standard',
    'calibration_interval_months',
    'verification_interval_months',
    'last_calibrated_at',
    'next_calibration_due',
    'last_verified_at',
    'next_verification_due',
    'estimated_cost',
    'status',
    'is_active',
    'photo_path',
    'notes',
    'sort_order',
])]
class MeasuringInstrument extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'range_min' => 'float',
            'range_max' => 'float',
            'resolution' => 'float',
            'tolerance' => 'float',
            'is_reference_standard' => 'boolean',
            'calibration_interval_months' => 'integer',
            'verification_interval_months' => 'integer',
            'last_calibrated_at' => 'date',
            'next_calibration_due' => 'date',
            'last_verified_at' => 'date',
            'next_verification_due' => 'date',
            'estimated_cost' => 'float',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'pic_employee_id' => 'integer',
            'pic_synced_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InstrumentCategory::class, 'instrument_category_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(InstrumentSchedule::class);
    }

    public function calibrationRecords(): HasMany
    {
        return $this->hasMany(CalibrationRecord::class);
    }

    public function latestCalibration(): HasOne
    {
        return $this->hasOne(CalibrationRecord::class)->latestOfMany('calibration_date');
    }

    public function verificationRecords(): HasMany
    {
        return $this->hasMany(VerificationRecord::class);
    }

    public function usedAsReferenceIn(): HasMany
    {
        return $this->hasMany(VerificationRecord::class, 'reference_instrument_id');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(InstrumentStatusLog::class);
    }

    public function nonconformities(): HasMany
    {
        return $this->hasMany(InstrumentNonconformity::class);
    }

    public function needsExternalCalibration(): bool
    {
        return in_array($this->control_method, ['calibration', 'both'], true);
    }

    public function needsInternalVerification(): bool
    {
        return in_array($this->control_method, ['verification', 'both'], true);
    }

    public function effectiveCalibrationMonths(): int
    {
        return (int) ($this->calibration_interval_months ?: $this->category?->default_calibration_months ?: 12);
    }

    public function effectiveVerificationMonths(): int
    {
        return (int) ($this->verification_interval_months ?: $this->category?->default_verification_months ?: 6);
    }

    /**
     * Warna status kesehatan alat ukur:
     * - gray: at_vendor / quarantine / repair / scrapped / lost / inactive
     * - red: overdue
     * - yellow: due <= 30 hari
     * - green: valid
     */
    public function healthColor(?Carbon $refDate = null): string
    {
        $ref = ($refDate ?? today())->copy()->startOfDay();
        if (! $this->is_active || $this->status !== 'active') {
            return 'gray';
        }

        $dueDates = [];
        if ($this->needsExternalCalibration() && $this->next_calibration_due) {
            $dueDates[] = $this->next_calibration_due->copy()->startOfDay();
        }
        if ($this->needsInternalVerification() && $this->next_verification_due) {
            $dueDates[] = $this->next_verification_due->copy()->startOfDay();
        }

        if ($dueDates === []) {
            return 'yellow';
        }

        usort($dueDates, fn (Carbon $a, Carbon $b) => $a->timestamp <=> $b->timestamp);
        $nearest = $dueDates[0];

        if ($nearest->lt($ref)) {
            return 'red';
        }
        if ($nearest->lte($ref->copy()->addDays(30))) {
            return 'yellow';
        }

        return 'green';
    }
}
