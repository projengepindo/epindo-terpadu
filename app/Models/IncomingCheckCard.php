<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncomingCheckCard extends Model
{
    protected $fillable = [
        'card_number', 'incoming_receipt_id', 'card_type', 'line_code',
        'nama_part', 'qty', 'satuan', 'buffing_cycle', 'status',
        'inspector_name', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(IncomingReceipt::class, 'incoming_receipt_id');
    }
}
