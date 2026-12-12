<?php

declare(strict_types=1);

namespace App\Api\Middleware;

use App\Api\ApiException;
use App\Content\ContentTypes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureContentType
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $type = (string) $route->parameter('type');

        if (ContentTypes::type($type) === null) {
            throw ApiException::notFound();
        }

        $route->forgetParameter('type');
        $route->setParameter('type', $type);

        return $next($request);
    }
}
