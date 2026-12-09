<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementRequestItem extends Model
{
    protected $fillable = [
        'procurement_request_id',
        'machine_sparepart_id',
        'nama_barang',
        'merk',
        'model',
        'ukuran',
        'satuan',
        'qty',
        'harga_satuan',
        'subtotal',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'harga_satuan' => 'float',
            'subtotal' => 'float',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ProcurementRequest::class, 'procurement_request_id');
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(MachineSparepart::class, 'machine_sparepart_id');
    }
}
