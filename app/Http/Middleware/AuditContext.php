<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Audit\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tags audit entries made while handling a request as web or api, and records every API change request. */
class AuditContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $api = $request->is('api/*');
        Audit::setSource($api ? 'api' : 'web');

        try {
            $response = $next($request);

            if ($api && ! $request->isMethodSafe() && $request->user()) {
                Audit::record('api.request', $request->method().' /'.ltrim($request->path(), '/'), array_filter([
                    'route' => $request->route()?->getName(),
                    'status' => $response->getStatusCode(),
                    'token' => $request->user()?->currentAccessToken()?->name ?? null,
                ], fn ($value) => $value !== null));
            }

            return $response;
        } finally {
            Audit::setSource(null);
        }
    }
}
