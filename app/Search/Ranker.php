<?php

declare(strict_types=1);

namespace App\Search;

use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;
use Illuminate\Support\Collection;

/**
 * Orders matches: how many search words a post matched counts most, then matches in the title, the
 * excerpt and the tags, then the engine's own score for the whole text, then how recent the post is.
 * Plugins can change the weights with the search.ranking.weights filter.
 */
final class Ranker
{
    public const WEIGHTS = [
        'coverage' => 4.0,
        'title' => 3.0,
        'excerpt' => 1.5,
        'tags' => 1.0,
        'content' => 1.0,
        'recency' => 0.5,
    ];

    private const RECENCY_DAYS = 365;

    /**
     * @param  Collection<int, Post>  $posts
     * @param  array<int, array{score: float, coverage: float}>  $candidates
     * @param  list<string>  $terms
     * @return list<int>
     */
    public static function rank(Collection $posts, array $candidates, array $terms): array
    {
        $weights = array_map('floatval', (array) Hooks::applyTypedFilters('array', 'search.ranking.weights', self::WEIGHTS) + self::WEIGHTS);
        $top = max(0.0001, ...array_map(fn (array $c) => $c['score'], $candidates ?: [['score' => 0]]));
        $now = time();
        $scores = [];

        foreach ($posts as $post) {
            $candidate = $candidates[$post->id] ?? ['score' => 0, 'coverage' => 0];
            $age = $post->published_at ? max(0, ($now - $post->published_at->getTimestamp()) / 86400) : self::RECENCY_DAYS * 10;
            $tags = $post->relationLoaded('tags') ? $post->tags->map(fn (Tag $t) => $t->name)->implode(' ') : '';

            $scores[$post->id] = $weights['coverage'] * $candidate['coverage']
                + $weights['title'] * self::share((string) $post->title, $terms)
                + $weights['excerpt'] * self::share((string) $post->excerpt, $terms)
                + $weights['tags'] * self::share($tags, $terms)
                + $weights['content'] * ($candidate['score'] / $top)
                + $weights['recency'] * exp(-$age / self::RECENCY_DAYS);
        }

        arsort($scores);

        return array_map('intval', array_keys($scores));
    }

    /** @param  list<string>  $terms */
    private static function share(string $text, array $terms): float
    {
        if ($text === '' || $terms === []) {
            return 0.0;
        }

        $words = Analyzer::indexTerms($text);
        $found = 0;

        foreach ($terms as $term) {
            foreach ($words as $word) {
                if ($word === $term || (mb_strlen($term) >= 3 && str_starts_with($word, $term))) {
                    $found++;

                    break;
                }
            }
        }

        return $found / count($terms);
    }
}
