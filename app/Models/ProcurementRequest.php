<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementRequest extends Model
{
    protected $fillable = [
        'pr_number',
        'po_number',
        'tanggal',
        'departemen',
        'kategori',
        'supplier_id',
        'supplier_name',
        'status',
        'total_estimasi',
        'created_by',
        'approved_by',
        'approved_at',
        'received_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total_estimasi' => 'float',
            'approved_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(ProcurementSupplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProcurementRequestItem::class, 'procurement_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
