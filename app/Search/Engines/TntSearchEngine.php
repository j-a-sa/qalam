<?php

declare(strict_types=1);

namespace App\Search\Engines;

use App\Search\TntIndex;
use Laravel\Scout\Engines\Engine;

class TntSearchEngine extends Engine
{
    use AnalyzedResults;

    public function __construct(private readonly TntIndex $index) {}

    public function update($models)
    {
        $this->quietly(function () use ($models) {
            foreach ($models as $model) {
                $model->shouldBeSearchable()
                    ? $this->index->put($model->toSearchableArray())
                    : $this->index->remove($model->getScoutKey());
            }
        });
    }

    public function delete($models)
    {
        $this->quietly(function () use ($models) {
            foreach ($models as $model) {
                $this->index->remove($model->getScoutKey());
            }
        });
    }

    public function candidates(array $terms, int $limit, ?array $statuses = null): array
    {
        return $this->index->search($terms, $limit);
    }

    public function flush($model)
    {
        $this->index->drop();
    }

    public function createIndex($name, array $options = [])
    {
        $this->index->create();
    }

    public function deleteIndex($name)
    {
        $this->index->drop();
    }
}
