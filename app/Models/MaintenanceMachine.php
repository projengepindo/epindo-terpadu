<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Mesin Produksi (sumber rencana Preventive Maintenance).
 */
#[Fillable([
    'line_code',
    'production_line_id',
    'code',
    'erp_listmesin_id',
    'name',
    'category',
    'location',
    'manufacturer',
    'serial_number',
    'installed_year',
    'is_active',
])]
class MaintenanceMachine extends Model
{
    protected function casts(): array
    {
        return [
            'erp_listmesin_id' => 'integer',
            'installed_year' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function pmPlans(): HasMany
    {
        return $this->hasMany(MaintenancePmPlan::class);
    }

    public function pmSchedules(): HasMany
    {
        return $this->hasMany(MaintenancePmSchedule::class);
    }

    public function pmExecutions(): HasMany
    {
        return $this->hasMany(MaintenancePmExecution::class);
    }

    public function spareparts(): HasMany
    {
        return $this->hasMany(MachineSparepart::class);
    }

    public function sparepartMovements(): HasMany
    {
        return $this->hasMany(MachineSparepartMovement::class);
    }

    public function repairOrders(): HasMany
    {
        return $this->hasMany(RepairOrder::class);
    }
}
