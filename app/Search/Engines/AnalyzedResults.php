<?php

declare(strict_types=1);

namespace App\Search\Engines;

use App\Search\Analyzer;
use Illuminate\Support\LazyCollection;
use Laravel\Scout\Builder;

/**
 * Qalam's engines answer with the same shape: hits keyed by post id, each with a relevance score and
 * the share of query terms the post matched. SearchService ranks and filters from there.
 */
trait AnalyzedResults
{
    /**
     * @param  list<string>  $terms
     * @param  list<string>|null  $statuses
     * @return array<int, array{score: float, coverage: float}>
     */
    abstract public function candidates(array $terms, int $limit, ?array $statuses = null): array;

    public function search(Builder $builder)
    {
        $hits = $this->candidates(Analyzer::queryTerms((string) $builder->query), (int) ($builder->limit ?: 300), $builder->whereIns['status'] ?? null);

        return ['hits' => $hits, 'total' => count($hits)];
    }

    public function paginate(Builder $builder, $perPage, $page)
    {
        $results = $this->search($builder);
        $results['hits'] = array_slice($results['hits'], ((int) $page - 1) * (int) $perPage, (int) $perPage, true);

        return $results;
    }

    public function mapIds($results)
    {
        return collect(array_keys($results['hits'] ?? []));
    }

    public function map(Builder $builder, $results, $model)
    {
        $ids = array_keys($results['hits'] ?? []);

        if ($ids === []) {
            return $model->newCollection();
        }

        $models = $model->getScoutModelsByIds($builder, $ids)->keyBy(fn ($m) => $m->getScoutKey());

        return $model->newCollection(array_values(array_filter(array_map(fn ($id) => $models->get($id), $ids))));
    }

    public function lazyMap(Builder $builder, $results, $model)
    {
        return LazyCollection::make($this->map($builder, $results, $model)->all());
    }

    public function getTotalCount($results)
    {
        return (int) ($results['total'] ?? count($results['hits'] ?? []));
    }

    /** Indexing never breaks saving a post: a failure is logged and the next rebuild catches up. */
    protected function quietly(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
