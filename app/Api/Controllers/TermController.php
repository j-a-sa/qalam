<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Api\Resources\TermResource;
use App\Api\Support\ListQuery;
use App\Models\Category;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class TermController extends ApiController
{
    private const MODELS = ['category' => Category::class, 'tag' => Tag::class];

    public function index(Request $request, string $taxonomy): AnonymousResourceCollection
    {
        $list = ListQuery::make($request, [
            'locale' => ['nullable', 'string', $this->localeRule()],
            'slug' => ['nullable', 'string', 'max:190'],
            'parent' => ['nullable', 'integer', 'min:0'],
            'hide_empty' => ['nullable', 'in:0,1,true,false'],
        ]);
        $list->includes([]);
        $list->fieldsFor(TermResource::class);
        $query = $this->query($taxonomy)->withCount(['posts' => fn (Builder $q) => $q->published()]);

        foreach (['locale', 'slug'] as $column) {
            if (is_string($value = $request->query($column)) && $value !== '') {
                $query->where($column, $value);
            }
        }

        if ($taxonomy === 'category' && $request->filled('parent')) {
            (int) $request->query('parent') === 0 ? $query->whereNull('parent_id') : $query->where('parent_id', (int) $request->query('parent'));
        }

        if ($request->boolean('hide_empty')) {
            $query->whereHas('posts', fn (Builder $q) => $q->published());
        }

        $list->search($query, ['name', 'slug']);
        $list->sort($query, ['name', 'slug', 'id', 'posts_count'], 'name', ['posts_count']);

        return TermResource::collection($query->paginate($list->perPage(50))->withQueryString());
    }

    public function show(Request $request, string $id, string $taxonomy): TermResource
    {
        $list = ListQuery::make($request);
        $list->includes([]);
        $list->fieldsFor(TermResource::class);
        $query = $this->query($taxonomy)->withCount(['posts' => fn (Builder $q) => $q->published()]);
        ctype_digit($id) ? $query->whereKey((int) $id) : $query->where('slug', $id);

        return new TermResource($query->first() ?? throw ApiException::notFound());
    }

    public function store(Request $request, string $taxonomy): JsonResponse
    {
        $class = self::MODELS[$taxonomy];
        $this->authorize($request, 'create', $class);
        $data = $request->validate($this->rules($taxonomy, null));
        $term = new $class;
        $term->fill($data + ['locale' => $this->defaultLocale()])->save();

        return $this->created(new TermResource($term->fresh()), url('/api/v1/'.($taxonomy === 'category' ? 'categories' : 'tags').'/'.$term->id));
    }

    public function update(Request $request, string $id, string $taxonomy): TermResource
    {
        $term = $this->find($taxonomy, $id);
        $this->authorize($request, 'update', $term);
        $term->fill($request->validate($this->rules($taxonomy, $term)))->save();

        return new TermResource($term->fresh());
    }

    public function destroy(Request $request, string $id, string $taxonomy): \Illuminate\Http\Response
    {
        $term = $this->find($taxonomy, $id);
        $this->authorize($request, 'delete', $term);
        $term->delete();

        return $this->noContent();
    }

    private function query(string $taxonomy): Builder
    {
        return (self::MODELS[$taxonomy])::query();
    }

    private function find(string $taxonomy, string $id): Model
    {
        $query = $this->query($taxonomy);
        ctype_digit($id) ? $query->whereKey((int) $id) : $query->where('slug', $id);

        return $query->first() ?? throw ApiException::notFound();
    }

    private function rules(string $taxonomy, ?Model $term): array
    {
        $rules = [
            'name' => [$term ? 'sometimes' : 'required', 'string', 'max:120'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:190'],
            'locale' => ['sometimes', 'string', $this->localeRule()],
        ];

        if ($taxonomy !== 'category') {
            return $rules;
        }

        return $rules + [
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('categories', 'id'), Rule::notIn([$term?->id ?? 0])],
        ];
    }
}
