<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mengisi katalog role dan permission ERP, lalu memetakan role lama (users.role) ke
 * erp_model_has_roles. Hak "Staf/Ka.Dept/Ka.Div Marketing-Engineering-Produksi" yang
 * dulu ditebak dari teks divisi/jabatan dibekukan di sini menjadi grant permission
 * cbd.view yang eksplisit, sehingga kode tidak lagi mencocokkan teks.
 *
 * Migrasi ini aman dijalankan ulang: semua insert memakai insertOrIgnore.
 */
return new class extends Migration
{
    private const GUARD = 'web';

    private const USER_MODEL = 'App\\Models\\User';

    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'super_admin' => ['master.manage', 'master.view', 'kpi.input', 'kpi.approve', 'company.view_all', 'cbd.view'],
        'management' => ['master.view', 'kpi.approve', 'company.view_all'],
        'division_head' => ['master.view', 'kpi.approve'],
        'department_head' => ['kpi.input', 'kpi.approve'],
        'staff' => ['kpi.input'],
        'viewer' => ['company.view_all'],
    ];

    public function up(): void
    {
        if (! $this->tablesExist()) {
            return;
        }

        $now = now();

        $permissionNames = collect(self::ROLE_PERMISSIONS)->flatten()->unique()->values();

        DB::table('erp_roles')->insertOrIgnore(
            collect(array_keys(self::ROLE_PERMISSIONS))
                ->map(fn (string $name): array => ['name' => $name, 'guard_name' => self::GUARD, 'created_at' => $now, 'updated_at' => $now])
                ->all(),
        );

        DB::table('erp_permissions')->insertOrIgnore(
            $permissionNames
                ->map(fn (string $name): array => ['name' => $name, 'guard_name' => self::GUARD, 'created_at' => $now, 'updated_at' => $now])
                ->all(),
        );

        $roleIds = DB::table('erp_roles')->where('guard_name', self::GUARD)->pluck('id', 'name');
        $permissionIds = DB::table('erp_permissions')->where('guard_name', self::GUARD)->pluck('id', 'name');

        $rolePermissionRows = [];
        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            foreach ($permissions as $permissionName) {
                $rolePermissionRows[] = [
                    'role_id' => $roleIds[$roleName],
                    'permission_id' => $permissionIds[$permissionName],
                ];
            }
        }
        DB::table('erp_role_has_permissions')->insertOrIgnore($rolePermissionRows);

        $users = DB::table('users')
            ->leftJoin('divisions', 'divisions.id', '=', 'users.division_id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->get([
                'users.id', 'users.role', 'users.job_title', 'users.department_label', 'users.role_title',
                'divisions.name as division_name', 'departments.name as department_name',
            ]);

        $roleRows = [];
        $cbdRows = [];
        foreach ($users as $user) {
            $roleName = (string) $user->role;
            if (! isset($roleIds[$roleName])) {
                continue;
            }

            $roleRows[] = [
                'role_id' => $roleIds[$roleName],
                'model_type' => self::USER_MODEL,
                'model_id' => $user->id,
            ];

            if ($roleName !== 'super_admin' && $this->matchedCbdTextRule($roleName, $user)) {
                $cbdRows[] = [
                    'permission_id' => $permissionIds['cbd.view'],
                    'model_type' => self::USER_MODEL,
                    'model_id' => $user->id,
                ];
            }
        }

        foreach (array_chunk($roleRows, 500) as $chunk) {
            DB::table('erp_model_has_roles')->insertOrIgnore($chunk);
        }
        foreach (array_chunk($cbdRows, 500) as $chunk) {
            DB::table('erp_model_has_permissions')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        // Rollback dilarang di production (database dipakai bersama). Tidak ada aksi.
    }

    private function tablesExist(): bool
    {
        foreach (['erp_roles', 'erp_permissions', 'erp_role_has_permissions', 'erp_model_has_roles', 'erp_model_has_permissions', 'users', 'divisions', 'departments'] as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Aturan lama dari User::canViewCbdAndPartPrice(), dibekukan untuk satu kali pemindahan.
     */
    private function matchedCbdTextRule(string $roleName, object $user): bool
    {
        $unitText = strtolower(trim(implode(' ', array_filter([
            $user->division_name,
            $user->department_name,
            $user->department_label,
            $user->job_title,
            $user->role_title,
        ]))));

        $isMarketing = str_contains($unitText, 'market') || (bool) preg_match('/\bmkt\b/', $unitText);
        $isEngineering = str_contains($unitText, 'engineer') || (bool) preg_match('/\beng\b/', $unitText);
        $isProduksi = str_contains($unitText, 'prod');

        return match ($roleName) {
            'staff' => $isMarketing,
            'department_head' => $isMarketing || $isEngineering,
            'division_head' => $isMarketing || $isEngineering || $isProduksi,
            default => false,
        };
    }
};
