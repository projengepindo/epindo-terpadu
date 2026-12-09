<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementPpItem extends Model
{
    protected $fillable = [
        'procurement_pp_id', 'procurement_budget_item_id', 'nama_barang',
        'spesifikasi', 'satuan', 'qty_pp', 'qty_po', 'harga_estimasi', 'tanggal_pemakaian', 'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'qty_pp' => 'float',
            'qty_po' => 'float',
            'harga_estimasi' => 'float',
            'tanggal_pemakaian' => 'date',
        ];
    }

    public function pp(): BelongsTo
    {
        return $this->belongsTo(ProcurementPp::class, 'procurement_pp_id');
    }

    public function budgetItem(): BelongsTo
    {
        return $this->belongsTo(ProcurementBudgetItem::class, 'procurement_budget_item_id');
    }

    public function poItems(): HasMany
    {
        return $this->hasMany(ProcurementPoItem::class, 'procurement_pp_item_id');
    }

    public function remainingToPo(): float
    {
        return max(0.0, round((float) $this->qty_pp - (float) $this->qty_po, 2));
    }
}
