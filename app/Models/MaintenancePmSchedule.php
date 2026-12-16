<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Jadwal Preventive Maintenance hasil generate (atau edit manual).
 *
 * Terpisah dari `maintenance_pm_executions` sehingga proses generate ulang
 * tidak pernah mengubah atau menghapus data hasil realisasi PM.
 */
#[Fillable([
    'maintenance_pm_plan_id',
    'maintenance_machine_id',
    'line_code',
    'scheduled_date',
    'estimated_hours',
    'requires_running',
    'pic_name',
    'source',
    'generation_batch_id',
    'generation_rules',
    'generated_by',
    'updated_by',
    'notes',
])]
class MaintenancePmSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'estimated_hours' => 'float',
            'requires_running' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmPlan::class, 'maintenance_pm_plan_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class, 'maintenance_machine_id');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function execution(): HasOne
    {
        return $this->hasOne(MaintenancePmExecution::class, 'maintenance_pm_schedule_id');
    }
}
