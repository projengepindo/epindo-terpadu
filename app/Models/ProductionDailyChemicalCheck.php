<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionDailyChemicalCheck extends Model
{
    protected $table = 'production_daily_chemical_checks';

    protected $fillable = [
        'report_id', 'process', 'chemical', 'std_min', 'std_max',
        'actual_value', 'unit', 'status', 'note',
    ];

    protected $casts = [
        'std_min' => 'float',
        'std_max' => 'float',
        'actual_value' => 'float',
    ];

    public function report(): BelongsTo
    {
        return $this->belongsTo(ProductionDailyReport::class, 'report_id');
    }
}
