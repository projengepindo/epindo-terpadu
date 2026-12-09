<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementPo extends Model
{
    protected $fillable = [
        'po_number', 'supplier_id', 'supplier_name', 'tanggal_po', 'tanggal_kedatangan',
        'status', 'total_po', 'created_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_po' => 'date',
            'tanggal_kedatangan' => 'date',
            'total_po' => 'float',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(ProcurementSupplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementPoItem::class, 'procurement_po_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ProcurementReceipt::class, 'procurement_po_id');
    }
}
