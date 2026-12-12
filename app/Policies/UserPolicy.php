<?php

declare(strict_types=1);

namespace App\Policies;

use App\Demo\DemoGuard;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('users.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('users.manage');
    }

    /** Managing users is not enough to change an admin's email or password: that would take over the admin account. */
    public function update(User $user, User $model): bool
    {
        return $user->can('users.manage') && ($user->is($model) || ! $model->hasRole(DemoGuard::PROTECTED_ROLE) || DemoGuard::mayGrantAdmin($user));
    }

    public function delete(User $user, User $model): bool
    {
        return $user->can('users.manage') && $user->isNot($model) && (! $model->hasRole(DemoGuard::PROTECTED_ROLE) || DemoGuard::mayGrantAdmin($user));
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('users.manage');
    }
}
