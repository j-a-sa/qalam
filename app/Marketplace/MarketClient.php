<?php

declare(strict_types=1);

namespace App\Marketplace;

use App\Core\System\InstallId;
use Illuminate\Http\Client\PendingRequest;
use Throwable;

class MarketClient
{
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    private ?string $base = null;

    /** The same client for another market source with the same protocol (see MarketSources). */
    public function at(string $baseUrl): static
    {
        $client = clone $this;
        $client->base = rtrim($baseUrl, '/');

        return $client;
    }

    public function items(?string $type = null, ?string $query = null, int $page = 1): array
    {
        return $this->get('items', array_filter([
            'type' => in_array($type, ['plugin', 'theme'], true) ? $type : null,
            'q' => $query !== null && trim($query) !== '' ? mb_substr(trim($query), 0, 100) : null,
            'page' => max(1, $page),
        ]));
    }

    public function item(string $slug): array
    {
        if (! preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug)) {
            return ['error' => 'not_found'];
        }

        return $this->get('items/'.$slug);
    }

    public function updates(array $installed): array
    {
        $result = $this->checkUpdates($installed);

        return isset($result['error']) ? [] : $result['updates'];
    }

    /**
     * Newer versions (with the changelogs since the installed version, on servers that send them)
     * and retired items for the given slug => version map.
     *
     * @return array{updates: array, deprecated: array, withdrawn: array, advisories: array}|array{error: string}
     */
    public function checkUpdates(array $installed, array $active = []): array
    {
        if ($installed === []) {
            return ['updates' => [], 'deprecated' => [], 'withdrawn' => [], 'advisories' => []];
        }

        try {
            $response = $this->request(15)->post($this->url('updates'), array_filter(['installed' => $installed, 'active' => $this->base === null ? array_values($active) : null, 'site' => $this->base === null ? self::siteHash() : null]));
        } catch (Throwable) {
            return ['error' => 'unreachable'];
        }

        if (! $response->successful() || ! is_array($response->json('updates'))) {
            return ['error' => 'server_unavailable'];
        }

        return [
            'updates' => array_values(array_filter($response->json('updates'), 'is_array')),
            'deprecated' => array_values(array_filter((array) ($response->json('deprecated') ?? []), 'is_array')),
            'withdrawn' => self::withdrawn($response->json('withdrawn')),
            'advisories' => self::advisories($response->json('advisories')),
        ];
    }

    /** @return list<array{id: int, slug: string, version: string, severity: string, title: array, details: array, fixed_in: ?string, published_at: ?string, url: string}> */
    private static function advisories(mixed $list): array
    {
        $text = fn (mixed $value, int $max) => collect(is_array($value) ? $value : [])
            ->only(['ar', 'en'])
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->map(fn (string $v) => mb_substr(trim($v), 0, $max))
            ->all();
        $version = fn (mixed $v) => is_string($v) && preg_match('/^[0-9A-Za-z.\-+]{1,20}$/', $v) ? $v : null;
        $entries = [];

        foreach (is_array($list) ? array_slice($list, 0, 50) : [] as $entry) {
            if (! is_array($entry) || ! is_int($entry['id'] ?? null) || ! is_string($entry['slug'] ?? null) || $version($entry['version'] ?? null) === null) {
                continue;
            }

            $title = $text($entry['title'] ?? null, 160);

            if ($title === []) {
                continue;
            }

            $url = is_string($entry['url'] ?? null) && str_starts_with($entry['url'], 'https://') ? $entry['url'] : '';

            $entries[] = [
                'id' => $entry['id'],
                'slug' => $entry['slug'],
                'version' => $entry['version'],
                'severity' => in_array($entry['severity'] ?? null, self::SEVERITIES, true) ? $entry['severity'] : 'medium',
                'title' => $title,
                'details' => $text($entry['details'] ?? null, 2000),
                'fixed_in' => $version($entry['fixed_in'] ?? null),
                'published_at' => is_string($entry['published_at'] ?? null) ? substr($entry['published_at'], 0, 25) : null,
                'url' => $url,
            ];
        }

        return $entries;
    }

    /** @return list<array{slug: string, version: string, reason: string}> */
    private static function withdrawn(mixed $list): array
    {
        $entries = [];

        foreach (is_array($list) ? $list : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['slug'] ?? null) || ! is_string($entry['version'] ?? null)) {
                continue;
            }

            $entries[] = [
                'slug' => $entry['slug'],
                'version' => $entry['version'],
                'reason' => ($entry['reason'] ?? null) === 'suspended' ? 'suspended' : 'withdrawn',
            ];
        }

        return $entries;
    }

    private function get(string $path, array $query = []): array
    {
        try {
            $response = $this->request()->get($this->url($path), $query);
        } catch (Throwable) {
            return ['error' => 'unreachable'];
        }

        if ($response->status() === 404) {
            return ['error' => 'not_found'];
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return ['error' => 'server_unavailable'];
        }

        return $response->json();
    }

    public static function siteHash(): ?string
    {
        try {
            return app(InstallId::class)->hash();
        } catch (Throwable) {
            return null;
        }
    }

    /** Catalog pages are shown while an administrator waits, so they give up after a few seconds and show the cached copy. */
    private function request(int $timeout = 5): PendingRequest
    {
        return MarketApi::request($timeout);
    }

    private function url(string $path): string
    {
        return $this->base === null ? MarketApi::url('market/'.$path) : $this->base.'/market/'.ltrim($path, '/');
    }
}
