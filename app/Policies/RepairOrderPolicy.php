<?php

namespace App\Policies;

use App\Models\RepairOrder;
use App\Models\User;

class RepairOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, RepairOrder $order): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active && ($user->isRequester() || $user->isAdminIso());
    }

    public function update(User $user, RepairOrder $order): bool
    {
        return $user->is_active;
    }

    public function delete(User $user, RepairOrder $order): bool
    {
        return $user->isAdminIso();
    }

    public function signDiminta(User $user, RepairOrder $order): bool
    {
        return $user->canSignDiminta();
    }

    public function signDiperiksa(User $user, RepairOrder $order): bool
    {
        return $user->canSignDiperiksa();
    }

    public function signDiterima(User $user, RepairOrder $order): bool
    {
        return $user->canActAsReceiverSpk();
    }

    public function updateCommitmentDate(User $user, RepairOrder $order): bool
    {
        return $user->canActAsReceiverSpk() && ! $order->isCompleted();
    }

    public function controlProgress(User $user, RepairOrder $order): bool
    {
        return $user->canControlProgress();
    }

    public function proposeReschedule(User $user, RepairOrder $order): bool
    {
        return $user->canActAsReceiverSpk() && ! $order->isCompleted() && $order->pendingReschedule() === null;
    }

    public function decideReschedule(User $user, RepairOrder $order): bool
    {
        return $user->canApproveRescheduleFor($order) && $order->pendingReschedule() !== null;
    }

    public function signHandoverDibuat(User $user, RepairOrder $order): bool
    {
        return $user->canControlProgress();
    }

    public function signHandoverDiterima(User $user, RepairOrder $order): bool
    {
        return $user->canSignDiminta();
    }
}
