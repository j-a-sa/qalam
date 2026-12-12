<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Media;
use App\Models\User;

class MediaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('media.manage') || $user->can('media.upload');
    }

    public function view(User $user, Media $media): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Media $media): bool
    {
        return $user->can('media.manage') || $media->uploaded_by === $user->id;
    }

    public function delete(User $user, Media $media): bool
    {
        return $user->can('media.manage') || $media->uploaded_by === $user->id;
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('media.manage');
    }
}
