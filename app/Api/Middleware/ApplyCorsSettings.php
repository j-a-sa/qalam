<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use App\Api\ApiSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplyCorsSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/v1', 'api/v1/*')) {
            config(['cors.allowed_origins' => ApiSettings::corsOrigins()]);
        }

        return $next($request);
    }
}
