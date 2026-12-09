<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementBudgetItem extends Model
{
    protected $fillable = [
        'procurement_budget_id', 'nama_barang', 'spesifikasi', 'satuan',
        'qty_budget', 'qty_used_pp', 'harga_estimasi', 'subtotal', 'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'qty_budget' => 'float',
            'qty_used_pp' => 'float',
            'harga_estimasi' => 'float',
            'subtotal' => 'float',
        ];
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(ProcurementBudget::class, 'procurement_budget_id');
    }

    public function remainingQty(): float
    {
        return max(0.0, round((float) $this->qty_budget - (float) $this->qty_used_pp, 2));
    }
}
