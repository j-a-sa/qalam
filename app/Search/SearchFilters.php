<?php

declare(strict_types=1);

namespace App\Search;

use App\Content\ContentTypes;
use App\Core\Cache\ObjectCache;
use App\Models\Category;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ViewData;

/** What the search page gives themes: filter choices and a highlighted passage per result. */
final class SearchFilters
{
    private const MAX_CATEGORIES = 100;

    /** @return array<string, mixed> */
    public static function forTheme(array $filters): array
    {
        $type = (string) ($filters['type'] ?? '');
        $category = (string) ($filters['category'] ?? '');

        $types = collect(SearchDocument::types())->map(fn (string $slug) => [
            'value' => $slug,
            'label' => match ($slug) {
                Post::TYPE_POST => __('content.posts.plural'),
                Post::TYPE_PAGE => __('content.pages.plural'),
                default => (string) (ContentTypes::type($slug)?->plural ?? $slug),
            },
            'selected' => $slug === $type,
        ])->values()->all();

        $categories = array_map(
            fn (array $c) => $c + ['selected' => $c['value'] === $category],
            app(ObjectCache::class)->remember('terms', ['search-categories', app()->getLocale(), Locales::multilingual()], 86400, fn () => Category::query()
                ->when(Locales::multilingual(), fn ($q) => $q->where('locale', app()->getLocale()))
                ->orderBy('name')
                ->limit(self::MAX_CATEGORIES)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Category $c) => ['value' => $c->slug, 'label' => $c->name])
                ->all()),
        );

        return (array) Hooks::applyTypedFilters('array', 'display.search.filters', [
            'type' => $type,
            'category' => $category,
            'from' => (string) ($filters['from'] ?? ''),
            'to' => (string) ($filters['to'] ?? ''),
            'active' => array_diff_key($filters, ['locale' => true]) !== [],
            'types' => $types,
            'categories' => $categories,
        ], $filters);
    }

    /** @param  list<string>  $terms */
    public static function snippet(Post $post, array $terms): ?string
    {
        return Highlighter::snippet((string) $post->excerpt, $terms)
            ?? Highlighter::snippet(ViewData::summaryText($post), $terms);
    }
}
