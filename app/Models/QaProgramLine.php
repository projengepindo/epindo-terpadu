<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan program uji ke line produksi.
 */
class QaProgramLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_program_id', 'line_code', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(QaProgram::class, 'qa_program_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
