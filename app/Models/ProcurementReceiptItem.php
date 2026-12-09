<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementReceiptItem extends Model
{
    protected $fillable = [
        'procurement_receipt_id', 'procurement_po_item_id', 'nama_barang',
        'spesifikasi', 'satuan', 'qty_diterima', 'hasil_cek_user',
    ];

    protected function casts(): array
    {
        return [
            'qty_diterima' => 'float',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(ProcurementReceipt::class, 'procurement_receipt_id');
    }

    public function poItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementPoItem::class, 'procurement_po_item_id');
    }
}
