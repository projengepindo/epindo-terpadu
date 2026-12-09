<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementPp extends Model
{
    protected $fillable = [
        'pp_number', 'procurement_budget_id', 'departemen',
        'tanggal_pp', 'tanggal_pemakaian', 'status', 'created_by', 'requester_name', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pp' => 'date',
            'tanggal_pemakaian' => 'date',
        ];
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(ProcurementBudget::class, 'procurement_budget_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementPpItem::class, 'procurement_pp_id');
    }
}
