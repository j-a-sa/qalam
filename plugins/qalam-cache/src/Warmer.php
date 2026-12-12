<?php

namespace QalamCache;

use App\Core\Cache\PageWarmer;
use Illuminate\Support\Facades\Cache;

final class Warmer
{
    public const QUEUE = 'qalam-cache:warm-queue';

    public static function queue(): array
    {
        return (array) Cache::get(self::QUEUE, []);
    }

    public static function enqueueAll(): int
    {
        // Continue from where warming is: URLs still waiting keep their place and only the
        // others are appended, instead of restarting from the top of the sitemap.
        $urls = self::sitemapUrls();
        $queue = array_values(array_unique(array_merge(self::queue(), $urls)));
        Cache::forever(self::QUEUE, $queue);

        return count($queue);
    }

    public static function enqueue(array $urls): void
    {
        Cache::forever(self::QUEUE, array_values(array_unique(array_merge(self::queue(), $urls))));
    }

    public static function tick(int $limit): int
    {
        $queue = self::queue();

        if ($queue === []) {
            return 0;
        }

        $batch = array_splice($queue, 0, max(1, $limit));
        Cache::forever(self::QUEUE, $queue);
        $done = 0;

        foreach ($batch as $url) {
            $done += self::visit($url) ? 1 : 0;
        }

        return $done;
    }

    /**
     * At most this many addresses are warmed after a change: the home page and the first entries of the
     * sitemap (newest content). Warming every address of a large site never finished before the pages
     * expired again, so the site kept rendering uncached pages in the background all the time.
     */
    public const MAX_URLS = 300;

    public static function sitemapUrls(): array
    {
        $base = rtrim(url('/'), '/');
        $urls = self::excluded(url('/')) ? [] : [url('/')];
        $sitemaps = [url('/sitemap.xml')];

        while ($sitemaps !== [] && count($urls) < self::MAX_URLS) {
            $response = self::dispatch(array_shift($sitemaps));

            if (! $response || $response->getStatusCode() !== 200) {
                continue;
            }

            $xml = (string) $response->getContent();
            preg_match_all('~<loc>([^<]+)</loc>~', $xml, $m);
            $locs = array_filter(array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]), fn ($u) => str_starts_with($u, $base));

            if (str_contains($xml, '<sitemapindex')) {
                array_push($sitemaps, ...array_slice(array_values($locs), 0, 20));

                continue;
            }

            $urls = array_merge($urls, array_filter($locs, fn ($u) => ! self::excluded($u)));
        }

        return array_slice(array_values(array_unique($urls)), 0, self::MAX_URLS);
    }

    public static function excluded(string $url): bool
    {
        return Config::matches((string) parse_url($url, PHP_URL_PATH));
    }

    public static function visit(string $url): bool
    {
        return PageWarmer::visit($url);
    }

    private static function dispatch(string $url): ?\Symfony\Component\HttpFoundation\Response
    {
        return PageWarmer::dispatch($url);
    }
}
