<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alat yang memerlukan kalibrasi (internal atau eksternal).
 */
class QaCalibrationTool extends Model
{
    use HasFactory;

    protected $fillable = [
        'tool_code', 'tool_name', 'tool_type', 'calibration_type',
        'calibration_interval_months', 'tolerance', 'last_calibrated_at',
        'next_due_date', 'is_active',
    ];

    protected $casts = [
        'calibration_interval_months' => 'integer',
        'tolerance' => 'decimal:2',
        'last_calibrated_at' => 'datetime',
        'next_due_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function records(): HasMany
    {
        return $this->hasMany(QaCalibrationRecord::class, 'qa_calibration_tool_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInternal($query)
    {
        return $query->where('calibration_type', 'internal');
    }

    public function scopeExternal($query)
    {
        return $query->where('calibration_type', 'external');
    }

    public function scopeDue($query)
    {
        return $query->where('next_due_date', '<=', today())->where('is_active', true);
    }

    public function isOverdue(): bool
    {
        return $this->is_active && $this->next_due_date && $this->next_due_date->isPast();
    }
}
