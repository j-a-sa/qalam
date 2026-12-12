<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use App\Api\ApiException;
use App\Api\ApiSettings;
use App\Core\Maintenance\MaintenanceMode;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PrepareApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        $request->attributes->set('api.default_locale', Locales::default());
        app('translator')->setLocale($this->locale($request));

        if (! ApiSettings::enabled()) {
            throw new ApiException(404, 'api_disabled');
        }

        $maintenance = app(MaintenanceMode::class);

        if ($maintenance->mode() !== 'off' && ($request->bearerToken() ?? '') === '' && ! $maintenance->ipAllowed($request->ip())
            && ! $maintenance->healthCheck($request) && ! $maintenance->hasValidCookie($request)) {
            throw new ApiException(503, 'maintenance');
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app('translator')->getLocale());
        $response->headers->set('Vary', 'Accept-Language, Authorization', false);

        return $response;
    }

    private function locale(Request $request): string
    {
        $available = array_keys((array) config('qalam.locales'));
        $default = (string) $request->attributes->get('api.default_locale');

        if (! $request->headers->has('Accept-Language') || $available === []) {
            return in_array($default, $available, true) ? $default : (string) config('app.locale');
        }

        return (string) ($request->getPreferredLanguage($available) ?? $default);
    }
}
