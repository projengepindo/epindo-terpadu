<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementStockMovement extends Model
{
    protected $fillable = [
        'procurement_stock_id', 'type', 'qty', 'stok_sebelum', 'stok_sesudah',
        'tanggal', 'reference_no', 'pemakai', 'keterangan', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'stok_sebelum' => 'float',
            'stok_sesudah' => 'float',
            'tanggal' => 'date',
        ];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(ProcurementStock::class, 'procurement_stock_id');
    }
}
