<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementReceipt extends Model
{
    protected $fillable = [
        'receipt_number', 'procurement_po_id', 'no_sj_supplier', 'tanggal_terima_gudang',
        'status', 'warehouse_by', 'warehouse_pic', 'user_checked_by', 'user_checker_name',
        'user_checked_at', 'catatan_gudang', 'catatan_user',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terima_gudang' => 'date',
            'user_checked_at' => 'datetime',
        ];
    }

    public function po(): BelongsTo
    {
        return $this->belongsTo(ProcurementPo::class, 'procurement_po_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementReceiptItem::class, 'procurement_receipt_id');
    }
}
