<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\UserLevel;
use App\Support\MasterReplica;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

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

        // Kolom users.role tetap menjadi sumber saat user dibuat/diubah; role spatie ikut disamakan.
        static::saved(function (User $user): void {
            if ($user->role instanceof Role && ($user->wasRecentlyCreated || $user->wasChanged('role'))) {
                $user->syncRoles([$user->role->value]);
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
        return $this->hasRole(Role::SuperAdmin->value);
    }

    public function isManagement(): bool
    {
        return $this->hasRole(Role::Management->value);
    }

    public function isDivisionHead(): bool
    {
        return $this->hasRole(Role::DivisionHead->value);
    }

    public function isDepartmentHead(): bool
    {
        return $this->hasRole(Role::DepartmentHead->value);
    }

    public function canManageMaster(): bool
    {
        return $this->hasPermissionTo('master.manage');
    }

    public function canViewMaster(): bool
    {
        return $this->hasPermissionTo('master.view');
    }

    /**
     * Hak melihat CBD Calculator & Harga Part, diberikan lewat permission cbd.view
     * (super admin mendapatkannya dari role; lainnya diberi grant eksplisit).
     */
    public function canViewCbdAndPartPrice(): bool
    {
        return $this->hasPermissionTo('cbd.view');
    }

    /**
     * Daftar karyawan aktif untuk pilihan kepala unit (divisi/departemen).
     * Mengambil langsung dari data karyawan aktif HRD (`project_epindo.karyawan_all`, read-only),
     * dengan fallback ke tabel `users` lokal bila koneksi HRD tidak tersedia.
     */
    public static function employeeDirectory()
    {
        if (MasterReplica::isAvailable()) {
            try {
                $rows = MasterReplica::connection()
                    ->table('karyawan_all')
                    ->whereRaw("UPPER(TRIM(COALESCE(keterangan, ''))) = 'AKTIF'")
                    ->orderBy('nama')
                    ->get(['nik', 'nama', 'divisi', 'jabatan', 'lane']);

                if ($rows->isNotEmpty()) {
                    $prodLines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC1', 'PHC', 'PEN'];
                    $rank = static function (string $jabatan, string $divisi): int {
                        $j = strtoupper(trim($jabatan));
                        $d = strtoupper(trim($divisi));

                        return match (true) {
                            $d === 'PLANT MANAGER' => 1,
                            $j === 'MANAGER' => 2,
                            str_contains($j, 'SUPERVISOR') => 3,
                            str_contains($j, 'SENIOR LEADER') => 4,
                            str_contains($j, 'LEADER') => 5,
                            $j === 'STAFF' => 6,
                            str_contains($j, 'SENIOR OPERATOR') => 7,
                            default => 8,
                        };
                    };

                    return $rows
                        ->sort(function ($a, $b) use ($rank) {
                            $rc = $rank((string) ($a->jabatan ?? ''), (string) ($a->divisi ?? ''))
                                <=> $rank((string) ($b->jabatan ?? ''), (string) ($b->divisi ?? ''));

                            return $rc !== 0 ? $rc : strcasecmp((string) $a->nama, (string) $b->nama);
                        })
                        ->map(function ($e) use ($prodLines) {
                            $name = trim((string) $e->nama);
                            $nik = trim((string) ($e->nik ?? ''));
                            $divisi = strtoupper(trim((string) ($e->divisi ?? '')));
                            $jabatan = strtoupper(trim((string) ($e->jabatan ?? '')));
                            $lane = strtoupper(trim((string) ($e->lane ?? '')));
                            $laneClean = $lane === 'PHC1' ? 'PHC' : $lane;

                            if ($divisi === 'PRODUKSI' && $jabatan === 'SUPERVISOR' && in_array($lane, $prodLines, true)) {
                                $title = "Kepala Line Produksi {$laneClean}";
                            } else {
                                $title = trim($jabatan.($laneClean !== '' ? " / {$laneClean}" : ''));
                            }
                            if ($nik !== '') {
                                $title = ($title !== '' ? "{$title} · " : '')."NIK {$nik}";
                            }

                            return (object) [
                                'name' => $name,
                                'job_title' => $title !== '' ? $title : 'Karyawan Aktif HRD',
                                'role' => null,
                                'division' => (object) ['name' => $divisi !== '' ? $divisi : 'Lainnya'],
                            ];
                        })
                        ->values();
                }
            } catch (\Throwable) {
                // Fallback ke tabel users lokal
            }
        }

        return static::query()
            ->where('is_active', true)
            ->with(['division:id,name', 'department:id,name'])
            ->orderByRaw("CASE role WHEN 'management' THEN 1 WHEN 'division_head' THEN 2 WHEN 'department_head' THEN 3 WHEN 'staff' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get();
    }

    public function canInputFor(int $departmentId): bool
    {
        if (! $this->hasPermissionTo('kpi.input')) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return (int) $this->department_id === $departmentId;
    }

    public function canApproveFor(Department $department): bool
    {
        if (! $this->hasPermissionTo('kpi.approve')) {
            return false;
        }

        if ($this->isSuperAdmin() || $this->isManagement()) {
            return true;
        }

        if ($this->isDivisionHead()) {
            return $this->division_id !== null
                && (int) $this->division_id === (int) $department->division_id;
        }

        if ($this->isDepartmentHead()) {
            return $this->department_id !== null
                && (int) $this->department_id === (int) $department->id;
        }

        return false;
    }

    /**
     * ID departemen yang boleh dilihat. null berarti seluruh perusahaan.
     *
     * @return array<int>|null
     */
    public function visibleDepartmentIds(): ?array
    {
        if ($this->hasPermissionTo('company.view_all')) {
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
