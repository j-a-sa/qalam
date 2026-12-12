<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Plugins\Hooks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FrontendHooks
{
    public function handle(Request $request, Closure $next): Response
    {
        $intercepted = Hooks::applyTypedFilters(Response::class.'|null', 'frontend.intercept', null, $request);

        if ($intercepted instanceof Response) {
            return Hooks::applyTypedFilters(Response::class, 'frontend.response', $intercepted, $request);
        }

        $response = $next($request);

        return Hooks::applyTypedFilters(Response::class, 'frontend.response', $response, $request);
    }
}
