<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function view(User $user, Tag $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function update(User $user, Tag $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function delete(User $user, Tag $model): bool
    {
        return $user->can('taxonomies.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('taxonomies.manage');
    }
}
