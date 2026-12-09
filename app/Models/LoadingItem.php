<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'loading_shift_id',
    'line',
    'material_type',
    'is_planned',
    'id_hanger',
    'cus_code',
    'nama_part',
    'warna',
    'mikron',
    'tipe_jig',
    'id_tipe_jig',
    'no_lot',
    'waktu_input_loading',
    'qty_pcs',
    'luas_dm',
    'mikron_total',
    'subcon',
])]
class LoadingItem extends Model
{
    protected function casts(): array
    {
        return [
            'is_planned' => 'boolean',
            'id_hanger' => 'integer',
            'mikron' => 'float',
            'qty_pcs' => 'float',
            'luas_dm' => 'float',
            'mikron_total' => 'float',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(LoadingShift::class, 'loading_shift_id');
    }
}
