<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->isAdminIso();
    }

    public function update(User $user, User $model): bool
    {
        return $user->isAdminIso();
    }

    public function delete(User $user, User $model): bool
    {
        return $user->isAdminIso() && $user->id !== $model->id;
    }
}
