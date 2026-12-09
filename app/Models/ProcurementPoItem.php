<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementPoItem extends Model
{
    protected $fillable = [
        'procurement_po_id', 'procurement_pp_item_id', 'nama_barang', 'spesifikasi',
        'satuan', 'qty_po', 'qty_received_warehouse', 'qty_accepted_user',
        'harga_satuan', 'subtotal', 'tanggal_kedatangan',
    ];

    protected function casts(): array
    {
        return [
            'qty_po' => 'float',
            'qty_received_warehouse' => 'float',
            'qty_accepted_user' => 'float',
            'harga_satuan' => 'float',
            'subtotal' => 'float',
            'tanggal_kedatangan' => 'date',
        ];
    }

    public function po(): BelongsTo
    {
        return $this->belongsTo(ProcurementPo::class, 'procurement_po_id');
    }

    public function ppItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementPpItem::class, 'procurement_pp_item_id');
    }

    public function remainingToReceive(): float
    {
        return max(0.0, round((float) $this->qty_po - (float) $this->qty_received_warehouse, 2));
    }
}
