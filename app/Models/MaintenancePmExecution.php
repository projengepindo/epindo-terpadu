<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil eksekusi Preventive Maintenance.
 *
 * Satu baris = satu PM terjadwal yang sudah (belum) dilaksanakan.
 */
#[Fillable([
    'maintenance_pm_plan_id',
    'maintenance_machine_id',
    'line_code',
    'scheduled_date',
    'execution_date',
    'status',
    'checklist_result',
    'findings',
    'action_taken',
    'executor_name',
    'verified_by',
    'verified_at',
    'actual_hours',
    'downtime_hours',
])]
class MaintenancePmExecution extends Model
{
    public const STATUSES = ['selesai', 'sebagian', 'terlambat', 'tidak_dilakukan'];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'execution_date' => 'date',
            'verified_at' => 'date',
            'checklist_result' => 'array',
            'actual_hours' => 'float',
            'downtime_hours' => 'float',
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

    public function isCompleted(): bool
    {
        return in_array($this->status, ['selesai', 'sebagian', 'terlambat'], true);
    }
}
