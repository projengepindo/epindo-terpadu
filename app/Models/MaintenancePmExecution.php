<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil eksekusi Preventive Maintenance.
 *
 * Satu baris = satu PM terjadwal yang sudah (belum) dilaksanakan.
 */
#[Fillable([
    'maintenance_pm_plan_id',
    'maintenance_pm_schedule_id',
    'maintenance_machine_id',
    'line_code',
    'scheduled_date',
    'execution_date',
    'status',
    'checklist_result',
    'findings',
    'action_taken',
    'executor_name',
    'executor_user_id',
    'verified_by',
    'verified_by_user_id',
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
            'verified_at' => 'datetime',
            'checklist_result' => 'array',
            'actual_hours' => 'float',
            'downtime_hours' => 'float',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmPlan::class, 'maintenance_pm_plan_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmSchedule::class, 'maintenance_pm_schedule_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class, 'maintenance_machine_id');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executor_user_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function repairOrders(): HasMany
    {
        return $this->hasMany(RepairOrder::class, 'source_pm_execution_id');
    }

    public function sparepartMovements(): HasMany
    {
        return $this->hasMany(MachineSparepartMovement::class, 'maintenance_pm_execution_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaintenancePmExecutionItem::class, 'maintenance_pm_execution_id')->orderBy('sort_order');
    }

    /**
     * Sinkronkan payload `checklist_result` ke tabel ternormalisasi `maintenance_pm_execution_items`.
     * Mendukung bentuk array asosiatif (`['item' => ..., 'status' => 'ok|ng|na|info', 'value' => ..., 'note' => ...]`)
     * maupun bentuk ringkas (`['Item Name' => 'OK']` atau `['OK', 'NG']`).
     *
     * @param  array<int|string, mixed>  $results
     */
    public function syncChecklistResults(array $results, ?MaintenancePmPlan $plan = null): void
    {
        if (! Schema::hasTable('maintenance_pm_execution_items')) {
            return;
        }

        $plan ??= $this->plan;
        $planItems = ($plan && Schema::hasTable('maintenance_pm_plan_items'))
            ? $plan->items()->get()->values()
            : collect();

        $this->items()->delete();

        $sort = 1;
        foreach ($results as $key => $entry) {
            $planItem = null;
            $itemName = '';
            $rawStatus = 'ok';
            $measuredValue = null;
            $note = null;

            if (is_array($entry)) {
                $planItemId = isset($entry['plan_item_id']) ? (int) $entry['plan_item_id'] : null;
                $planItem = $planItemId
                    ? $planItems->firstWhere('id', $planItemId)
                    : (is_int($key) ? $planItems->get($key) : null);

                $itemName = trim((string) ($entry['item'] ?? $entry['item_name'] ?? $planItem?->item_name ?? (is_string($key) ? $key : "Item #{$sort}")));
                $rawStatus = strtolower(trim((string) ($entry['status'] ?? $entry['result_status'] ?? $entry['result'] ?? 'ok')));
                $measuredValue = isset($entry['value']) || isset($entry['measured_value'])
                    ? trim((string) ($entry['measured_value'] ?? $entry['value']))
                    : null;
                $note = isset($entry['note']) ? trim((string) $entry['note']) : null;
            } else {
                $planItem = is_int($key)
                    ? $planItems->get($key)
                    : $planItems->first(fn ($pi) => strcasecmp((string) $pi->item_name, (string) $key) === 0);

                $itemName = trim((string) ($planItem?->item_name ?? (is_string($key) ? $key : "Item #{$sort}")));
                $valStr = trim((string) $entry);
                $lower = strtolower($valStr);
                if (in_array($lower, ['ok', 'ng', 'na', 'info'], true)) {
                    $rawStatus = $lower;
                } elseif (in_array($lower, ['1', 'true', 'ya', 'yes', 'pass', 'normal'], true)) {
                    $rawStatus = 'ok';
                } elseif (in_array($lower, ['0', 'false', 'tidak', 'fail', 'abnormal'], true)) {
                    $rawStatus = 'ng';
                } else {
                    $rawStatus = 'info';
                    $measuredValue = $valStr !== '' ? $valStr : null;
                }
            }

            if (! in_array($rawStatus, MaintenancePmExecutionItem::RESULT_STATUSES, true)) {
                $rawStatus = 'info';
            }

            $this->items()->create([
                'maintenance_pm_plan_item_id' => $planItem?->id,
                'sort_order' => $sort++,
                'item_name' => mb_substr($itemName !== '' ? $itemName : "Item #{$sort}", 0, 255),
                'result_status' => $rawStatus,
                'measured_value' => $measuredValue !== null && $measuredValue !== '' ? mb_substr($measuredValue, 0, 120) : null,
                'note' => $note !== null && $note !== '' ? $note : null,
            ]);
        }
    }

    public function isCompleted(): bool
    {
        return in_array($this->status, ['selesai', 'sebagian', 'terlambat'], true);
    }
}
