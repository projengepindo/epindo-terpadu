<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Item checklist ternormalisasi untuk setiap rencana Preventive Maintenance.
 */
#[Fillable([
    'maintenance_pm_plan_id',
    'sort_order',
    'item_name',
    'method',
    'standard',
    'input_type',
    'is_active',
])]
class MaintenancePmPlanItem extends Model
{
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmPlan::class, 'maintenance_pm_plan_id');
    }

    public function executionItems(): HasMany
    {
        return $this->hasMany(MaintenancePmExecutionItem::class, 'maintenance_pm_plan_item_id');
    }

    /**
     * Parsing format string checklist lama:
     * "Item | Metode: Visual | Standar: Tidak bocor | Input: OK/NG"
     *
     * @return array{item_name: string, method: ?string, standard: ?string, input_type: string}
     */
    public static function parseRawLine(string $raw): array
    {
        $parts = array_map('trim', explode('|', $raw));
        $itemName = trim((string) ($parts[0] ?? ''));
        $method = null;
        $standard = null;
        $inputType = 'OK/NG';

        foreach (array_slice($parts, 1) as $part) {
            if (stripos($part, 'Metode:') === 0) {
                $val = trim(substr($part, 7));
                $method = $val !== '' && $val !== '-' ? $val : null;
            } elseif (stripos($part, 'Standar:') === 0) {
                $val = trim(substr($part, 8));
                $standard = $val !== '' && $val !== '-' ? $val : null;
            } elseif (stripos($part, 'Input:') === 0) {
                $val = trim(substr($part, 6));
                if ($val !== '') {
                    $inputType = $val;
                }
            }
        }

        return [
            'item_name' => mb_substr($itemName, 0, 255),
            'method' => $method !== null ? mb_substr($method, 0, 150) : null,
            'standard' => $standard !== null ? mb_substr($standard, 0, 255) : null,
            'input_type' => mb_substr($inputType, 0, 30),
        ];
    }
}
