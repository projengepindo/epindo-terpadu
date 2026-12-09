<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_order_id',
    'machine_sparepart_id',
    'nama_sparepart',
    'jumlah',
    'satuan',
])]
class RepairOrderSparepart extends Model
{
    protected function casts(): array
    {
        return [
            'jumlah' => 'float',
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(MachineSparepart::class, 'machine_sparepart_id');
    }
}
