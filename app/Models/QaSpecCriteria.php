<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Kriteria spesifikasi QA per part (sst_hours, cass_hours, mikron min/max).
 * Data part_id dirujuk dari part_all di database induk ERP.
 */
class QaSpecCriteria extends Model
{
    use HasFactory;

    protected $fillable = [
        'part_id', 'sst_hours', 'cass_hours', 'min_mikron', 'max_mikron',
    ];

    protected $casts = [
        'sst_hours' => 'integer',
        'cass_hours' => 'integer',
        'min_mikron' => 'decimal:2',
        'max_mikron' => 'decimal:2',
    ];

    public function scopeHasSst($query)
    {
        return $query->whereNotNull('sst_hours');
    }

    public function scopeHasCass($query)
    {
        return $query->whereNotNull('cass_hours');
    }
}
