<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use App\Api\Abilities;
use App\Api\ApiException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'tokenCan')) {
            throw new AuthenticationException;
        }

        foreach ($abilities as $ability) {
            if (! $user->tokenCan($ability) && ! ($ability === Abilities::CONTENT_READ && $user->tokenCan(Abilities::CONTENT_WRITE))) {
                throw ApiException::missingAbility($ability);
            }
        }

        return $next($request);
    }
}
