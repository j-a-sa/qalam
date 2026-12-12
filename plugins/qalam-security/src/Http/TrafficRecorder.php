<?php

namespace QalamSecurity\Http;

use Closure;
use Illuminate\Http\Request;
use QalamSecurity\Firewall;
use QalamSecurity\Traffic;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records what the page beacon cannot see: pages not found, and pages served to bots and other
 * clients without JavaScript. A page not found loses its beacon so it is not counted twice.
 */
class TrafficRecorder
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() === 404 && Traffic::enabled()) {
            $content = $response->getContent();

            if (is_string($content) && str_contains($content, Traffic::MARKER)) {
                $response->setContent(Traffic::strip($content));
            }
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || Firewall::skipped($request) || $request->attributes->get(Traffic::RECORDED) || ! Traffic::enabled()) {
            return;
        }

        $status = $response->getStatusCode();

        if ($status === 404) {
            Traffic::record('not_found', $request, $status);
        } elseif (Traffic::bot((string) $request->userAgent())) {
            Traffic::record('view', $request, $status);
        }
    }
}
