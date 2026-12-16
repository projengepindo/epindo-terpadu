<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Program uji QA (SST, CASS, Thickness, Kalibrasi Internal, Kalibrasi Eksternal).
 */
class QaProgram extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'frequency', 'rule_generate', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function programLines()
    {
        return $this->hasMany(QaProgramLine::class, 'qa_program_id');
    }

    public function rotationPointers()
    {
        return $this->hasMany(QaRotationPointer::class, 'qa_program_id');
    }

    public function testSchedules()
    {
        return $this->hasMany(QaTestSchedule::class, 'qa_program_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeSst($query)
    {
        return $query->where('code', 'sst');
    }

    public function scopeCass($query)
    {
        return $query->where('code', 'cass');
    }

    public function scopeThickness($query)
    {
        return $query->where('code', 'thickness');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('code');
    }
}
