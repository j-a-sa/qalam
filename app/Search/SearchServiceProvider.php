<?php

declare(strict_types=1);

namespace App\Search;

use App\Core\System\SchedulerHeartbeat;
use App\Models\Post;
use App\Search\Engines\DatabaseEngine;
use App\Search\Engines\MeilisearchEngine;
use App\Search\Engines\TntSearchEngine;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;
use Meilisearch\Client as MeilisearchClient;
use Throwable;

class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TntIndex::class);
        $this->app->singleton(SearchService::class);
    }

    public function boot(): void
    {
        $engines = $this->app->make(EngineManager::class);

        $engines->extend(SearchEngines::DATABASE, fn () => new DatabaseEngine);
        $engines->extend(SearchEngines::TNTSEARCH, fn () => new TntSearchEngine(app(TntIndex::class)));
        $engines->extend(SearchEngines::MEILISEARCH, fn () => new MeilisearchEngine(new MeilisearchClient(
            SearchEngines::meilisearchHost(),
            SearchEngines::meilisearchKey(),
            new HttpClient(['timeout' => 5, 'connect_timeout' => 2]),
        )));

        $this->app->booted(fn () => $this->configure());

        Post::saved(function (Post $post) {
            if (SearchDocument::indexable($post)) {
                Vocabulary::remember((string) $post->search_text);
            }
        });
    }

    public function configure(): void
    {
        try {
            $engine = SearchEngines::active();
        } catch (Throwable) {
            $engine = SearchEngines::DATABASE;
        }

        config([
            'scout.driver' => $engine,
            'scout.soft_delete' => false,
            'scout.queue' => $engine !== SearchEngines::DATABASE && config('queue.default') !== 'sync' && SchedulerHeartbeat::healthy(),
        ]);

        if ($engine === SearchEngines::DATABASE) {
            Post::disableSearchSyncing();
        } else {
            Post::enableSearchSyncing();
        }
    }
}
