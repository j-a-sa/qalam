<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ViewData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Other published posts in the same language for the end of a post: those sharing the most categories
 * and tags first, newest first among equals, topped up with the newest posts. Listings' own filters
 * (frontend.query, e.g. members-only rules) apply, so nothing appears here that a listing would hide.
 */
final class RelatedPosts
{
    public const MAX = 6;

    public static function limit(): int
    {
        return max(0, min(self::MAX, (int) app(Settings::class)->get('reading.related_posts', 3)));
    }

    /** @return Collection<int, Post> */
    public static function for(Post $post, ?int $limit = null): Collection
    {
        $limit ??= self::limit();

        if ($limit === 0 || $post->type !== Post::TYPE_POST) {
            return collect();
        }

        $categories = $post->categories()->pluck('categories.id')->all();
        $tags = $post->tags()->pluck('tags.id')->all();
        $base = fn () => Hooks::applyTypedFilters(Builder::class, 'query.related.posts', Locales::scope(Post::query(), $post->locale)
            ->published()->ofType(Post::TYPE_POST)->where('locale', $post->locale)->whereKeyNot($post->getKey())
            ->select(array_map(fn (string $column) => 'posts.'.$column, Post::LISTING_COLUMNS))
            ->with(['author', 'featuredMedia']), $post);

        $related = collect();

        if ($categories !== [] || $tags !== []) {
            $related = $base()
                ->where(fn (Builder $q) => $q->whereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $categories ?: [0]))
                    ->orWhereHas('tags', fn (Builder $t) => $t->whereIn('tags.id', $tags ?: [0])))
                ->withCount([
                    'categories as shared_categories' => fn (Builder $c) => $c->whereIn('categories.id', $categories ?: [0]),
                    'tags as shared_tags' => fn (Builder $t) => $t->whereIn('tags.id', $tags ?: [0]),
                ])
                ->latest('published_at')->limit(50)->get()
                ->sortByDesc(fn (Post $p) => sprintf('%03d%012d', $p->shared_categories + $p->shared_tags, $p->published_at?->getTimestamp() ?? 0))
                ->take($limit)->values();
        }

        if ($related->count() < $limit) {
            $related = $related->concat($base()->whereKeyNot($related->pluck('id')->all())->latest('published_at')->limit($limit - $related->count())->get());
        }

        return $related->values();
    }

    /** @return list<array<string, mixed>> as themes get any post in a listing */
    public static function forTheme(Post $post): array
    {
        return self::for($post)->map(fn (Post $p) => ViewData::post($p, false))->all();
    }

    /** The block shown under a post's content: a heading and up to six cards. */
    public static function html(array $posts): string
    {
        return $posts === [] ? '' : view('frontend.related-posts', ['posts' => $posts])->render();
    }
}
