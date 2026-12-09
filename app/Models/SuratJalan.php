<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Surat Jalan (Delivery Note) EPINDO.
 *
 * Dokumen pengiriman part ke customer dengan barcode. Setelah customer
 * terima dan mengembalikan surat jalan, dapat dibuat invoice. Jika ada
 * part yang NG, akan dibuat part return.
 */
class SuratJalan extends Model
{
    use HasFactory;

    protected $fillable = [
        'number', 'date', 'part_id', 'customer_id', 'quantity_dm2',
        'quantity_units', 'barcode', 'status', 'returned_date',
        'created_by', 'production_trial_id',
    ];

    protected $casts = [
        'quantity_dm2' => 'decimal:4',
        'quantity_units' => 'decimal:2',
        'date' => 'date',
        'returned_date' => 'date',
    ];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function productionTrial(): BelongsTo
    {
        return $this->belongsTo(ProductionTrial::class);
    }

    public function partReturn(): HasOne
    {
        return $this->hasOne(PartReturn::class);
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function isReturned(): bool
    {
        return $this->status === 'returned';
    }

    public function isInvoiced(): bool
    {
        return $this->status === 'invoiced';
    }
}
