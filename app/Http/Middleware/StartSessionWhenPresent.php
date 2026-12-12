<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

class StartSessionWhenPresent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->cookies->has((string) config('session.cookie')) || $request->hasSession()) {
            return $next($request);
        }

        return app(EncryptCookies::class)->handle($request, fn (Request $r) => app(StartSession::class)->handle($r, $next));
    }
}
