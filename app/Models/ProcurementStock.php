<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementStock extends Model
{
    protected $fillable = [
        'kode_barang', 'nama_barang', 'spesifikasi', 'departemen',
        'satuan', 'stok_aktual', 'qty_min', 'harga_terakhir',
    ];

    protected function casts(): array
    {
        return [
            'stok_aktual' => 'float',
            'qty_min' => 'float',
            'harga_terakhir' => 'float',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ProcurementStockMovement::class, 'procurement_stock_id');
    }
}
