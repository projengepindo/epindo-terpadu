<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'verification_record_id',
    'sort_order',
    'standard_value',
    'reading_1',
    'reading_2',
    'reading_3',
    'average',
    'deviation',
    'tolerance',
    'verdict',
])]
class VerificationRecordPoint extends Model
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'standard_value' => 'float',
            'reading_1' => 'float',
            'reading_2' => 'float',
            'reading_3' => 'float',
            'average' => 'float',
            'deviation' => 'float',
            'tolerance' => 'float',
        ];
    }

    public function verificationRecord(): BelongsTo
    {
        return $this->belongsTo(VerificationRecord::class);
    }
}
