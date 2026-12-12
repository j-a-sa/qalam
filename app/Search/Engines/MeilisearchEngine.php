<?php

declare(strict_types=1);

namespace App\Search\Engines;

use App\Models\Post;
use Laravel\Scout\Engines\MeilisearchEngine as ScoutMeilisearchEngine;

/**
 * Meilisearch with Qalam's analyzed documents. Attribute order gives the title the most weight, then
 * tags, the excerpt and the body; Meilisearch adds its own typo tolerance and word-beginning matches.
 */
class MeilisearchEngine extends ScoutMeilisearchEngine
{
    use AnalyzedResults;

    public const SETTINGS = [
        'searchableAttributes' => ['title', 'tags', 'excerpt', 'body'],
        'filterableAttributes' => ['type', 'locale'],
        'sortableAttributes' => ['published_at'],
    ];

    public function update($models)
    {
        $this->quietly(fn () => parent::update($models));
    }

    public function delete($models)
    {
        $this->quietly(fn () => parent::delete($models));
    }

    public function candidates(array $terms, int $limit, ?array $statuses = null): array
    {
        if ($terms === []) {
            return [];
        }

        $response = $this->meilisearch->index((new Post)->searchableAs())->search(implode(' ', $terms), [
            'limit' => $limit,
            'attributesToRetrieve' => ['id'],
            'showRankingScore' => true,
        ])->toArray();

        $hits = [];

        foreach ($response['hits'] ?? [] as $hit) {
            $hits[(int) $hit['id']] = ['score' => (float) ($hit['_rankingScore'] ?? 0), 'coverage' => 1.0];
        }

        return $hits;
    }

    public function configure(): void
    {
        $index = (new Post)->searchableAs();

        try {
            $this->meilisearch->getIndex($index);
        } catch (\Throwable) {
            $this->meilisearch->waitForTask($this->meilisearch->createIndex($index, ['primaryKey' => 'id'])['taskUid']);
        }

        $this->meilisearch->index($index)->updateSettings(self::SETTINGS);
    }

    public function healthy(): bool
    {
        try {
            return $this->meilisearch->isHealthy();
        } catch (\Throwable) {
            return false;
        }
    }
}
