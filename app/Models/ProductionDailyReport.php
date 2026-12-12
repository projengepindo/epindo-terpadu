<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionDailyReport extends Model
{
    protected $fillable = [
        'report_date', 'line', 'shift_code', 'supervisor_name',
        'planning_pcs', 'planning_dm', 'actual_pcs', 'actual_dm',
        'rm_available_pcs', 'rm_available_dm',
        'mp_count', 'work_hours',
        'inspection_dm', 'ng_dm', 'ng_pct',
        'productivity_dmh', 'productivity_target',
        'chemical_compliance_pct', 'parameter_compliance_pct',
        'chemical_note', 'parameter_note', 'notes',
        'source', 'created_by',
    ];

    protected $casts = [
        'report_date' => 'date',
        'planning_pcs' => 'float',
        'planning_dm' => 'float',
        'actual_pcs' => 'float',
        'actual_dm' => 'float',
        'rm_available_pcs' => 'float',
        'rm_available_dm' => 'float',
        'mp_count' => 'float',
        'work_hours' => 'float',
        'inspection_dm' => 'float',
        'ng_dm' => 'float',
        'ng_pct' => 'float',
        'productivity_dmh' => 'float',
        'productivity_target' => 'float',
        'chemical_compliance_pct' => 'float',
        'parameter_compliance_pct' => 'float',
    ];

    public function chemicals(): HasMany
    {
        return $this->hasMany(ProductionDailyChemicalCheck::class, 'report_id');
    }

    public function parameters(): HasMany
    {
        return $this->hasMany(ProductionDailyParameterCheck::class, 'report_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ProductionDailyAction::class, 'report_id')->orderBy('priority');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function planningAchievementPct(): float
    {
        return $this->planning_dm > 0 ? round($this->actual_dm / $this->planning_dm * 100, 1) : 0.0;
    }

    public function productivityAchievementPct(): float
    {
        return $this->productivity_target > 0
            ? round($this->productivity_dmh / $this->productivity_target * 100, 1)
            : 0.0;
    }

    public function rmCoveragePct(): float
    {
        return $this->planning_dm > 0 ? round($this->rm_available_dm / $this->planning_dm * 100, 1) : 0.0;
    }

    public function openActionsCount(): int
    {
        return $this->actions()->where('status', '!=', 'done')->count();
    }
}
