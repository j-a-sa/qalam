<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

abstract class ApiController
{
    protected function authorize(Request $request, string $ability, mixed $arguments = []): void
    {
        if (! $request->user()?->can($ability, $arguments)) {
            throw ApiException::forbidden();
        }
    }

    protected function created(JsonResource $resource, ?string $location = null): JsonResponse
    {
        $response = $resource->response()->setStatusCode(201);

        return $location ? $response->header('Location', $location) : $response;
    }

    protected function noContent(): \Illuminate\Http\Response
    {
        return response()->noContent();
    }

    protected function localeRule(): \Illuminate\Validation\Rules\In
    {
        return Rule::in(array_keys((array) config('qalam.locales')));
    }

    protected function defaultLocale(): string
    {
        return (string) (request()->attributes->get('api.default_locale') ?? Locales::default());
    }

    protected function withDocument(Request $request, array $data): array
    {
        if (array_key_exists('content', $data) && is_array($request->input('content'))) {
            $data['content'] = $request->input('content');
        }

        return $data;
    }
}
