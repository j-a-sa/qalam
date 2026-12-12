<?php

declare(strict_types=1);

namespace App\Search\Engines;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Scout\Engines\Engine;

/**
 * Searches the posts table itself. On MySQL/MariaDB it uses the FULLTEXT index on search_index (the
 * analyzed terms) in boolean mode with word-beginning matches; elsewhere, and for terms shorter than
 * the FULLTEXT minimum, it matches the beginning of an analyzed term with LIKE. Until search_index has
 * been filled for every post, matchText() searches the older search_text column instead.
 */
class DatabaseEngine extends Engine
{
    use AnalyzedResults;

    public const FULLTEXT_INDEX = 'posts_search_index_fulltext';

    private const FULLTEXT_MIN = 3;

    private ?bool $fullText = null;

    public function update($models) {}

    public function delete($models) {}

    public function candidates(array $terms, int $limit, ?array $statuses = null): array
    {
        if ($terms === []) {
            return [];
        }

        $patterns = array_map(fn (string $term) => '% '.$term.'%', $terms);
        $coverage = implode(' + ', array_fill(0, count($terms), '(CASE WHEN search_index LIKE ? THEN 1 ELSE 0 END)'));
        $query = $this->base($statuses);

        if ($this->usesFullText() && min(array_map('mb_strlen', $terms)) >= self::FULLTEXT_MIN) {
            $against = implode(' ', array_map(fn (string $term) => $term.'*', $terms));
            $query->whereRaw('MATCH(search_index) AGAINST (? IN BOOLEAN MODE)', [$against])
                ->selectRaw("id, MATCH(search_index) AGAINST (? IN BOOLEAN MODE) AS score, {$coverage} AS coverage", [$against, ...$patterns])
                ->orderByDesc('coverage')
                ->orderByDesc('score');
        } else {
            $query->where(function (QueryBuilder $q) use ($patterns) {
                foreach ($patterns as $pattern) {
                    $q->orWhere('search_index', 'like', $pattern);
                }
            })
                ->selectRaw("id, {$coverage} AS score, {$coverage} AS coverage", [...$patterns, ...$patterns])
                ->orderByDesc('coverage')
                ->orderByDesc('published_at');
        }

        return $this->hits($query->limit($limit)->get(), count($terms));
    }

    /**
     * The search before the analyzed index existed: every normalized word must appear somewhere in
     * search_text.
     *
     * @param  list<string>  $words
     * @return array<int, array{score: float, coverage: float}>
     */
    public function matchText(array $words, int $limit, ?array $statuses = null): array
    {
        if ($words === []) {
            return [];
        }

        $query = $this->base($statuses)->select('id')->selectRaw('1 AS score, '.count($words).' AS coverage');

        foreach ($words as $word) {
            $query->where('search_text', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $this->hits($query->orderByDesc('published_at')->limit($limit)->get(), count($words));
    }

    public function usesFullText(): bool
    {
        if ($this->fullText === null) {
            try {
                $this->fullText = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
                    && Schema::hasIndex('posts', self::FULLTEXT_INDEX);
            } catch (\Throwable) {
                $this->fullText = false;
            }
        }

        return $this->fullText;
    }

    public function flush($model) {}

    public function createIndex($name, array $options = []) {}

    public function deleteIndex($name) {}

    private function base(?array $statuses): QueryBuilder
    {
        return DB::table('posts')
            ->whereNull('deleted_at')
            ->when($statuses !== null, fn (QueryBuilder $q) => $q->whereIn('status', $statuses));
    }

    /** @return array<int, array{score: float, coverage: float}> */
    private function hits(iterable $rows, int $terms): array
    {
        $hits = [];

        foreach ($rows as $row) {
            $hits[(int) $row->id] = ['score' => (float) $row->score, 'coverage' => min(1, (float) $row->coverage / max(1, $terms))];
        }

        return $hits;
    }
}
