<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locales = array_keys(config('qalam.locales'));

        $locale = $user?->locale ?? $this->settings->get('general.default_locale', config('app.locale'));

        app()->setLocale(in_array($locale, $locales, true) ? $locale : config('app.locale'));

        return $next($request);
    }
}
