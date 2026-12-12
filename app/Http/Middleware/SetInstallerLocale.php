<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetInstallerLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('qalam.locales'));
        $requested = $request->query('lang');

        if (is_string($requested) && in_array($requested, $locales, true)) {
            $request->session()->put('installer.locale', $requested);
        }

        $locale = $request->session()->get('installer.locale', config('app.locale'));

        app()->setLocale(in_array($locale, $locales, true) ? $locale : 'ar');

        return $next($request);
    }
}
