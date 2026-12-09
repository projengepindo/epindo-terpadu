<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Management = 'management';
    case DivisionHead = 'division_head';
    case DepartmentHead = 'department_head';
    case Staff = 'staff';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Management => 'Manajemen',
            self::DivisionHead => 'Kepala Divisi',
            self::DepartmentHead => 'Kepala Departemen',
            self::Staff => 'Staf',
            self::Viewer => 'Pengamat',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'violet',
            self::Management => 'sky',
            self::DivisionHead => 'indigo',
            self::DepartmentHead => 'teal',
            self::Staff => 'slate',
            self::Viewer => 'zinc',
        };
    }

    /** Boleh mengelola master data (divisi, departemen, KPI, user, periode). */
    public function canManageMaster(): bool
    {
        return $this === self::SuperAdmin;
    }

    /** Boleh melihat data master (read-only). */
    public function canViewMaster(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Management, self::DivisionHead], true);
    }

    /** Boleh menginput realisasi KPI. */
    public function canInput(): bool
    {
        return in_array($this, [self::SuperAdmin, self::DepartmentHead, self::Staff], true);
    }

    /** Boleh mereview / approve realisasi. */
    public function canApprove(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Management, self::DivisionHead, self::DepartmentHead], true);
    }

    /** Melihat seluruh perusahaan (bukan hanya unit sendiri). */
    public function hasCompanyWideView(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Management, self::Viewer], true);
    }
}
