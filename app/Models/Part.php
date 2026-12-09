<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Data Part (Barang) EPINDO.
 *
 * Part dalam konteks electroplating adalah material milik customer
 * yang diproses dan dikembalikan. Siklus:
 * trial → continue (reguler) → discontinue (setelah 6 bulan tidak aktif
 * atau ditetapkan oleh staff marketing).
 */
class Part extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'customer_id', 'customer_part_code', 'dm2_per_unit',
        'status', 'trial_date', 'regular_date', 'discontinue_date',
        'discontinue_reason', 'discontinued_by', 'months_inactive', 'is_active',
    ];

    protected $casts = [
        'dm2_per_unit' => 'decimal:4',
        'trial_date' => 'date',
        'regular_date' => 'date',
        'discontinue_date' => 'date',
        'months_inactive' => 'integer',
        'is_active' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function discontinuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discontinued_by');
    }

    public function suratJalans(): HasMany
    {
        return $this->hasMany(SuratJalan::class);
    }

    public function partReturns(): HasMany
    {
        return $this->hasMany(PartReturn::class);
    }

    public function productionTrials(): HasMany
    {
        return $this->hasMany(ProductionTrial::class);
    }

    public function scopeTrial($query)
    {
        return $query->where('status', 'trial');
    }

    public function scopeRegular($query)
    {
        return $query->where('status', 'continue');
    }

    public function scopeDiscontinue($query)
    {
        return $query->where('status', 'discontinue');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isTrial(): bool
    {
        return $this->status === 'trial';
    }

    public function isRegular(): bool
    {
        return $this->status === 'continue';
    }

    public function isDiscontinue(): bool
    {
        return $this->status === 'discontinue';
    }

    public function canBeDiscontinuedBySystem(): bool
    {
        if ($this->isDiscontinue()) {
            return false;
        }

        if ($this->months_inactive >= 6) {
            return true;
        }

        return false;
    }
}
