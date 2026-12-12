<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Plugins\PluginManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fails closed while an upgraded plugin is being re-activated by another request: this request could not
 * boot it, so rendering would run without its hooks (e.g. a members-only content gate). Answer a short
 * 503 instead, never cached, and let the client retry once the upgrade has finished.
 */
class PluginUpgradeGuard
{
    public const RETRY_AFTER = 5;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up') || app(PluginManager::class)->upgradesInProgress() === []) {
            return $next($request);
        }

        $request->attributes->set('qalam.no_cache', true);

        $headers = [
            'Retry-After' => (string) self::RETRY_AFTER,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ];

        if ($request->expectsJson()) {
            return response()->json(['message' => __('plugins.upgrading')], 503, $headers);
        }

        return response(e(__('plugins.upgrading')), 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
