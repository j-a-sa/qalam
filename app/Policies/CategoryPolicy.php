<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function view(User $user, Category $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function update(User $user, Category $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function delete(User $user, Category $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }
}
