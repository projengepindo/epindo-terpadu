<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Mesin Produksi (sumber rencana Preventive Maintenance).
 */
#[Fillable([
    'line_code',
    'code',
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
            'installed_year' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function pmPlans(): HasMany
    {
        return $this->hasMany(MaintenancePmPlan::class);
    }

    public function pmExecutions(): HasMany
    {
        return $this->hasMany(MaintenancePmExecution::class);
    }
}
