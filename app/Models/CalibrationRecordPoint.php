<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'calibration_record_id',
    'sort_order',
    'nominal_value',
    'as_found',
    'as_left',
    'error',
    'uncertainty',
    'tolerance',
    'verdict',
])]
class CalibrationRecordPoint extends Model
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'nominal_value' => 'float',
            'as_found' => 'float',
            'as_left' => 'float',
            'error' => 'float',
            'uncertainty' => 'float',
            'tolerance' => 'float',
        ];
    }

    public function calibrationRecord(): BelongsTo
    {
        return $this->belongsTo(CalibrationRecord::class);
    }
}
