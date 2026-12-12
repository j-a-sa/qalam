<?php

declare(strict_types=1);

namespace App\Api\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Pagination, sorting, ?include= and ?fields= for list and item endpoints. */
final class ListQuery
{
    public const RULES = [
        'page' => ['nullable', 'integer', 'min:1'],
        'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        'sort' => ['nullable', 'string', 'max:100'],
        'include' => ['nullable', 'string', 'max:200'],
        'fields' => ['nullable', 'string', 'max:500'],
        'search' => ['nullable', 'string', 'min:2', 'max:100'],
    ];

    public function __construct(private readonly Request $request) {}

    public static function make(Request $request, array $rules = []): self
    {
        $request->validate([...self::RULES, ...$rules]);

        return new self($request);
    }

    public function perPage(int $default = 20): int
    {
        return max(1, min(100, (int) $this->request->query('per_page', (string) $default)));
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        $value = $this->request->query($key);

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), fn (string $item) => $item !== '')));
    }

    /** @return list<string> */
    public function includes(array $allowed): array
    {
        $requested = $this->list('include');
        $unknown = array_diff($requested, $allowed);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['include' => __('api.validation.unknown_values', ['values' => implode(', ', $unknown), 'allowed' => implode(', ', $allowed)])]);
        }

        $this->request->attributes->set('api.includes', $requested);

        return $requested;
    }

    public function fieldsFor(string $resourceClass): void
    {
        $fields = $this->list('fields');

        if ($fields !== []) {
            $this->request->attributes->set('api.fields', [$resourceClass => $fields]);
        }
    }

    public function sort(Builder $query, array $allowed, string $default, array $aliases = []): Builder
    {
        $keys = $this->list('sort') ?: [$default];

        foreach ($keys as $key) {
            $column = ltrim($key, '-');

            if (! in_array($column, $allowed, true)) {
                throw ValidationException::withMessages(['sort' => __('api.validation.unknown_values', ['values' => $column, 'allowed' => implode(', ', $allowed)])]);
            }

            $query->orderBy(in_array($column, $aliases, true) ? $column : $query->qualifyColumn($column), str_starts_with($key, '-') ? 'desc' : 'asc');
        }

        return $query->orderBy($query->qualifyColumn('id'), 'desc');
    }

    public function search(Builder $query, array $columns): Builder
    {
        $term = $this->request->query('search');

        if (! is_string($term) || trim($term) === '') {
            return $query;
        }

        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($q->qualifyColumn($column), 'like', $like);
            }
        });
    }

    public static function idsOrSlugs(string $value): array
    {
        $items = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $item) => $item !== ''));

        return [
            array_map('intval', array_filter($items, fn (string $item) => ctype_digit($item))),
            array_values(array_filter($items, fn (string $item) => ! ctype_digit($item))),
        ];
    }
}
