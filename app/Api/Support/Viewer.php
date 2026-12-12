<?php

declare(strict_types=1);

namespace App\Api\Support;

use App\Api\Abilities;
use App\Models\User;
use Illuminate\Http\Request;

/** The token user behind a request that may also be anonymous (public reads). */
final class Viewer
{
    public static function token(Request $request): ?User
    {
        $user = $request->user('sanctum');

        return $user instanceof User && $user->currentAccessToken() !== null ? $user : null;
    }

    public static function reader(Request $request): ?User
    {
        $user = self::token($request);

        return $user !== null && ($user->tokenCan(Abilities::CONTENT_READ) || $user->tokenCan(Abilities::CONTENT_WRITE)) ? $user : null;
    }

    public static function can(Request $request, string $ability, string $permissionCheck, mixed $arguments = []): bool
    {
        $user = self::token($request);

        return $user !== null && $user->tokenCan($ability) && $user->can($permissionCheck, $arguments);
    }
}
