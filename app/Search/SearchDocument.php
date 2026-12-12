<?php

declare(strict_types=1);

namespace App\Search;

use App\Content\ContentTypes;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;

/**
 * What an engine stores for a post. Every text field is already analyzed (normalized and stemmed
 * terms), so all engines match the same words the same way.
 */
final class SearchDocument
{
    /** @return list<string> */
    public static function types(): array
    {
        $types = [Post::TYPE_POST, Post::TYPE_PAGE, ...ContentTypes::types()->keys()->all()];

        return array_values(array_unique(array_map('strval', (array) Hooks::applyTypedFilters('array', 'search.post_types', $types))));
    }

    public static function indexable(Post $post): bool
    {
        $indexable = ! $post->trashed()
            && in_array($post->status, [Post::PUBLISHED, Post::SCHEDULED], true)
            && in_array($post->type, self::types(), true);

        return (bool) Hooks::applyFilters('search.post.indexable', $indexable, $post);
    }

    /** @return array<string, mixed> */
    public static function for(Post $post): array
    {
        $tags = $post->relationLoaded('tags') ? $post->tags : $post->tags()->get(['tags.id', 'tags.name']);

        return (array) Hooks::applyTypedFilters('array', 'search.document', [
            'id' => $post->getKey(),
            'title' => self::terms((string) $post->title),
            'excerpt' => self::terms((string) $post->excerpt),
            'tags' => self::terms($tags->map(fn (Tag $tag) => $tag->name)->implode(' ')),
            'body' => trim((string) ($post->search_index ?: Analyzer::indexString((string) $post->search_text))),
            'type' => $post->type,
            'locale' => $post->locale,
            'published_at' => $post->published_at?->getTimestamp(),
        ], $post);
    }

    private static function terms(string $text): string
    {
        return implode(' ', Analyzer::indexTerms($text));
    }
}
