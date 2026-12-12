<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Cache\PageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CachePage
{
    public function __construct(private readonly PageCache $cache) {}

    public function handle(Request $request, Closure $next): Response
    {
        $generation = $this->cache->generation();

        $response = $next($request);

        if ($this->cache->shouldStore($request, $response)) {
            $this->cache->store($request, $response, $generation);
            $response->headers->set('X-Qalam-Cache', 'MISS');
        }

        return $response;
    }

    /** By now the global middleware (security headers) has run: keep the headers this cached page went out with. */
    public function terminate(Request $request, Response $response): void
    {
        if ($response->headers->get('X-Qalam-Cache') === 'MISS') {
            $this->cache->storeHeaders($response);
        }
    }
}
