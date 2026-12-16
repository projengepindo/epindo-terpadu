<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pointer rotasi part per program + grup warna. Maju 1 setiap hari.
 */
class QaRotationPointer extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_program_id', 'qa_color_group_id', 'rotation_index', 'last_rotated_at',
    ];

    protected $casts = [
        'rotation_index' => 'integer',
        'last_rotated_at' => 'datetime',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(QaProgram::class, 'qa_program_id');
    }

    public function colorGroup(): BelongsTo
    {
        return $this->belongsTo(QaColorGroup::class, 'qa_color_group_id');
    }

    public function incrementRotation(): void
    {
        $this->increment('rotation_index');
        $this->update(['last_rotated_at' => now()]);
    }
}
