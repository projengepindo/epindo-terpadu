<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sertifikat kalibrasi eksternal dari laboratorium.
 */
class QaCalibrationCertificate extends Model
{
    use HasFactory;

    protected $fillable = [
        'qa_calibration_record_id', 'certificate_no', 'lab_name',
        'certificate_file_path', 'issue_date', 'expiry_date',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'expiry_date' => 'date',
    ];

    public function record(): BelongsTo
    {
        return $this->belongsTo(QaCalibrationRecord::class, 'qa_calibration_record_id');
    }
}
