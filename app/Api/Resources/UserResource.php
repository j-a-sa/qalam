<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Abilities;
use App\Api\Support\Viewer;
use App\Models\User;
use Illuminate\Http\Request;

/** @property User $resource */
final class UserResource extends ApiResource
{
    protected function resourceName(): string
    {
        return 'user';
    }

    protected function payload(Request $request): array
    {
        $user = $this->resource;
        $viewer = Viewer::token($request);
        $private = $viewer !== null && ($viewer->is($user) || ($viewer->tokenCan(Abilities::USERS_READ) && $viewer->can('view', $user)));

        return [
            'id' => $user->id,
            'name' => $user->name,
            'slug' => $user->slug,
            'bio' => $user->bio,
            'url' => $user->authorUrl(),
            'email' => $this->when($private, fn () => $user->email),
            'locale' => $this->when($private, fn () => $user->locale),
            'roles' => $this->when($private, fn () => $user->getRoleNames()->values()->all()),
            'last_login_at' => $this->when($private, fn () => self::date($user->last_login_at)),
            'created_at' => $this->when($private, fn () => self::date($user->created_at)),
        ];
    }
}
