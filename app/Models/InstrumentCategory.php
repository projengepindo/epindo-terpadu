<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'default_control_method',
    'default_calibration_months',
    'default_verification_months',
    'default_tolerance',
    'unit',
    'is_active',
])]
class InstrumentCategory extends Model
{
    protected function casts(): array
    {
        return [
            'default_calibration_months' => 'integer',
            'default_verification_months' => 'integer',
            'default_tolerance' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function instruments(): HasMany
    {
        return $this->hasMany(MeasuringInstrument::class);
    }
}
