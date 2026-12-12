<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Plugins\Hooks;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class ApiResource extends JsonResource
{
    abstract protected function resourceName(): string;

    abstract protected function payload(Request $request): array;

    public function toArray(Request $request): array
    {
        $data = $this->filter($this->payload($request));
        $fields = ((array) $request->attributes->get('api.fields', []))[static::class] ?? null;

        if (is_array($fields)) {
            $data = array_intersect_key($data, array_flip([...$fields, 'id']));
        }

        return (array) Hooks::applyTypedFilters('array', 'api.response.'.$this->resourceName(), $data, $this->resource, $request);
    }

    protected function includes(Request $request, string $name): bool
    {
        return in_array($name, (array) $request->attributes->get('api.includes', []), true);
    }

    protected static function date(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : null;
    }
}
