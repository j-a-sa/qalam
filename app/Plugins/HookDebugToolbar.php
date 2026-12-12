<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Filament\Clusters\MaintenanceTools;
use Symfony\Component\HttpFoundation\Response;

final class HookDebugToolbar
{
    public static function visible(): bool
    {
        return app(HookProfiler::class)->enabled() && MaintenanceTools::isSuperAdmin(auth()->user());
    }

    public static function render(): string
    {
        if (! self::visible()) {
            return '';
        }

        return view('admin.hook-debug', ['report' => app(HookProfiler::class)->report()])->render();
    }

    public static function inject(Response $response): Response
    {
        $content = $response->getContent();

        if (! is_string($content) || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || ! self::visible()) {
            return $response;
        }

        $position = strripos($content, '</body>');

        if ($position === false) {
            return $response;
        }

        $response->setContent(substr_replace($content, self::render(), $position, 0));

        return $response;
    }
}
