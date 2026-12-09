<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncomingBuffingLog extends Model
{
    protected $fillable = [
        'incoming_receipt_id', 'cycle_no', 'action', 'subcon_name',
        'no_sj_subcon', 'qty', 'pic_name', 'notes', 'tanggal',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'tanggal' => 'date',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(IncomingReceipt::class, 'incoming_receipt_id');
    }
}
