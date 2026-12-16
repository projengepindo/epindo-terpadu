<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiActivity extends Model
{
    use HasFactory;

    protected $fillable = [
        'kpi_id',
        'year',
        'item_activity',
        'detail_activity',
        'target_activity',
        'pic',
        'due_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'due_date' => 'date',
    ];

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
