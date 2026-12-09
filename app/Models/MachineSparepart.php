<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MachineSparepart extends Model
{
    protected $fillable = [
        'code',
        'nama_part',
        'type_part',
        'maker',
        'satuan',
        'maintenance_machine_id',
        'line_code',
        'lokasi_rak',
        'stok_aktual',
        'qty_min',
        'qty_max',
        'harga_satuan',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'stok_aktual' => 'float',
            'qty_min' => 'float',
            'qty_max' => 'float',
            'harga_satuan' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class, 'maintenance_machine_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MachineSparepartMovement::class, 'machine_sparepart_id');
    }

    public function isLowStock(): bool
    {
        return (float) $this->stok_aktual <= (float) $this->qty_min;
    }

    public function stockValue(): float
    {
        return round((float) $this->stok_aktual * (float) $this->harga_satuan, 2);
    }
}
