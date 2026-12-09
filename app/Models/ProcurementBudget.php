<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementBudget extends Model
{
    protected $fillable = [
        'budget_number', 'departemen', 'periode_bulan', 'periode_tahun', 'status',
        'total_budget', 'created_by', 'maker_name', 'maker_signed_at',
        'divhead_by', 'divhead_name', 'divhead_signed_at',
        'director_by', 'director_name', 'director_signed_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_budget' => 'float',
            'maker_signed_at' => 'datetime',
            'divhead_signed_at' => 'datetime',
            'director_signed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementBudgetItem::class, 'procurement_budget_id');
    }

    public function pps(): HasMany
    {
        return $this->hasMany(ProcurementPp::class, 'procurement_budget_id');
    }
}
