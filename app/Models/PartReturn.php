<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part Return (Retur Part dari Customer).
 *
 * Part yang dikembalikan customer karena NG akan dicatat sebagai part return,
 * dicetak kartu part return berbarcode, lalu diinspeksi dan dikategorikan
 * berdasarkan jenis NG.
 */
class PartReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'surat_jalan_id', 'part_id', 'return_date', 'quantity_dm2',
        'quantity_units', 'barcode', 'ng_type', 'ng_description', 'status',
        'received_by', 'inspected_by', 'inspected_date',
    ];

    protected $casts = [
        'quantity_dm2' => 'decimal:4',
        'quantity_units' => 'decimal:2',
        'return_date' => 'date',
        'inspected_date' => 'date',
    ];

    public function suratJalan(): BelongsTo
    {
        return $this->belongsTo(SuratJalan::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function isReceived(): bool
    {
        return $this->status === 'received';
    }

    public function isInspected(): bool
    {
        return $this->status === 'inspected';
    }

    public function isReworked(): bool
    {
        return $this->status === 'reworked';
    }

    public function isScrapped(): bool
    {
        return $this->status === 'scrapped';
    }

    public function isCredited(): bool
    {
        return $this->status === 'credited';
    }
}
