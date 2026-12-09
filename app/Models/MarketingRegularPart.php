<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingRegularPart extends Model
{
    protected $fillable = [
        'marketing_new_part_id', 'part_code', 'customer_code', 'customer_name',
        'part_name', 'part_no', 'warna', 'mikron', 'luas_dm2', 'standar_line',
        'harga_regular', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'mikron' => 'float',
            'luas_dm2' => 'float',
            'harga_regular' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function newPart(): BelongsTo
    {
        return $this->belongsTo(MarketingNewPart::class, 'marketing_new_part_id');
    }
}
