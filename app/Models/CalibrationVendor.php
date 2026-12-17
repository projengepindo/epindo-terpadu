<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'accreditation_body',
    'accreditation_no',
    'accreditation_scope',
    'accreditation_valid_until',
    'contact_person',
    'phone',
    'email',
    'address',
    'is_active',
])]
class CalibrationVendor extends Model
{
    protected function casts(): array
    {
        return [
            'accreditation_valid_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function calibrationRecords(): HasMany
    {
        return $this->hasMany(CalibrationRecord::class);
    }

    public function isAccreditationValidOn(?Carbon $date = null): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->accreditation_valid_until === null) {
            return true;
        }

        return $this->accreditation_valid_until->gte(($date ?? today())->copy()->startOfDay());
    }
}
