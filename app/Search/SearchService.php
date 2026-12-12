<?php

declare(strict_types=1);

namespace App\Search;

use App\Models\Post;
use App\Plugins\Hooks;
use App\Search\Engines\DatabaseEngine;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Laravel\Scout\EngineManager;
use Throwable;

/**
 * Site search: the active engine finds candidates, the database keeps only what this visitor may see
 * (published, the filters, the frontend.search_query hook that access plugins use), and the Ranker
 * orders the rest. When the engine's index is missing, being built or unreachable, the database
 * engine answers instead.
 */
class SearchService implements \App\Contracts\Searcher
{
    public const CANDIDATES = 300;

    public function __construct(private readonly EngineManager $engines) {}

    /**
     * @param  array{type?: ?string, category?: ?string, locale?: ?string, from?: ?string, to?: ?string}  $filters
     * @return array{paginator: LengthAwarePaginator, terms: list<string>, suggestion: ?string}
     */
    public function search(string $query, array $filters, int $perPage, int $page = 1): array
    {
        $terms = Analyzer::queryTerms($query);
        $ids = $terms === [] ? [] : $this->rankedIds($terms, $filters);
        $pageIds = array_slice($ids, ($page - 1) * $perPage, $perPage);

        $posts = $pageIds === [] ? collect() : Post::query()
            ->select(array_map(fn (string $c) => 'posts.'.$c, Post::LISTING_COLUMNS))
            ->whereIn('posts.id', $pageIds)
            ->with(['author', 'categories', 'featuredMedia'])
            ->get()
            ->sortBy(fn (Post $p) => array_search($p->id, $pageIds, true))
            ->values();

        $paginator = new LengthAwarePaginator($posts, count($ids), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);

        return [
            'paginator' => $paginator,
            'terms' => $terms,
            'suggestion' => $ids === [] && $terms !== [] ? $this->suggest($query, $filters) : null,
        ];
    }

    /**
     * Post ids the visitor may see, best first.
     *
     * @param  list<string>  $terms
     * @return list<int>
     */
    public function rankedIds(array $terms, array $filters = []): array
    {
        $candidates = $this->candidates($terms);

        if ($candidates !== [] && max(array_column($candidates, 'coverage')) >= 0.999) {
            $candidates = array_filter($candidates, fn (array $c) => $c['coverage'] >= 0.999);
        }

        if ($candidates === []) {
            return [];
        }

        $builder = $this->scope(Post::query()->whereIn('posts.id', array_keys($candidates)), $filters);
        $builder = Hooks::applyTypedFilters(Builder::class, 'frontend.search_query', $builder, $terms);

        $posts = $builder
            ->select(['posts.id', 'posts.title', 'posts.excerpt', 'posts.published_at'])
            ->with('tags:tags.id,tags.name')
            ->get();

        return Ranker::rank($posts, $candidates, $terms);
    }

    /**
     * "Did you mean": the query with each unknown word replaced by the closest known one, offered only
     * when it finds something.
     */
    public function suggest(string $query, array $filters = []): ?string
    {
        $words = array_slice(array_values(array_filter(Analyzer::words($query), fn (string $w) => mb_strlen($w) >= 2)), 0, Analyzer::MAX_QUERY_TERMS);
        $changed = false;

        try {
            foreach ($words as $i => $word) {
                if (($closest = Vocabulary::closest($word)) !== null) {
                    $words[$i] = $closest;
                    $changed = true;
                }
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! $changed) {
            return null;
        }

        $suggestion = implode(' ', $words);

        return $this->rankedIds(Analyzer::queryTerms($suggestion), $filters) !== [] ? $suggestion : null;
    }

    /**
     * For the admin: posts of any status matching the words, best first.
     *
     * @return list<int>
     */
    public function adminIds(string $query, int $limit = self::CANDIDATES): array
    {
        $terms = Analyzer::queryTerms($query);

        if ($terms === []) {
            return [];
        }

        return array_keys($this->databaseCandidates($terms, null, $limit));
    }

    /** @return array<int, array{score: float, coverage: float}> */
    private function candidates(array $terms): array
    {
        $engine = SearchEngines::active();

        if ($engine !== SearchEngines::DATABASE && Reindexer::ready($engine)) {
            try {
                return $this->engine($engine)->candidates($terms, self::CANDIDATES, [Post::PUBLISHED, Post::SCHEDULED]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->databaseCandidates($terms, [Post::PUBLISHED]);
    }

    /** @return array<int, array{score: float, coverage: float}> */
    private function databaseCandidates(array $terms, ?array $statuses, int $limit = self::CANDIDATES): array
    {
        /** @var DatabaseEngine $database */
        $database = $this->engine(SearchEngines::DATABASE);

        return Reindexer::ready(SearchEngines::DATABASE)
            ? $database->candidates($terms, $limit, $statuses)
            : $database->matchText($terms, $limit, $statuses);
    }

    private function scope(Builder $query, array $filters): Builder
    {
        $types = SearchDocument::types();
        $type = $filters['type'] ?? null;
        $locale = $filters['locale'] ?? null;

        $query->whereIn('posts.type', is_string($type) && in_array($type, $types, true) ? [$type] : $types)->published();
        $query = Locales::scope($query, is_string($locale) && Locales::exists($locale) ? $locale : null);

        if (is_string($filters['category'] ?? null) && $filters['category'] !== '') {
            $query->whereHas('categories', fn (Builder $q) => $q->where('categories.slug', $filters['category']));
        }

        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (($date = self::date($filters[$key] ?? null)) !== null) {
                $query->whereDate('posts.published_at', $operator, $date);
            }
        }

        return $query;
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function engine(string $name): mixed
    {
        return $this->engines->engine($name);
    }
}
