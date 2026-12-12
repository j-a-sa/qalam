<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use App\Api\ApiSettings;
use App\Core\Maintenance\MaintenanceMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class HeadlessMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ApiSettings::headless() || MaintenanceMode::alwaysPasses($request)) {
            return $next($request);
        }

        $frontend = ApiSettings::frontendUrl();

        if ($frontend !== null && in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return redirect()->away($frontend.'/'.ltrim($request->getRequestUri(), '/'), 302);
        }

        return response(__('api.headless.closed'), 404, ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }
}
