<?php

declare(strict_types=1);

namespace App\Marketplace;

/** Turns one market item (remote data) into what the admin details window shows, keeping only safe values. */
final class MarketItemDetails
{
    public const MAX_SCREENSHOTS = 8;

    public static function present(array $entry, ?string $installed, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $version = is_array($entry['version'] ?? null) ? $entry['version'] : [];
        $latest = self::text($version['number'] ?? '');
        $history = [];

        foreach (array_slice(array_values(array_filter((array) ($entry['history'] ?? []), 'is_array')), 0, 20) as $change) {
            $number = self::text($change['version'] ?? '');

            if ($number === '') {
                continue;
            }

            $history[] = [
                'version' => $number,
                'text' => Changelog::forLocale($change['changelog'] ?? null, $locale),
                'date' => is_string($change['date'] ?? null) ? substr($change['date'], 0, 10) : null,
                'new' => $installed !== null && version_compare($number, $installed, '>'),
            ];
        }

        return [
            'name' => self::localized($entry['name'] ?? null, $locale) ?: self::text($entry['slug'] ?? ''),
            'summary' => self::localized($entry['summary'] ?? null, $locale),
            'description' => self::localized($entry['description'] ?? null, $locale),
            'developer' => self::text($entry['developer'] ?? ''),
            'downloads' => (int) ($entry['downloads'] ?? 0),
            'installs' => (int) ($entry['installs'] ?? 0),
            'rating' => self::rating($entry),
            'version' => $latest,
            'installed' => $installed,
            'requiresQalam' => self::text($version['requires_qalam'] ?? ''),
            'requiresPhp' => self::text($version['requires_php'] ?? ''),
            'compatible' => self::compatible(self::text($version['requires_qalam'] ?? '')),
            'size' => is_numeric($version['size'] ?? null) ? (int) $version['size'] : null,
            'updatedAt' => is_string($entry['updated_at'] ?? null) ? substr($entry['updated_at'], 0, 10) : null,
            'screenshots' => self::screenshots((array) ($entry['screenshots'] ?? [])),
            'history' => $history,
            'notice' => MarketCatalog::notice($entry, $locale),
            'url' => self::trusted((string) ($entry['url'] ?? '')) ? (string) $entry['url'] : '',
            'homepage' => preg_match('~^https://~i', (string) ($entry['homepage'] ?? '')) ? (string) $entry['homepage'] : '',
        ];
    }

    /** @return array{average: float, count: int}|null */
    public static function rating(array $entry): ?array
    {
        $rating = is_array($entry['rating'] ?? null) ? $entry['rating'] : [];
        $count = is_numeric($rating['count'] ?? null) ? (int) $rating['count'] : 0;

        return $count > 0 ? ['average' => max(0.0, min(5.0, round((float) ($rating['average'] ?? 0), 1))), 'count' => $count] : null;
    }

    /** Screenshots load in the admin, so only https images from the market's own host are kept. */
    public static function screenshots(array $urls): array
    {
        return array_slice(array_values(array_filter($urls, fn ($url) => is_string($url) && self::trusted($url))), 0, self::MAX_SCREENSHOTS);
    }

    public static function trusted(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $hosts = [];

        foreach ([config('qalam.market_api'), config('qalam.market_url')] as $configured) {
            $configuredHost = strtolower((string) parse_url((string) $configured, PHP_URL_HOST));

            if ($configuredHost !== '') {
                $hosts[] = $configuredHost;
            }
        }

        return in_array($host, $hosts, true);
    }

    public static function compatible(string $constraint): ?bool
    {
        if ($constraint === '') {
            return null;
        }

        return \App\Plugins\VersionConstraint::satisfies((string) config('qalam.version'), $constraint);
    }

    private static function localized(mixed $value, string $locale): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (! is_array($value)) {
            return '';
        }

        return self::text($value[$locale] ?? '') ?: self::text($value['ar'] ?? '') ?: self::text($value['en'] ?? '');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }
}
