<?php

namespace App\Models;

use App\Enums\RepairStatus;
use App\Enums\RescheduleStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'nomor',
    'tanggal_request',
    'waktu_request',
    'kepada',
    'dari_line',
    'maintenance_machine_id',
    'source_pm_execution_id',
    'nama_alat',
    'detail',
    'penyebab',
    'sketch_path',
    'initial_commitment_date',
    'effective_commitment_date',
    'commitment_set_by_spk',
    'requester_id',
    'status',
    'tipe',
    'revision_note',
    'diminta_by',
    'diminta_name',
    'diminta_role',
    'diminta_at',
    'diminta_signature_path',
    'diperiksa_by',
    'diperiksa_name',
    'diperiksa_role',
    'diperiksa_at',
    'diperiksa_signature_path',
    'diterima_by',
    'diterima_name',
    'diterima_role',
    'diterima_at',
    'diterima_signature_path',
    'tindakan',
    'hasil_pekerjaan',
    'started_at',
    'completed_at',
    'repair_hours',
    'downtime_hours',
    'time_keterangan',
    'handover_dibuat_by',
    'handover_dibuat_name',
    'handover_dibuat_at',
    'handover_dibuat_signature_path',
    'handover_diterima_by',
    'handover_diterima_name',
    'handover_diterima_at',
    'handover_diterima_signature_path',
])]
class RepairOrder extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'tanggal_request' => 'date',
            'initial_commitment_date' => 'date',
            'effective_commitment_date' => 'date',
            'commitment_set_by_spk' => 'boolean',
            'status' => RepairStatus::class,
            'diminta_at' => 'datetime',
            'diperiksa_at' => 'datetime',
            'diterima_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'handover_dibuat_at' => 'datetime',
            'handover_diterima_at' => 'datetime',
            'repair_hours' => 'float',
            'downtime_hours' => 'float',
        ];
    }

    public function isStopDowntime(): bool
    {
        $tipe = strtoupper(trim((string) $this->tipe));

        return in_array($tipe, ['STOP', 'STOP LINE'], true);
    }

    public function maintenanceMachine(): BelongsTo
    {
        return $this->belongsTo(MaintenanceMachine::class);
    }

    public function sourcePmExecution(): BelongsTo
    {
        return $this->belongsTo(MaintenancePmExecution::class, 'source_pm_execution_id');
    }

    public function effectiveOeeDowntimeHours(): float
    {
        return $this->isStopDowntime() ? (float) $this->downtime_hours : 0.0;
    }

    public function effectiveRepairHours(): float
    {
        if ($this->isStopDowntime()) {
            return (float) $this->repair_hours;
        }

        // Selain status STOP/STOP LINE, seluruh waktu pengerjaan dihitung sebagai Repair (bukan Downtime)
        $repair = (float) $this->repair_hours;
        $dt = (float) $this->downtime_hours;

        return $repair > 0 ? $repair : $dt;
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(RepairOrderJob::class)->orderBy('sort_order');
    }

    public function spareparts(): HasMany
    {
        return $this->hasMany(RepairOrderSparepart::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(RepairOrderPhoto::class);
    }

    public function workers(): HasMany
    {
        return $this->hasMany(RepairOrderWorker::class)->orderBy('slot');
    }

    public function reschedules(): HasMany
    {
        return $this->hasMany(RepairOrderReschedule::class)->orderBy('created_at');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class)->latest('created_at');
    }

    public function getProgressPercentAttribute(): int
    {
        $jobs = $this->relationLoaded('jobs') ? $this->jobs : $this->jobs()->get();
        if ($jobs->isEmpty()) {
            return 0;
        }

        $total = $jobs->sum(function (RepairOrderJob $job) {
            $unit = max(0.01, (float) $job->unit);
            $real = min($unit, max(0.0, (float) $job->realisasi));

            return ($real / $unit) * 100;
        });

        return (int) round($total / $jobs->count());
    }

    public function isCompleted(): bool
    {
        return $this->status === RepairStatus::Completed || $this->progress_percent >= 100;
    }

    public function pendingReschedule(): ?RepairOrderReschedule
    {
        $list = $this->relationLoaded('reschedules') ? $this->reschedules : $this->reschedules()->get();

        return $list->first(fn (RepairOrderReschedule $r) => $r->status === RescheduleStatus::Pending);
    }

    public function approvedReschedulesCount(): int
    {
        $list = $this->relationLoaded('reschedules') ? $this->reschedules : $this->reschedules()->get();

        return $list->filter(fn (RepairOrderReschedule $r) => $r->status === RescheduleStatus::Approved)->count();
    }

    public function publicAssetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    public function publicAssetBase64(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (str_starts_with($path, 'data:image/')) {
            return $path;
        }

        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';
        $data = base64_encode(Storage::disk('public')->get($path));

        return "data:{$mime};base64,{$data}";
    }
}
