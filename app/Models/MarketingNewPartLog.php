<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingNewPartLog extends Model
{
    protected $fillable = [
        'marketing_new_part_id', 'stage', 'pic_name', 'notes',
    ];

    public function newPart(): BelongsTo
    {
        return $this->belongsTo(MarketingNewPart::class, 'marketing_new_part_id');
    }
}
