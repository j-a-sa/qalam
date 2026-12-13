<?php

declare(strict_types=1);

namespace App\Marketplace;

use Illuminate\Support\Facades\Cache;

/**
 * Cached view of the marketplace catalog and of updates for installed plugins/themes.
 *
 * Entries are refetched once they are older than the TTL (so a newly published version shows up
 * within minutes, without `cache:clear`) or after refresh(). When the market cannot be reached the
 * last good copy is kept and served as stale (stale-while-error), and the failed request is not
 * retried for RETRY_SECONDS so an outage does not slow down every admin page.
 */
class MarketCatalog
{
    public const TTL_MINUTES = 30;

    public const RETRY_SECONDS = 120;

    private const UPDATES_KEY = 'qalam.market.catalog.updates';

    private const ITEMS_PREFIX = 'qalam.market.catalog.items.';

    private const ITEM_PREFIX = 'qalam.market.catalog.item.';

    private const GENERATION_KEY = 'qalam.market.catalog.generation';

    private const KEEP_DAYS = 30;

    public function __construct(
        private readonly MarketClient $client,
        private readonly MarketInstaller $installer,
        private readonly MarketSources $sources,
    ) {}

    /** Clear and rebuild the catalog cache (same as the Refresh button). Returns false when the market is unreachable. */
    public static function rebuild(): bool
    {
        return app(static::class)->refresh();
    }

    public static function ttlSeconds(): int
    {
        return max(60, (int) config('qalam.market_cache_minutes', self::TTL_MINUTES) * 60);
    }

    /**
     * Marks every cached catalog page as stale and refetches updates for installed items now.
     * Stale copies stay available as a fallback if the market is down.
     */
    public function refresh(): bool
    {
        Cache::forever(self::GENERATION_KEY, $this->generation() + 1);

        return $this->updates(force: true)['error'] === null;
    }

    /** @return array{data: array|null, error: ?string, stale: bool, fetched_at: ?int} one item with its description and version history */
    public function item(string $slug, string $source = MarketSources::DEFAULT): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) !== 1 || $this->sources->find($source) === null) {
            return ['data' => null, 'error' => 'not_found', 'stale' => false, 'fetched_at' => null];
        }

        return $this->resolve(self::ITEM_PREFIX.self::scope($source).$slug, 'item', function () use ($slug, $source) {
            $result = $this->sources->client($source)->item($slug);

            return isset($result['error']) ? ['error' => (string) $result['error']] : ['data' => $result];
        });
    }

    /** @return array{data: array|null, meta: array, error: ?string, stale: bool, fetched_at: ?int} */
    public function items(?string $type, string $term = '', int $page = 1, string $source = MarketSources::DEFAULT): array
    {
        if ($this->sources->find($source) === null) {
            return ['data' => null, 'meta' => [], 'error' => 'not_found', 'stale' => false, 'fetched_at' => null];
        }

        $entry = $this->resolve(
            self::ITEMS_PREFIX.self::scope($source).md5($type.'|'.$term.'|'.$page),
            'items',
            function () use ($type, $term, $page, $source) {
                $result = $this->sources->client($source)->items($type, $term, $page);

                return isset($result['error'])
                    ? ['error' => (string) $result['error']]
                    : ['data' => ['data' => array_values(array_filter((array) ($result['data'] ?? []), 'is_array')), 'meta' => (array) ($result['meta'] ?? [])]];
            },
        );

        return [
            'data' => $entry['data']['data'] ?? null,
            'meta' => $entry['data']['meta'] ?? [],
            'error' => $entry['error'],
            'stale' => $entry['stale'],
            'fetched_at' => $entry['fetched_at'],
        ];
    }

    /**
     * Updates and retired items for what is installed now. With $fetch = false only the cache is
     * read (no network), for pages that load the market lazily.
     *
     * @return array{updates: array, deprecated: array, withdrawn: array, advisories: array, error: ?string, stale: bool, fetched_at: ?int}
     */
    public function updates(bool $fetch = true, bool $force = false): array
    {
        $installed = $this->installed();
        $maps = [];

        foreach (['plugin', 'theme'] as $type) {
            foreach ($installed[$type] as $slug => $version) {
                $maps[$this->sources->origin($type, $slug)][$slug] = $version;
            }
        }

        $maps = array_intersect_key($maps, $this->sources->all());
        ksort($maps);
        array_walk($maps, fn (array &$m) => ksort($m));
        $map = $maps[MarketSources::DEFAULT] ?? [];
        $active = array_values(array_intersect($this->installer->active(), array_keys($map)));
        sort($active);

        $entry = $this->resolve(
            self::UPDATES_KEY,
            md5((string) json_encode([$maps, $active])),
            function () use ($map, $maps, $active) {
                $result = $this->client->checkUpdates($map, $active);

                if (isset($result['error'])) {
                    return ['error' => (string) $result['error']];
                }

                foreach (array_diff_key($maps, [MarketSources::DEFAULT => true]) as $source => $items) {
                    $extra = $this->sources->client($source)->checkUpdates($items);

                    foreach (['updates', 'deprecated', 'withdrawn', 'advisories'] as $list) {
                        $result[$list] = array_merge($result[$list], array_values(array_filter((array) ($extra[$list] ?? []), fn ($e) => is_array($e) && isset($items[$e['slug'] ?? '']))));
                    }
                }

                return ['data' => $result];
            },
            $fetch,
            $force,
        );

        return [
            'updates' => (array) ($entry['data']['updates'] ?? []),
            'deprecated' => (array) ($entry['data']['deprecated'] ?? []),
            'withdrawn' => (array) ($entry['data']['withdrawn'] ?? []),
            'advisories' => (array) ($entry['data']['advisories'] ?? []),
            'error' => $entry['error'],
            'stale' => $entry['stale'],
            'fetched_at' => $entry['fetched_at'],
        ];
    }

    /**
     * Market status of each installed plugin/theme, keyed "type:slug", in the admin's locale.
     * Only items the market knows something about (an update, a retirement notice, a withdrawal or a
     * security advisory) are listed.
     *
     * @return array<string, array{latest: string, update: bool, changes: list<array{version: string, text: string, date: ?string}>, notice: ?string, url: string, withdrawn: ?string, advisories: list<array>}>
     */
    public function installedStatus(bool $fetch = true, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $installed = $this->installed();
        $result = $this->updates($fetch);
        $withdrawn = self::withdrawnMap($result['withdrawn'], $installed);
        $advisories = self::advisoryMap($result['advisories'], $installed, $locale);
        $status = [];

        foreach (array_merge($result['deprecated'], $result['updates']) as $entry) {
            $type = (string) ($entry['type'] ?? '');
            $slug = (string) ($entry['slug'] ?? '');
            $current = $installed[$type][$slug] ?? null;

            if ($current === null) {
                continue;
            }

            $latest = (string) ($entry['version']['number'] ?? '');
            $update = $latest !== '' && version_compare($latest, $current, '>');
            $key = $type.':'.$slug;

            $status[$key] = [
                'latest' => $latest,
                'update' => $update || ($status[$key]['update'] ?? false),
                'changes' => $update ? self::changes($entry, $current, $locale) : ($status[$key]['changes'] ?? []),
                'notice' => self::notice($entry, $locale),
                'url' => (string) ($entry['url'] ?? ''),
                'withdrawn' => $withdrawn[$key] ?? null,
                'advisories' => $advisories[$key] ?? [],
            ];
        }

        foreach (array_keys($withdrawn + $advisories) as $key) {
            $status[$key] ??= ['latest' => '', 'update' => false, 'changes' => [], 'notice' => null, 'url' => '', 'withdrawn' => $withdrawn[$key] ?? null, 'advisories' => $advisories[$key] ?? []];
        }

        return $status;
    }

    /**
     * Security advisories for the installed version of each plugin/theme, most severe first, in the
     * admin's locale. Reads the cache only, so it is safe on every admin page.
     *
     * @return list<array{type: string, slug: string, id: int, severity: string, title: string, details: string, fixed_in: ?string, url: string}>
     */
    public function advisoriesInstalled(?string $locale = null): array
    {
        $list = [];

        foreach (self::advisoryMap($this->updates(fetch: false)['advisories'], $this->installed(), $locale ?? app()->getLocale()) as $key => $entries) {
            [$type, $slug] = explode(':', $key, 2);

            foreach ($entries as $entry) {
                $list[] = ['type' => $type, 'slug' => $slug] + $entry;
            }
        }

        usort($list, fn (array $a, array $b) => self::severityRank($b['severity']) <=> self::severityRank($a['severity']));

        return $list;
    }

    public static function severityRank(string $severity): int
    {
        return (int) array_search($severity, MarketClient::SEVERITIES, true);
    }

    /** Whether the market withdrew this version or published an unfixed advisory for it. Reads the cache only. */
    public function flagged(string $slug, string $version): bool
    {
        $data = $this->updates(fetch: false);

        foreach ((array) $data['withdrawn'] as $entry) {
            if (is_array($entry) && ($entry['slug'] ?? null) === $slug && (string) ($entry['version'] ?? '') === $version) {
                return true;
            }
        }

        foreach ((array) $data['advisories'] as $entry) {
            if (! is_array($entry) || ($entry['slug'] ?? null) !== $slug || (string) ($entry['version'] ?? '') !== $version) {
                continue;
            }

            $fixed = is_string($entry['fixed_in'] ?? null) ? $entry['fixed_in'] : null;

            if ($fixed === null || version_compare($version, $fixed, '<')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, list<array{id: int, severity: string, title: string, details: string, fixed_in: ?string, url: string}>> "type:slug" => advisories for the installed version */
    private static function advisoryMap(array $entries, array $installed, string $locale): array
    {
        $map = [];

        foreach ($entries as $entry) {
            $slug = is_array($entry) ? (string) ($entry['slug'] ?? '') : '';
            $version = is_array($entry) ? (string) ($entry['version'] ?? '') : '';

            foreach (['plugin', 'theme'] as $type) {
                if ($slug === '' || ($installed[$type][$slug] ?? null) !== $version) {
                    continue;
                }

                $fixed = is_string($entry['fixed_in'] ?? null) ? $entry['fixed_in'] : null;

                if ($fixed !== null && version_compare($version, $fixed, '>=')) {
                    continue;
                }

                $map[$type.':'.$slug][] = [
                    'id' => (int) ($entry['id'] ?? 0),
                    'severity' => (string) ($entry['severity'] ?? 'medium'),
                    'title' => Changelog::forLocale($entry['title'] ?? null, $locale),
                    'details' => Changelog::forLocale($entry['details'] ?? null, $locale),
                    'fixed_in' => $fixed,
                    'url' => (string) ($entry['url'] ?? ''),
                ];
            }
        }

        return $map;
    }

    /**
     * Installed plugins/themes whose installed version the market withdrew or whose item it suspended.
     * Reads the cache only, so it is safe on every admin page.
     *
     * @return list<array{type: string, slug: string, reason: string}>
     */
    public function withdrawnInstalled(): array
    {
        $list = [];

        foreach (self::withdrawnMap($this->updates(fetch: false)['withdrawn'], $this->installed()) as $key => $reason) {
            [$type, $slug] = explode(':', $key, 2);
            $list[] = ['type' => $type, 'slug' => $slug, 'reason' => $reason];
        }

        return $list;
    }

    /** @return array<string, string> "type:slug" => reason, only where the installed version is the withdrawn one */
    private static function withdrawnMap(array $entries, array $installed): array
    {
        $map = [];

        foreach ($entries as $entry) {
            $slug = is_array($entry) ? (string) ($entry['slug'] ?? '') : '';
            $version = is_array($entry) ? (string) ($entry['version'] ?? '') : '';

            foreach (['plugin', 'theme'] as $type) {
                if ($slug !== '' && ($installed[$type][$slug] ?? null) === $version) {
                    $map[$type.':'.$slug] = ($entry['reason'] ?? null) === 'suspended' ? 'suspended' : 'withdrawn';
                }
            }
        }

        return $map;
    }

    /** @return list<array{version: string, text: string, date: ?string}> newest first */
    public static function changes(array $entry, string $installed, ?string $locale = null): array
    {
        $changes = is_array($entry['changes'] ?? null)
            ? $entry['changes']
            : [['version' => $entry['version']['number'] ?? '', 'changelog' => $entry['version']['changelog'] ?? null, 'date' => isset($entry['updated_at']) ? substr((string) $entry['updated_at'], 0, 10) : null]];

        $list = [];

        foreach ($changes as $change) {
            $version = is_array($change) ? (string) ($change['version'] ?? '') : '';

            if ($version === '' || ! version_compare($version, $installed, '>')) {
                continue;
            }

            $list[] = [
                'version' => $version,
                'text' => Changelog::forLocale($change['changelog'] ?? null, $locale),
                'date' => isset($change['date']) && is_string($change['date']) ? $change['date'] : null,
            ];
        }

        usort($list, fn (array $a, array $b) => version_compare($b['version'], $a['version']));

        return array_slice($list, 0, 10);
    }

    /** The retirement notice for a catalog entry in the given locale, or null when it is not deprecated. */
    public static function notice(array $entry, ?string $locale = null): ?string
    {
        if (! ($entry['deprecated'] ?? false)) {
            return null;
        }

        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
        $deprecation = is_array($entry['deprecation'] ?? null) ? $entry['deprecation'] : [];
        $notice = Changelog::forLocale($deprecation['notice'] ?? null, $locale);

        if ($notice !== '') {
            return $notice;
        }

        $core = (string) ($deprecation['core_version'] ?? '');

        return $core !== '' ? __('market.deprecated_core', ['version' => $core], $locale) : __('market.deprecated_generic', [], $locale);
    }

    private function installed(): array
    {
        return $this->installer->installed();
    }

    private static function scope(string $source): string
    {
        return $source === MarketSources::DEFAULT ? '' : $source.'.';
    }

    private function generation(): int
    {
        return (int) Cache::get(self::GENERATION_KEY, 0);
    }

    /**
     * @param  callable(): array{data?: mixed, error?: string}  $fetch
     * @return array{data: mixed, error: ?string, stale: bool, fetched_at: ?int}
     */
    private function resolve(string $key, string $hash, callable $fetch, bool $allowFetch = true, bool $force = false): array
    {
        $now = now()->getTimestamp();
        $generation = $this->generation();
        $entry = Cache::get($key);
        $entry = is_array($entry) ? $entry : null;

        $current = $entry !== null && ($entry['hash'] ?? null) === $hash && ($entry['generation'] ?? null) === $generation;
        $fresh = $current && $entry['fetched_at'] !== null && $now - $entry['fetched_at'] < self::ttlSeconds() && $entry['error'] === null;
        $backingOff = $current && $entry['error'] !== null && $now - (int) $entry['attempted_at'] < self::RETRY_SECONDS;

        if (! $force && ($fresh || $backingOff || ! $allowFetch)) {
            return $this->view($entry, $fresh);
        }

        $result = $fetch();
        $failed = isset($result['error']);

        $entry = [
            'hash' => $hash,
            'generation' => $generation,
            'data' => $failed ? ($entry['data'] ?? null) : ($result['data'] ?? null),
            'fetched_at' => $failed ? ($entry['fetched_at'] ?? null) : $now,
            'attempted_at' => $now,
            'error' => $failed ? $result['error'] : null,
        ];

        Cache::put($key, $entry, now()->addDays(self::KEEP_DAYS));

        return $this->view($entry, ! $failed);
    }

    private function view(?array $entry, bool $fresh): array
    {
        return [
            'data' => $entry['data'] ?? null,
            'error' => $entry['error'] ?? null,
            'stale' => $entry !== null && ! $fresh && ($entry['data'] ?? null) !== null,
            'fetched_at' => $entry['fetched_at'] ?? null,
        ];
    }
}
