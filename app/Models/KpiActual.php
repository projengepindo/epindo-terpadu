<?php

namespace App\Models;

use App\Enums\ActualStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiActual extends Model
{
    use HasFactory;

    protected $fillable = [
        'kpi_id', 'kpi_period_id', 'actual_value', 'note', 'evidence_path', 'evidence_name',
        'source', 'status', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = [
        'actual_value' => 'decimal:4',
        'status' => ActualStatus::class,
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function kpi(): BelongsTo
    {
        return $this->belongsTo(Kpi::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(KpiPeriod::class, 'kpi_period_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    public function hasEvidence(): bool
    {
        return ! empty($this->evidence_path);
    }

    public function isEvidencePdf(): bool
    {
        return $this->hasEvidence() && str_ends_with(strtolower((string) $this->evidence_path), '.pdf');
    }

    /**
     * Realisasi yang menunggu review oleh user tertentu.
     */
    public function scopePendingReviewFor($query, User $user)
    {
        $visible = $user->visibleDepartmentIds();

        return $query->where('status', ActualStatus::Submitted)
            ->when(! $user->isSuperAdmin(), function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->whereNull('submitted_by')
                        ->orWhere('submitted_by', '!=', $user->id);
                });
            })
            ->whereHas('kpi.department', function ($q) use ($visible) {
                if ($visible !== null) {
                    $q->whereIn('id', $visible);
                }
            });
    }
}
