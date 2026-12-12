<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\DemoGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Admin-panel auth middleware: the public demo administrator cannot open pages listed in
 * DemoGuard::BLOCKED_PAGES (e.g. the backup plugin's restore screen), whichever plugin registers them.
 * Their Livewire actions are blocked separately by DemoGuard's 'call' hook.
 */
class BlockDemoPages
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(DemoGuard::allowsPage($request->user(), self::pageClass($request)), 403);

        return $next($request);
    }

    private static function pageClass(Request $request): ?string
    {
        try {
            return $request->route()?->getControllerClass();
        } catch (Throwable) {
            return null;
        }
    }
}
