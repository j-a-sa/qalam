<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Content\ScheduledPublisher;
use App\Installer\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Publishes due scheduled posts after the response was sent (terminate), throttled to once a minute, so
 * scheduled posts appear also on hosts where the cron job was never set up.
 */
class PublishDuePosts
{
    public function __construct(private readonly ScheduledPublisher $publisher) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (Installer::isInstalled()) {
                $this->publisher->publishDueThrottled();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
