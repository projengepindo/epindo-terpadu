<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_order_id',
    'sort_order',
    'jenis_pekerjaan',
    'unit',
    'satuan',
    'target_date',
    'realisasi',
])]
class RepairOrderJob extends Model
{
    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'unit' => 'float',
            'realisasi' => 'float',
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function getPercentAttribute(): int
    {
        $unit = max(0.01, (float) $this->unit);

        return (int) min(100, round((max(0, (float) $this->realisasi) / $unit) * 100));
    }
}
