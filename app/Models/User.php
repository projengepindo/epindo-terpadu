<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserLevel;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'job_title',
        'division_id', 'department_id', 'is_active', 'last_login_at',
        // Kolom ERP / ISO 9001
        'department_label', 'production_line', 'role_title', 'level',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Mengisi kolom legacy `username` (NOT NULL tanpa default) dengan email saat user dibuat.
     * Hanya berlaku jika kolom tersebut ada di tabel users.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if ($user->username === null && $user->email !== null && Schema::hasColumn($user->getTable(), 'username')) {
                $user->setAttribute('username', $user->email);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'level' => UserLevel::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // ------------------------------------------------------------------
    // RBAC KPI
    // ------------------------------------------------------------------

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function isManagement(): bool
    {
        return $this->role === Role::Management;
    }

    public function isDivisionHead(): bool
    {
        return $this->role === Role::DivisionHead;
    }

    public function isDepartmentHead(): bool
    {
        return $this->role === Role::DepartmentHead;
    }

    public function isStaff(): bool
    {
        return $this->role === Role::Staff;
    }

    public function canManageMaster(): bool
    {
        return $this->role->canManageMaster();
    }

    public function canViewMaster(): bool
    {
        return $this->role->canViewMaster();
    }

    /**
     * Daftar karyawan aktif untuk pilihan kepala unit (divisi/departemen).
     */
    public static function employeeDirectory()
    {
        return static::query()
            ->where('is_active', true)
            ->with(['division:id,name', 'department:id,name'])
            ->orderByRaw("CASE role WHEN 'management' THEN 1 WHEN 'division_head' THEN 2 WHEN 'department_head' THEN 3 WHEN 'staff' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get();
    }

    public function canInputFor(int $departmentId): bool
    {
        if (! $this->role->canInput()) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return (int) $this->department_id === $departmentId;
    }

    public function canApproveFor(Department $department): bool
    {
        if (! $this->role->canApprove()) {
            return false;
        }

        return match ($this->role) {
            Role::SuperAdmin, Role::Management => true,
            Role::DivisionHead => $this->division_id !== null
                && (int) $this->division_id === (int) $department->division_id,
            Role::DepartmentHead => $this->department_id !== null
                && (int) $this->department_id === (int) $department->id,
            default => false,
        };
    }

    /**
     * ID departemen yang boleh dilihat. null berarti seluruh perusahaan.
     *
     * @return array<int>|null
     */
    public function visibleDepartmentIds(): ?array
    {
        if ($this->role->hasCompanyWideView()) {
            return null;
        }

        if ($this->isDivisionHead() && $this->division_id) {
            return Department::where('division_id', $this->division_id)->pluck('id')->all();
        }

        return $this->department_id ? [(int) $this->department_id] : [];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // ------------------------------------------------------------------
    // RBAC ERP / ISO 9001 (level 1-4)
    // ------------------------------------------------------------------

    public function isRequester(): bool
    {
        return $this->level === UserLevel::Requester || $this->isSuperAdmin();
    }

    public function isExaminer(): bool
    {
        return $this->level === UserLevel::Examiner || $this->isSuperAdmin();
    }

    public function isReceiverSpk(): bool
    {
        return $this->level === UserLevel::ReceiverSpk || $this->isSuperAdmin();
    }

    public function isAdminIso(): bool
    {
        return $this->level === UserLevel::AdminIso || $this->isSuperAdmin();
    }

    public function canSignDiminta(): bool
    {
        return $this->isAdminIso()
            || in_array($this->level, [UserLevel::Requester], true);
    }

    public function canSignDiperiksa(): bool
    {
        return $this->isAdminIso()
            || in_array($this->level, [UserLevel::Examiner], true);
    }

    public function canActAsReceiverSpk(): bool
    {
        return $this->isAdminIso()
            || in_array($this->level, [UserLevel::ReceiverSpk], true);
    }

    public function canControlProgress(): bool
    {
        return $this->canActAsReceiverSpk();
    }

    public function canApproveRescheduleFor(RepairOrder $order): bool
    {
        if ($this->isAdminIso()) {
            return true;
        }

        if (! $this->isRequester()) {
            return false;
        }

        if ($order->requester_id === $this->id || $order->diminta_by === $this->id) {
            return true;
        }

        if ($this->production_line && strtoupper($this->production_line) === strtoupper($order->dari_line)) {
            return true;
        }

        return $this->department_label !== null
            && str_contains(strtoupper((string) $this->department_label), strtoupper($order->dari_line));
    }

    public function levelValue(): int
    {
        return $this->level instanceof UserLevel ? $this->level->value : (int) ($this->level ?? 0);
    }
}
