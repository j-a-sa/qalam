<?php

declare(strict_types=1);

namespace App\Search;

use App\Core\System\ServerCapabilities;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Which engine indexes and answers searches. "auto" picks Meilisearch when a server is set (in the
 * environment or in Settings → Search), then the local TNTSearch index when SQLite is available, then
 * the database. The database engine always works and answers while another index is being built.
 */
final class SearchEngines
{
    public const AUTO = 'auto';

    public const TNTSEARCH = 'tntsearch';

    public const MEILISEARCH = 'meilisearch';

    public const DATABASE = 'database';

    public const ENGINES = [self::TNTSEARCH, self::MEILISEARCH, self::DATABASE];

    public static function configured(): string
    {
        $engine = (string) (config('qalam.search.engine') ?: qalam_setting('search.engine', self::AUTO));

        return in_array($engine, [self::AUTO, ...self::ENGINES], true) ? $engine : self::AUTO;
    }

    public static function active(): string
    {
        $configured = self::configured();

        $engine = match (true) {
            $configured === self::MEILISEARCH && self::meilisearchConfigured() => self::MEILISEARCH,
            $configured === self::TNTSEARCH && self::tntAvailable() => self::TNTSEARCH,
            $configured === self::DATABASE => self::DATABASE,
            $configured === self::AUTO && self::meilisearchConfigured() => self::MEILISEARCH,
            $configured !== self::MEILISEARCH && self::tntAvailable() => self::TNTSEARCH,
            default => self::DATABASE,
        };

        $engine = (string) Hooks::applyTypedFilters('string', 'search.engine', $engine);

        return in_array($engine, self::ENGINES, true) ? $engine : self::DATABASE;
    }

    public static function tntAvailable(): bool
    {
        return ServerCapabilities::sqliteAvailable();
    }

    public static function meilisearchConfigured(): bool
    {
        return self::meilisearchHost() !== '';
    }

    public static function meilisearchHost(): string
    {
        return rtrim(trim((string) (config('qalam.search.meilisearch.host') ?: qalam_setting('search.meilisearch_host', ''))), '/');
    }

    public static function meilisearchKey(): ?string
    {
        if (filled(config('qalam.search.meilisearch.key'))) {
            return (string) config('qalam.search.meilisearch.key');
        }

        $stored = qalam_setting('search.meilisearch_key');

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;
        }
    }

    /** Settings fields fixed by the environment (Docker) are shown read-only. */
    public static function meilisearchFromEnvironment(): bool
    {
        return filled(config('qalam.search.meilisearch.host'));
    }

    public static function label(string $engine): string
    {
        return __('search.engines.'.$engine);
    }
}
