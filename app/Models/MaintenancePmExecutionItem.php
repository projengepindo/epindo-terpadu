<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil pengecekan per-item checklist pada satu eksekusi Preventive Maintenance.
 */
#[Fillable([
    'maintenance_pm_execution_id',
    'maintenance_pm_plan_item_id',
    'sort_order',
    'item_name',
    'result_status',
    'measured_value',
    'note',
])]
class MaintenancePmExecutionItem extends Model
{
    public const RESULT_STATUSES = ['ok', 'ng', 'na', 'info'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmExecution::class, 'maintenance_pm_execution_id');
    }

    public function planItem(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmPlanItem::class, 'maintenance_pm_plan_item_id');
    }
}
