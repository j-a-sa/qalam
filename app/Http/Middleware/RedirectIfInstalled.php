<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Installer\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::isInstalled()) {
            // No installed marker and the configured database is down: it may hold a live site, so the
            // installer stays closed, but there is no site to redirect to either.
            if (Installer::failedClosed()) {
                return response('Service temporarily unavailable.', 503, [
                    'Retry-After' => '60',
                    'Cache-Control' => 'no-store',
                    'Content-Type' => 'text/plain; charset=UTF-8',
                ]);
            }

            return redirect()->to(url('/'));
        }

        if (! Installer::allows($request->hasSession() ? $request->session()->get('installer.owner') : null)) {
            return response(__('installer.in_progress'), 403, [
                'Cache-Control' => 'no-store',
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return $next($request);
    }
}
