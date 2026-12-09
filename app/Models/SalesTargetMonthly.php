<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target penjualan bulanan (Sales Target Monthly) untuk departemen Marketing.
 *
 * Target penjualan tahunan ditetapkan di awal tahun lalu dibagi ke masing-masing
 * bulan. Nilai ini menjadi acuan target KPI MKT-01 (Pertumbuhan Penjualan vs Target)
 * pada setiap periode bulanan.
 */
class SalesTargetMonthly extends Model
{
    use HasFactory;

    protected $table = 'sales_target_monthly';

    protected $fillable = [
        'department_id', 'year', 'month', 'target_value', 'note', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
        'year' => 'integer',
        'month' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
