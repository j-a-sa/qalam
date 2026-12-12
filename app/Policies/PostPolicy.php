<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('posts.view_any') || $user->can('pages.manage');
    }

    public function view(User $user, Post $post): bool
    {
        return $this->update($user, $post);
    }

    public function create(User $user): bool
    {
        return $user->can('posts.create') || $user->can('pages.manage');
    }

    public function update(User $user, Post $post): bool
    {
        if ($post->type === Post::TYPE_PAGE) {
            return $user->can('pages.manage');
        }

        return $user->can('posts.edit_any') || ($user->can('posts.edit_own') && $post->author_id === $user->id);
    }

    public function publish(User $user, ?Post $post = null, ?string $type = null): bool
    {
        if (($post?->type ?? $type) === Post::TYPE_PAGE) {
            return $user->can('pages.manage');
        }

        return $user->can('posts.publish') || ($user->can('posts.publish_own') && ($post === null || $post->author_id === null || $post->author_id === $user->id));
    }

    public function delete(User $user, Post $post): bool
    {
        if ($post->type === Post::TYPE_PAGE) {
            return $user->can('pages.manage');
        }

        return $user->can('posts.delete_any') || ($user->can('posts.delete_own') && $post->author_id === $user->id);
    }

    public function restore(User $user, Post $post): bool
    {
        return $this->delete($user, $post);
    }

    public function forceDelete(User $user, Post $post): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('posts.delete_any') || $user->can('pages.manage');
    }
}
