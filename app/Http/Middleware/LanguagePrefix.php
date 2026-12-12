<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Controllers\FrontendController;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the /{locale}/... routes. They are registered for every language Qalam knows, so they
 * never depend on the database. A prefix that is not a prefixed language of this site (the language
 * is off, or is the default one now) moves permanently to the address without it when that address
 * exists; otherwise it is answered as it always was: a page with that slug, or the 404 page.
 */
class LanguagePrefix
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $locale = (string) $route->parameter('locale');
        $route->forgetParameter('locale');

        if (in_array($locale, Locales::prefixed(), true)) {
            return $next($request);
        }

        $path = $this->unprefixed($request, $locale);

        if ($path !== null) {
            $query = $request->getQueryString();

            return redirect()->to(url($path).($query ? '?'.$query : ''), 301);
        }

        return app(FrontendController::class)->fallback($request);
    }

    private function unprefixed(Request $request, string $locale): ?string
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }

        $path = '/'.ltrim(substr('/'.trim($request->path(), '/'), strlen($locale) + 1), '/');

        if ($path === '/' && Locales::servable('/'.$locale)) {
            return null;
        }

        return Locales::localizes($path) && Locales::servable($path) ? $path : null;
    }
}
