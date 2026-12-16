<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'line_code',
    'process_group',
    'process_name',
    'check_point',
    'frequency_code',
    'frequency_label',
    'schedule_days',
    'standard_ref',
    'method',
    'min_value',
    'max_value',
    'unit',
    'notes',
    'standard_parameters',
    'is_active',
    'sort_order',
    'created_by',
    'updated_by',
])]
class SolutionAnalysisSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'schedule_days' => 'array',
            'standard_parameters' => 'array',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SolutionAnalysisItem::class);
    }

    public function erpMappings(): HasMany
    {
        return $this->hasMany(SolutionAnalysisErpMapping::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Cek apakah hari (Mon/Tue/...) dijadwalkan.
     */
    public function isScheduledOn(string $dayCode): bool
    {
        $days = $this->schedule_days ?? [];

        return ! empty($days[$dayCode]);
    }

    /**
     * Jumlah parameter/test pada hari tertentu (O=1, OO=2, dst).
     */
    public function testCountOn(string $dayCode): int
    {
        $days = $this->schedule_days ?? [];
        $value = $days[$dayCode] ?? null;

        return is_string($value) ? substr_count($value, 'O') : 0;
    }

    /**
     * Label frekuensi dari schedule_days.
     */
    public function frequencyLabel(): string
    {
        if ($this->frequency_label) {
            return $this->frequency_label;
        }

        $days = array_keys(array_filter($this->schedule_days ?? []));

        if (empty($days)) {
            return 'Tidak dijadwalkan';
        }

        if (count($days) >= 6) {
            return 'Harian';
        }

        return implode(', ', $days);
    }
}