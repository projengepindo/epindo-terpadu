<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\MarketingNewPart;
use App\Models\User;

class NewPartPolicy
{
    private function unitText(User $user): string
    {
        return strtolower(trim(implode(' ', array_filter([
            $user->division?->name,
            $user->department?->name,
            $user->department_label,
            $user->job_title,
            $user->role_title,
        ]))));
    }

    private function isMarketingUnit(User $user): bool
    {
        $u = $this->unitText($user);

        return str_contains($u, 'market') || str_contains($u, 'cso') || (bool) preg_match('/\bmkt\b/', $u);
    }

    private function isEngineeringUnit(User $user): bool
    {
        $u = $this->unitText($user);

        return str_contains($u, 'engineer') || (bool) preg_match('/\beng\b/', $u);
    }

    private function isProduksiUnit(User $user): bool
    {
        return str_contains($this->unitText($user), 'prod');
    }

    private function isQualityUnit(User $user): bool
    {
        $u = $this->unitText($user);

        return str_contains($u, 'quality') || (bool) preg_match('/\b(qa|qc)\b/', $u);
    }

    /** Melihat CBD Calculator & Harga Part (Staff Marketing, Ka.Div Marketing/Engineering/Produksi, Super Admin). */
    public function viewCbdAndPrice(User $user): bool
    {
        return $user->canViewCbdAndPartPrice();
    }

    /** Input / edit data Marketing New Part (terima gambar, penawaran, permintaan Jig Marketing, negosiasi draft). */
    public function editMarketing(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasAnyRole([Role::Staff->value, Role::DepartmentHead->value, Role::DivisionHead->value])
            && $this->isMarketingUnit($user);
    }

    /** Input / edit data Engineering (Trial Report, QCPC, Realisasi & Closing Jig). */
    public function editEngineering(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasAnyRole([Role::Staff->value, Role::DepartmentHead->value, Role::DivisionHead->value])
            && $this->isEngineeringUnit($user);
    }

    /** Approval Trial Report & QCPC oleh Kepala Engineering (Ka.Eng) / Ka.Div Engineering / Super Admin. */
    public function approveKaEngineering(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasAnyRole([Role::DivisionHead->value, Role::DepartmentHead->value])
            && $this->isEngineeringUnit($user);
    }

    /** TTD Digital QUALITY CHECK oleh Supervisor / Ka.Dept / Ka.Div QA/QC / Super Admin. */
    public function signQualitySupervisor(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->isQualityUnit($user)
            && $user->hasAnyRole(['division_head', 'department_head', 'supervisor', 'staff']);
    }

    /** TTD Digital Kepala Divisi Marketing pada Form Penawaran Hasil Negosiasi. */
    public function signKaDivMarketing(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasAnyRole([Role::DivisionHead->value, Role::DepartmentHead->value])
            && $this->isMarketingUnit($user);
    }

    /** TTD Digital Kepala Divisi Produksi pada Form Penawaran Hasil Negosiasi. */
    public function signKaDivProduksi(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasAnyRole([Role::DivisionHead->value, Role::DepartmentHead->value])
            && $this->isProduksiUnit($user);
    }

    /** Buka kunci (Revisi) dokumen yang sudah Approved (khusus Super Admin / Ka.Div terkait). */
    public function unlockApproved(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasRole(Role::DivisionHead->value)
            && ($this->isMarketingUnit($user) || $this->isEngineeringUnit($user) || $this->isProduksiUnit($user));
    }

    /** Batalkan / arsipkan New Part yang ditolak/batal (belum dipromosikan Regular). */
    public function cancel(User $user, ?MarketingNewPart $newPart = null): bool
    {
        if ($newPart && $newPart->stage === 'promoted_regular') {
            return false;
        }

        return $this->editMarketing($user) || $this->unlockApproved($user);
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MarketingNewPart $marketingNewPart): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->editMarketing($user);
    }

    public function update(User $user, MarketingNewPart $marketingNewPart): bool
    {
        return $this->editMarketing($user) || $this->editEngineering($user);
    }

    public function delete(User $user, MarketingNewPart $marketingNewPart): bool
    {
        return $user->isSuperAdmin();
    }
}
