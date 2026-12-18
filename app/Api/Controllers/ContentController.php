<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\ApiException;
use App\Api\Resources\PostResource;
use App\Api\Support\ListQuery;
use App\Api\Support\PostAccess;
use App\Api\Support\Viewer;
use App\Content\ContentTypes;
use App\Core\Content\ContentRenderer;
use App\Core\Content\DefaultCategory;
use App\Core\Content\Translations;
use App\Models\Post;
use App\Models\User;
use App\Plugins\Hooks;
use App\Search\SearchService;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ContentController extends ApiController
{
    public const INCLUDES = ['author', 'categories', 'tags', 'featured_media', 'parent', 'translations', 'fields'];

    private const RELATIONS = ['author' => 'author', 'categories' => 'categories', 'tags' => 'tags', 'featured_media' => 'featuredMedia', 'parent' => 'parent'];

    private const SORTS = ['published_at', 'created_at', 'updated_at', 'title', 'menu_order', 'id'];

    private const FILLABLE = [
        'title', 'slug', 'excerpt', 'content', 'status', 'published_at', 'locale', 'direction', 'author_id', 'parent_id',
        'template', 'menu_order', 'featured_media_id', 'meta_title', 'meta_description', 'og_image_id', 'noindex',
    ];

    public function index(Request $request, string $type): AnonymousResourceCollection
    {
        $list = ListQuery::make($request, [
            'locale' => ['nullable', 'string', $this->localeRule()],
            'status' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:500'],
            'tag' => ['nullable', 'string', 'max:500'],
            'author' => ['nullable', 'string', 'max:500'],
            'after' => ['nullable', 'date'],
            'before' => ['nullable', 'date'],
            'parent' => ['nullable', 'integer', 'min:0'],
            'slug' => ['nullable', 'string', 'max:190'],
            'translation_group' => ['nullable', 'string', 'max:26'],
        ]);
        $includes = $list->includes(self::INCLUDES);
        $list->fieldsFor(PostResource::class);
        $request->attributes->set('api.listing', true);

        $query = Post::query()->ofType($type)->select(array_map(fn (string $column) => 'posts.'.$column, Post::LISTING_COLUMNS));
        $query = $this->scopeStatuses($request, $query, $type, $list->list('status'));
        $this->filter($request, $query);

        if (is_string($term = $request->query('search')) && trim($term) !== '' && ! PostAccess::canManageType(Viewer::reader($request), $type)) {
            $query = Hooks::applyTypedFilters(Builder::class, 'frontend.search_query', $query, [mb_substr(trim($term), 0, 100)]);
        }

        $ranked = $this->search($request, $query);

        if ($ranked !== null && $ranked !== [] && ! $request->filled('sort')) {
            $query->orderByRaw('CASE posts.id '.collect($ranked)->map(fn (int $id, int $i) => 'WHEN '.$id.' THEN '.$i)->implode(' ').' END');
        } else {
            $list->sort($query, self::SORTS, $type === Post::TYPE_PAGE ? 'menu_order' : '-published_at');
        }

        $query->with(array_values(Arr::only(self::RELATIONS, $includes)));

        return PostResource::collection($query->paginate($list->perPage())->withQueryString());
    }

    public function show(Request $request, string $id, string $type): PostResource
    {
        $list = ListQuery::make($request);
        $includes = $list->includes(self::INCLUDES);
        $list->fieldsFor(PostResource::class);
        $post = $this->find($type, $id);

        if (! PostAccess::isEditor($request, $post) && ! $this->isPublic($post)) {
            throw ApiException::notFound();
        }

        return new PostResource($post->load(array_values(Arr::only(self::RELATIONS, $includes))));
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $user = $request->user();

        if (! ($type === Post::TYPE_PAGE ? $user->can('pages.manage') : $user->can('posts.create'))) {
            throw ApiException::forbidden();
        }

        $data = $this->withDocument($request, $request->validate($this->rules($type, null)));
        $post = new Post;
        $post->type = $type;
        $post->author_id = $user->id;
        $this->save($post, $data, $user);
        $post = $post->fresh(['author', 'categories', 'tags', 'featuredMedia']);

        return $this->created(new PostResource($post), url('/api/v1/'.match ($type) {
            Post::TYPE_PAGE => 'pages', Post::TYPE_POST => 'posts', default => 'content/'.$type
        }.'/'.$post->id));
    }

    public function update(Request $request, string $id, string $type): PostResource
    {
        $post = $this->find($type, $id);
        $this->authorize($request, 'update', $post);
        $data = $this->withDocument($request, $request->validate($this->rules($type, $post)));
        $this->save($post, $data, $request->user());

        return new PostResource($post->fresh(['author', 'categories', 'tags', 'featuredMedia']));
    }

    public function destroy(Request $request, string $id, string $type): \Illuminate\Http\Response
    {
        $post = $this->find($type, $id);
        $this->authorize($request, 'delete', $post);
        $post->delete();

        return $this->noContent();
    }

    public static function findPost(string $type, string $id): Post
    {
        $query = Post::query()->ofType($type);
        ctype_digit($id) ? $query->whereKey((int) $id) : $query->where('slug', $id);

        return $query->first() ?? throw ApiException::notFound();
    }

    private function find(string $type, string $id): Post
    {
        return self::findPost($type, $id);
    }

    private function isPublic(Post $post): bool
    {
        if (! $post->isPublished()) {
            return false;
        }

        $query = Hooks::applyTypedFilters(Builder::class, 'frontend.query', Post::query()->whereKey($post->id), $post->locale);

        return $query->exists();
    }

    private function scopeStatuses(Request $request, Builder $query, string $type, array $statuses): Builder
    {
        $statuses = $statuses === [] ? [Post::PUBLISHED] : $statuses;
        $statuses = in_array('any', $statuses, true) ? Post::STATUSES : $statuses;
        $unknown = array_diff($statuses, Post::STATUSES);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['status' => __('api.validation.unknown_values', ['values' => implode(', ', $unknown), 'allowed' => implode(', ', [...Post::STATUSES, 'any'])])]);
        }

        $viewer = Viewer::reader($request);

        if ($statuses === [Post::PUBLISHED]) {
            $query->published();

            return PostAccess::canManageType($viewer, $type)
                ? $query
                : Hooks::applyTypedFilters(Builder::class, 'frontend.query', $query, (string) ($request->query('locale') ?: app()->getLocale()));
        }

        if (! PostAccess::canManageType($viewer, $type)) {
            throw $viewer ? ApiException::forbidden() : new AuthenticationException;
        }

        $own = $type !== Post::TYPE_PAGE && ! $viewer->can('posts.edit_any');
        $hidden = array_values(array_diff($statuses, [Post::PUBLISHED]));

        return $query->where(function (Builder $q) use ($statuses, $hidden, $own, $viewer) {
            if (in_array(Post::PUBLISHED, $statuses, true)) {
                $q->orWhere(fn (Builder $p) => $p->published());
            }

            $q->orWhere(function (Builder $p) use ($hidden, $own, $viewer) {
                $p->whereIn('posts.status', $hidden);

                if ($own) {
                    $p->where('posts.author_id', $viewer->id);
                }
            });
        });
    }

    /** @return list<int>|null The matching ids, best first, or null when there is no search. */
    private function search(Request $request, Builder $query): ?array
    {
        $term = $request->query('search');

        if (! is_string($term) || trim($term) === '') {
            return null;
        }

        $ids = app(SearchService::class)->adminIds(mb_substr(trim($term), 0, 100), 1000);
        $query->whereIn('posts.id', $ids === [] ? [0] : $ids);

        return $ids;
    }

    private function filter(Request $request, Builder $query): void
    {
        foreach (['locale', 'slug', 'translation_group'] as $column) {
            if (is_string($value = $request->query($column)) && $value !== '') {
                $query->where('posts.'.$column, $value);
            }
        }

        if ($request->filled('parent')) {
            (int) $request->query('parent') === 0 ? $query->whereNull('posts.parent_id') : $query->where('posts.parent_id', (int) $request->query('parent'));
        }

        foreach (['category' => 'categories', 'tag' => 'tags'] as $param => $relation) {
            if (is_string($value = $request->query($param)) && $value !== '') {
                [$ids, $slugs] = ListQuery::idsOrSlugs($value);
                $query->whereHas($relation, fn (Builder $term) => $term->where(fn (Builder $w) => $w->whereIn($term->qualifyColumn('id'), $ids)->orWhereIn($term->qualifyColumn('slug'), $slugs)));
            }
        }

        if (is_string($value = $request->query('author')) && $value !== '') {
            [$ids, $slugs] = ListQuery::idsOrSlugs($value);
            $query->whereIn('posts.author_id', User::query()->where(fn (Builder $w) => $w->whereIn('id', $ids)->orWhereIn('slug', $slugs))->select('id'));
        }

        if ($request->filled('after')) {
            $query->where('posts.published_at', '>=', Carbon::parse((string) $request->query('after')));
        }

        if ($request->filled('before')) {
            $query->where('posts.published_at', '<=', Carbon::parse((string) $request->query('before')));
        }
    }

    private function rules(string $type, ?Post $post): array
    {
        $rules = [
            'title' => [$post ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:190'],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'content' => ['sometimes', 'nullable', 'array', 'prohibits:content_html'],
            'content.type' => ['required_with:content', 'in:doc'],
            'content_html' => ['sometimes', 'nullable', 'string', 'max:2000000'],
            'status' => ['sometimes', 'string', Rule::in(Post::STATUSES)],
            'published_at' => ['sometimes', 'nullable', 'date'],
            'locale' => ['sometimes', 'string', $this->localeRule()],
            'direction' => ['sometimes', 'nullable', Rule::in(['rtl', 'ltr'])],
            'author_id' => ['sometimes', 'integer', 'exists:users,id'],
            'template' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'menu_order' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'featured_media_id' => ['sometimes', 'nullable', 'integer', 'exists:media,id'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'og_image_id' => ['sometimes', 'nullable', 'integer', 'exists:media,id'],
            'noindex' => ['sometimes', 'boolean'],
            'translation_of' => ['sometimes', 'nullable', 'integer', Rule::exists('posts', 'id')->where('type', $type)->whereNull('deleted_at')],
        ];

        if ($type === Post::TYPE_PAGE) {
            return $rules + [
                'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('posts', 'id')->where('type', Post::TYPE_PAGE)->whereNull('deleted_at'), Rule::notIn([$post?->id ?? 0])],
                'categories' => ['prohibited'],
                'tags' => ['prohibited'],
            ];
        }

        if ($type !== Post::TYPE_POST && ! ContentTypes::allows($type, 'categories')) {
            $rules += ['categories' => ['prohibited']];
        }

        if ($type !== Post::TYPE_POST && ! ContentTypes::allows($type, 'tags')) {
            $rules += ['tags' => ['prohibited']];
        }

        return $rules + [
            'parent_id' => ['prohibited'],
            'categories' => ['sometimes', 'array', 'max:50'],
            'categories.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],
            'tags' => ['sometimes', 'array', 'max:100'],
            'tags.*' => ['integer', 'distinct', Rule::exists('tags', 'id')],
        ];
    }

    private function save(Post $post, array $data, User $user): void
    {
        if (array_key_exists('content_html', $data)) {
            $data['content'] = filled($data['content_html']) ? RichContentRenderer::make((string) $data['content_html'])->toArray() : null;
            unset($data['content_html']);
        }

        if (($data['content'] ?? null) !== null && app(ContentRenderer::class)->tryRender($data['content']) === null) {
            throw ValidationException::withMessages(['content' => __('api.validation.content')]);
        }

        if (array_key_exists('author_id', $data) && (int) $data['author_id'] !== (int) $post->author_id
            && ! $user->can($post->type === Post::TYPE_PAGE ? 'pages.manage' : 'posts.edit_any')) {
            throw ApiException::forbidden(__('api.problems.forbidden.author'));
        }

        $categories = Arr::pull($data, 'categories');
        $tags = Arr::pull($data, 'tags');
        $translationOf = Arr::pull($data, 'translation_of');
        $previousStatus = $post->exists ? $post->getOriginal('status') : null;
        $post->fill(Arr::only($data, self::FILLABLE));

        if ($post->status !== Post::DRAFT && $post->status !== $previousStatus && ! $user->can('publish', $post)) {
            throw ApiException::forbidden(__('api.problems.forbidden.publish'));
        }

        $source = null;

        if ($translationOf !== null) {
            $source = Post::query()->ofType($post->type)->findOrFail((int) $translationOf);

            if (! $user->can('update', $source)) {
                throw ApiException::forbidden();
            }
        }

        DB::transaction(function () use ($post, $categories, $tags, $source) {
            $post->save();

            if ($categories !== null) {
                $post->categories()->sync($categories);
            }

            DefaultCategory::apply($post);

            if ($tags !== null) {
                $post->tags()->sync($tags);
            }

            if ($source !== null && $source->isNot($post) && ! Translations::link($source, $post)) {
                throw ValidationException::withMessages(['translation_of' => __('api.validation.translation')]);
            }
        });
    }
}
