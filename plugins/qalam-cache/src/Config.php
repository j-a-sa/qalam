<?php

namespace QalamCache;

use App\Core\Settings\Settings;

final class Config
{
    public const KEY = 'plugin.qalam-cache';

    public static function defaults(): array
    {
        return [
            'exclude' => '',
            'auto_warm' => true,
            'warm_per_minute' => 10,
            'cloudflare' => false,
            'cf_zone' => '',
            'cf_token' => '',
            'cf_on_change' => true,
            'minify_html' => false,
            'minify_css' => false,
            'defer_js' => false,
            'db_cleanup_weekly' => false,
            'cdn_enabled' => false,
            'cdn_url' => '',
            'cdn_assets' => ['uploads', 'theme'],
        ];
    }

    public static function get(): array
    {
        $stored = app(Settings::class)->get(self::KEY, []);

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, array_replace(self::get(), $values));
    }

    public static function matches(string $path): bool
    {
        $path = rtrim('/'.ltrim($path, '/'), '/') ?: '/';

        foreach (self::excluded() as $pattern) {
            if (fnmatch(rtrim($pattern, '/') ?: '/', $path)) {
                return true;
            }
        }

        return false;
    }

    public static function excluded(): array
    {
        return array_values(array_filter(array_map(fn ($line) => '/'.ltrim(trim($line), '/'), preg_split('/\r?\n/', (string) self::get()['exclude'])), fn ($p) => $p !== '/'));
    }
}
