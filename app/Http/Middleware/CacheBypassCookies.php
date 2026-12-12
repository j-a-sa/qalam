<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page cache front door only skips visitors who carry qalam_auth (signed in) or qalam_nocache (a
 * message is waiting for the next page, e.g. after a form). Anonymous visitors who merely have a
 * session keep getting cached pages. Both cookies hold no secret: they only say "do not serve me a
 * cached page"; the application still decides who is signed in.
 */
class CacheBypassCookies
{
    public const SIGNED_IN = 'qalam_auth';

    public const MESSAGE = 'qalam_nocache';

    public const MESSAGE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->hasSession()) {
            if ($request->cookies->has(self::SIGNED_IN)) {
                $response->headers->clearCookie(self::SIGNED_IN, '/', config('session.domain'));
            }

            return $response;
        }

        $signedIn = Auth::hasUser() || ($request->cookies->has(self::SIGNED_IN) && Auth::check());

        if ($signedIn && ! $request->cookies->has(self::SIGNED_IN)) {
            $response->headers->setCookie($this->cookie(self::SIGNED_IN, (int) config('session.lifetime', 120) * 60));
        } elseif (! $signedIn && $request->cookies->has(self::SIGNED_IN)) {
            $response->headers->clearCookie(self::SIGNED_IN, '/', config('session.domain'));
        }

        if ($request->session()->get('_flash.new', []) !== [] || $request->session()->has('errors')) {
            $response->headers->setCookie($this->cookie(self::MESSAGE, self::MESSAGE_SECONDS));
        }

        return $response;
    }

    private function cookie(string $name, int $seconds): Cookie
    {
        return Cookie::create($name, '1', time() + max(60, $seconds), '/', config('session.domain'), (bool) config('session.secure'), true, false, 'lax');
    }
}
