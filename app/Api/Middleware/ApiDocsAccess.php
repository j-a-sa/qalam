<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class ApiDocsAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }

        abort_unless(Gate::allows('viewApiDocs'), 403);

        return $next($request);
    }
}
