<?php

declare(strict_types=1);

namespace App\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/** RFC 9457 problem details for every error under /api/v1, titled and explained in the request's language. */
final class ProblemDetails
{
    public const TYPE_PREFIX = 'tag:qalamcms.com,2026:problem:';

    public static function applies(Request $request): bool
    {
        return $request->is('api/v1', 'api/v1/*');
    }

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $problem, $headers, $extra] = self::classify($e);

        $body = [
            'type' => self::TYPE_PREFIX.$problem,
            'title' => __("api.problems.{$problem}.title"),
            'status' => $status,
            'detail' => $e instanceof ApiException && $e->detail !== null ? $e->detail : __("api.problems.{$problem}.detail"),
            'instance' => '/'.ltrim($request->path(), '/'),
            'code' => $problem,
            ...$extra,
        ];

        return new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json', ...$headers], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function classify(Throwable $e): array
    {
        return match (true) {
            $e instanceof ApiException => [$e->status, $e->problem, [], $e->extra],
            $e instanceof ValidationException => [422, 'validation', [], ['errors' => $e->errors()]],
            $e instanceof AuthenticationException => [401, 'unauthenticated', ['WWW-Authenticate' => 'Bearer'], []],
            $e instanceof InvalidSignatureException => [403, 'invalid_signature', [], []],
            $e instanceof MissingAbilityException, $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [403, 'forbidden', [], []],
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'not_found', [], []],
            $e instanceof MethodNotAllowedHttpException => [405, 'method_not_allowed', $e->getHeaders(), []],
            $e instanceof ThrottleRequestsException => [429, 'too_many_requests', $e->getHeaders(), []],
            $e instanceof PostTooLargeException => [413, 'too_large', [], []],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $e->getStatusCode() >= 500 ? 'server_error' : 'http_error', $e->getHeaders(), []],
            default => [500, 'server_error', [], []],
        };
    }
}
