<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Plugins\HookDebugToolbar;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InjectHookDebugToolbar
{
    public function handle(Request $request, Closure $next): Response
    {
        return HookDebugToolbar::inject($next($request));
    }
}
