<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineSparepartMovement extends Model
{
    protected $fillable = [
        'machine_sparepart_id',
        'repair_order_id',
        'maintenance_pm_execution_id',
        'maintenance_machine_id',
        'type',
        'qty',
        'stok_sebelum',
        'stok_sesudah',
        'reference_no',
        'tanggal',
        'keterangan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'stok_sebelum' => 'float',
            'stok_sesudah' => 'float',
            'tanggal' => 'date',
        ];
    }

    public function sparepart(): BelongsTo
    {
        return $this->belongsTo(MachineSparepart::class, 'machine_sparepart_id');
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class, 'repair_order_id');
    }

    public function pmExecution(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmExecution::class, 'maintenance_pm_execution_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class, 'maintenance_machine_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
