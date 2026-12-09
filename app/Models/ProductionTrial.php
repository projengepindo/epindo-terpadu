<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Production Trial (Kartu Produksi Trial).
 *
 * Kartu produksi untuk part baru (trial) yang dibuat oleh bagian Incoming
 * dengan barcode. Engineering melakukan trial sesuai line yang ditentukan
 * dalam penawaran, mengikuti standard proses QCPC di line tersebut.
 */
class ProductionTrial extends Model
{
    use HasFactory;

    protected $fillable = [
        'number', 'part_id', 'customer_id', 'production_line_id', 'trial_date',
        'barcode', 'qcpc_status', 'quantity_dm2', 'notes', 'created_by',
    ];

    protected $casts = [
        'quantity_dm2' => 'decimal:4',
        'trial_date' => 'date',
    ];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function suratJalan(): HasOne
    {
        return $this->hasOne(SuratJalan::class);
    }

    public function isPending(): bool
    {
        return $this->qcpc_status === 'pending';
    }

    public function isPassed(): bool
    {
        return $this->qcpc_status === 'passed';
    }

    public function isFailed(): bool
    {
        return $this->qcpc_status === 'failed';
    }
}
