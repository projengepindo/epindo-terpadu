<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grup warna per line untuk SST (Blue, Yellow, Black, Black Iron, Yellow Iron,
 * Nimuden, Hessonic, Tanpa Warna, Hard Chrome).
 */
class QaColorGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'line_code', 'group_name', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(QaProgram::class);
    }

    public function rotationPointers(): HasMany
    {
        return $this->hasMany(QaRotationPointer::class, 'qa_color_group_id');
    }

    public function testSchedules(): HasMany
    {
        return $this->hasMany(QaTestSchedule::class, 'qa_color_group_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('group_name');
    }
}
