<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Riwayat kalibrasi alat (internal dan eksternal).
 */
class QaCalibrationRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_calibration_tool_id', 'calibration_type', 'certificate_no',
        'calibrated_at', 'next_due_date', 'result', 'measured_value',
        'notes', 'technician_id',
    ];

    protected $casts = [
        'calibrated_at' => 'datetime',
        'next_due_date' => 'date',
        'result' => 'string',
        'measured_value' => 'decimal:2',
    ];

    public function tool(): BelongsTo
    {
        return $this->belongsTo(QaCalibrationTool::class, 'qa_calibration_tool_id');
    }

    public function certificate(): HasOne
    {
        return $this->hasOne(QaCalibrationCertificate::class, 'qa_calibration_record_id');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function scopePass($query)
    {
        return $query->where('result', 'pass');
    }

    public function scopeFail($query)
    {
        return $query->where('result', 'fail');
    }
}
