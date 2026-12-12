<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Core\Settings\SiteIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

final class IndexController
{
    public function __invoke(): JsonResponse
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'api/v1/') && ! $route->isFallback)
            ->map(fn (RouteDefinition $route) => implode('|', array_values(array_diff($route->methods(), ['HEAD']))).' /'.$route->uri())
            ->values()
            ->all();

        return response()->json(['data' => [
            'name' => SiteIdentity::title(),
            'url' => url('/'),
            'api' => url('/api/v1'),
            'version' => 'v1',
            'authentication' => 'Bearer',
            'docs' => url('/api/docs'),
            'routes' => $routes,
        ]], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
