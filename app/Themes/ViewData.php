<?php

declare(strict_types=1);

namespace App\Themes;

use App\Models\Category;
use App\Models\Media;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use App\Support\Locales;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final class ViewData
{
    public static function link(string $path, ?string $locale = null): string
    {
        $path = '/'.ltrim($path, '/');
        $locale ??= app()->getLocale();

        return (string) Hooks::applyTypedFilters('string|Stringable', 'frontend.url', Locales::url($path, $locale), $path, $locale);
    }

    public static function postUrl(Post $post): string
    {
        $url = $post->type === Post::TYPE_PAGE
            ? self::link(Reading::isFrontPage($post) ? '/' : '/'.rawurlencode($post->slug), $post->locale)
            : self::link('/'.\App\Content\Permalinks::base('post').'/'.rawurlencode($post->slug), $post->locale);

        return (string) Hooks::applyTypedFilters('string|Stringable', 'post.url', $url, $post);
    }

    /**
     * Plain text used for automatic summaries (listing excerpts, feed items, meta descriptions).
     * Filterable so access plugins can limit it for posts the visitor may not read in full.
     */
    public static function summaryText(Post $post, ?string $plain = null): string
    {
        return (string) Hooks::applyTypedFilters('string|Stringable', 'post.summary_text', $plain ?? qalam_plain_text($post->content_html), $post);
    }

    public static function post(Post $post, bool $withContent = true): array
    {
        $text = qalam_plain_text($post->content_html);
        $words = max(1, count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)));

        return (array) Hooks::applyTypedFilters('array', 'theme.post', [
            'id' => $post->id,
            'type' => $post->type,
            'title' => (string) Hooks::applyTypedFilters('string', 'display.post.title', (string) $post->title, $post),
            'slug' => $post->slug,
            'url' => self::postUrl($post),
            'excerpt' => (string) Hooks::applyTypedFilters('string', 'display.post.excerpt', (string) ($post->excerpt ?: Str::words(self::summaryText($post, $text), 30)), $post),
            'summary' => (string) $post->excerpt,
            'content' => $withContent ? (string) Hooks::applyTypedFilters('string|Stringable', 'post.content', (string) ($post->content_html ?? app(\App\Core\Content\ContentRenderer::class)->render($post->content)), $post) : '',
            'locale' => $post->locale,
            'dir' => $post->direction ?: qalam_dir($post->locale),
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'reading_minutes' => max(1, (int) ceil($words / 200)),
            'author' => Hooks::applyFilters('display.post.author', $post->author ? ['name' => $post->author->name, 'url' => $post->author->authorUrl()] : null, $post),
            'categories' => $post->relationLoaded('categories') ? $post->categories->map(fn (Category $c) => self::term($c, 'category'))->all() : [],
            'tags' => $post->relationLoaded('tags') ? $post->tags->map(fn (Tag $t) => self::term($t, 'tag'))->all() : [],
            'featured_image' => $post->featuredMedia ? self::image($post->featuredMedia, $post->locale) : null,
        ], $post, $withContent);
    }

    public static function term(Category|Tag $term, string $type): array
    {
        return (array) Hooks::applyTypedFilters('array', 'display.term.data', [
            'id' => $term->id,
            'name' => $term->name,
            'slug' => $term->slug,
            'description' => $term instanceof Category ? (string) $term->description : '',
            'url' => self::link('/'.\App\Content\Permalinks::base($type).'/'.rawurlencode($term->slug)),
        ], $term, $type);
    }

    public static function image(Media $media, ?string $locale = null): array
    {
        return (array) Hooks::applyTypedFilters('array', 'display.image.data', [
            'url' => $media->url(),
            'thumbnail' => $media->url('thumbnail'),
            'medium' => $media->url('medium'),
            'large' => $media->url('large'),
            'srcset' => \App\Core\Media\ResponsiveImages::srcset($media),
            'sources' => \App\Core\Media\ResponsiveImages::sources($media),
            'alt' => $media->altText($locale),
            'width' => $media->width,
            'height' => $media->height,
        ], $media);
    }

    public static function pagination(LengthAwarePaginator $paginator): array
    {
        return (array) Hooks::applyTypedFilters('array', 'display.pagination.data', [
            'current' => $paginator->currentPage(),
            'last' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'prev_url' => $paginator->previousPageUrl(),
            'next_url' => $paginator->nextPageUrl(),
            'pages' => collect(range(1, max(1, $paginator->lastPage())))
                ->map(fn (int $n) => ['number' => $n, 'url' => $paginator->url($n), 'current' => $n === $paginator->currentPage()])
                ->all(),
        ], $paginator);
    }
}
