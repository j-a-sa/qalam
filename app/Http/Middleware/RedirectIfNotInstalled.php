<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Installer\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::isInstalled() || $request->is('install', 'install/*', 'up', 'qalam-health')) {
            return $next($request);
        }

        return redirect()->to(url('/install'));
    }
}
