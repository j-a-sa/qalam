<?php

declare(strict_types=1);

namespace App\Api;

final class ApiSettings
{
    public const DEFAULTS = [
        'api.enabled' => true,
        'api.headless' => false,
        'api.frontend_url' => '',
        'api.cors_origins' => '',
        'api.rate_token' => 120,
        'api.rate_ip' => 60,
        'api.preview_minutes' => 60,
    ];

    public static function get(string $key): mixed
    {
        try {
            return qalam_setting($key, self::DEFAULTS[$key] ?? null);
        } catch (\Throwable) {
            return self::DEFAULTS[$key] ?? null;
        }
    }

    public static function enabled(): bool
    {
        return (bool) self::get('api.enabled');
    }

    public static function headless(): bool
    {
        return (bool) self::get('api.headless');
    }

    public static function frontendUrl(): ?string
    {
        $url = trim((string) self::get('api.frontend_url'));

        return self::origin($url) !== null ? rtrim($url, '/') : null;
    }

    /** @return list<string> */
    public static function corsOrigins(): array
    {
        $raw = self::get('api.cors_origins');
        $values = is_array($raw) ? $raw : preg_split('/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(array_map(
            fn ($value) => trim((string) $value) === '*' ? '*' : self::origin((string) $value),
            $values ?: [],
        ))));
    }

    public static function origin(string $value): ?string
    {
        $parts = parse_url(trim($value));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    public static function tokenLimit(): int
    {
        return max(1, min(10000, (int) self::get('api.rate_token')));
    }

    public static function ipLimit(): int
    {
        return max(1, min(10000, (int) self::get('api.rate_ip')));
    }

    public static function previewMinutes(): int
    {
        return max(5, min(10080, (int) self::get('api.preview_minutes')));
    }
}
