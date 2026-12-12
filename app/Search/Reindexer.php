<?php

declare(strict_types=1);

namespace App\Search;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Search\Engines\MeilisearchEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Scout\EngineManager;

/**
 * Rebuilds the search index in small batches, so it fits shared-hosting time limits: the scheduler
 * runs a batch every minute, the Search settings page runs batches while it is open, and
 * qalam:search:reindex runs them all at once. Every rebuild refreshes the database index
 * (posts.search_index) and the vocabulary, plus the active engine's own index.
 */
final class Reindexer
{
    public const STATE = 'search.reindex';

    public const BUILT = 'search.built';

    public const BATCH = 100;

    private const LOCK = 'qalam.search.reindex';

    public static function ready(string $engine): bool
    {
        $built = (array) qalam_setting(self::BUILT, []);

        if ((int) ($built[$engine] ?? 0) !== Analyzer::VERSION) {
            return false;
        }

        return match ($engine) {
            SearchEngines::TNTSEARCH => app(TntIndex::class)->exists(),
            SearchEngines::MEILISEARCH => ($built['meilisearch_host'] ?? null) === SearchEngines::meilisearchHost(),
            default => true,
        };
    }

    /** @return array{engines: list<string>, after: int, done: int, total: int, started_at: int}|null */
    public static function state(): ?array
    {
        $state = qalam_setting(self::STATE);

        return is_array($state) && isset($state['engines'], $state['after']) ? $state : null;
    }

    public static function running(): bool
    {
        return self::state() !== null;
    }

    public static function needed(): bool
    {
        return ! self::ready(SearchEngines::DATABASE) || ! self::ready(SearchEngines::active());
    }

    public static function start(): array
    {
        $engines = array_values(array_unique([SearchEngines::DATABASE, SearchEngines::active()]));

        if (in_array(SearchEngines::TNTSEARCH, $engines, true)) {
            app(TntIndex::class)->create(TntIndex::BUILDING);
        }

        if (in_array(SearchEngines::MEILISEARCH, $engines, true)) {
            self::meilisearch()->configure();
        }

        Vocabulary::forget();
        Hooks::doAction('search.reindex.started', $engines);

        $state = ['engines' => $engines, 'after' => 0, 'done' => 0, 'total' => Post::withTrashed()->count(), 'started_at' => time()];
        self::save($state);

        return $state;
    }

    /** Indexes batches until the time is up. Returns the state, or null once the rebuild has finished. */
    public static function step(int $batch = self::BATCH, float $seconds = 20): ?array
    {
        $state = self::state();

        if ($state === null) {
            return null;
        }

        $deadline = microtime(true) + $seconds;

        do {
            $posts = Post::withTrashed()->with('tags:tags.id,tags.name')->where('id', '>', $state['after'])->orderBy('id')->limit($batch)->get();

            if ($posts->isEmpty()) {
                self::finish($state);

                return null;
            }

            self::index($posts, $state['engines']);

            $state['after'] = (int) $posts->last()->id;
            $state['done'] += $posts->count();
            self::save($state);
        } while (microtime(true) < $deadline);

        return $state;
    }

    /** The whole rebuild in one go, for the command line. */
    public static function run(?callable $progress = null): void
    {
        $state = self::state() ?? self::start();

        while ($state !== null) {
            if ($progress) {
                $progress($state);
            }

            $state = self::step(500, 30);
        }
    }

    /** One scheduler minute: continue a rebuild, or start one when the index is missing or out of date. */
    public static function tick(float $seconds = 40): void
    {
        $lock = Cache::lock(self::LOCK, 120);

        if (! $lock->get()) {
            return;
        }

        try {
            if (! self::running() && self::needed()) {
                self::start();
            }

            self::step(self::BATCH, $seconds);
        } finally {
            $lock->release();
        }
    }

    public static function cancel(): void
    {
        app(TntIndex::class)->drop();
        app(Settings::class)->set(self::STATE, null);
    }

    /** @param  list<string>  $engines */
    private static function index($posts, array $engines): void
    {
        $searchable = collect();

        foreach ($posts as $post) {
            $index = Analyzer::indexString((string) $post->search_text);

            if ($post->search_index !== $index) {
                DB::table('posts')->where('id', $post->id)->update(['search_index' => $index]);
                $post->setRawAttributes(['search_index' => $index] + $post->getAttributes(), true);
            }

            if (SearchDocument::indexable($post)) {
                Vocabulary::remember((string) $post->search_text);
                $searchable->push($post);
            }
        }

        if ($searchable->isEmpty()) {
            return;
        }

        if (in_array(SearchEngines::TNTSEARCH, $engines, true)) {
            $tnt = app(TntIndex::class);

            foreach ($searchable as $post) {
                $tnt->put(SearchDocument::for($post), TntIndex::BUILDING);
            }
        }

        if (in_array(SearchEngines::MEILISEARCH, $engines, true)) {
            self::meilisearch()->update($searchable);
        }
    }

    private static function finish(array $state): void
    {
        $built = (array) qalam_setting(self::BUILT, []);

        foreach ($state['engines'] as $engine) {
            $built[$engine] = Analyzer::VERSION;
        }

        if (in_array(SearchEngines::TNTSEARCH, $state['engines'], true)) {
            app(TntIndex::class)->finishBuilding();
        }

        if (in_array(SearchEngines::MEILISEARCH, $state['engines'], true)) {
            $built['meilisearch_host'] = SearchEngines::meilisearchHost();
        }

        app(Settings::class)->setMany([self::BUILT => $built, self::STATE => null]);
        Hooks::doAction('search.reindex.finished', $state['engines'], (int) $state['done']);
    }

    private static function save(array $state): void
    {
        app(Settings::class)->set(self::STATE, $state);
    }

    private static function meilisearch(): MeilisearchEngine
    {
        return app(EngineManager::class)->engine(SearchEngines::MEILISEARCH);
    }
}
