<?php

declare(strict_types=1);

namespace App\Core\Translation;

use App\Core\Settings\Settings;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Interface texts changed by the site owner, stored per language as "group.key" or
 * "namespace::group.key" => text, and laid over the language files whenever a group loads.
 */
final class Overrides
{
    public const KEY = 'translations.overrides';

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $stored = app(Settings::class)->get(self::KEY, []);
        } catch (Throwable) {
            return [];
        }

        return self::$cache = is_array($stored) ? $stored : [];
    }

    /** @return array<string, string> the overrides of one group, as nested keys relative to the group */
    public static function group(string $locale, string $group, ?string $namespace): array
    {
        $prefix = ($namespace !== null && $namespace !== '*' ? $namespace.'::' : '').$group.'.';
        $lines = [];

        foreach ((array) (self::all()[$locale] ?? []) as $key => $value) {
            if (is_string($key) && is_string($value) && str_starts_with($key, $prefix)) {
                Arr::set($lines, substr($key, strlen($prefix)), $value);
            }
        }

        return $lines;
    }

    public static function set(string $locale, string $key, ?string $value): void
    {
        if (! self::validLocale($locale)) {
            return;
        }

        $all = self::all();
        $value = $value === null ? null : trim(strip_tags(mb_substr($value, 0, 2000), '<b><strong><em><i><br><code>'));
        $value = $value === null ? null : preg_replace(['~<(b|strong|em|i|code)\b[^>]*>~i', '~<br\b[^>]*>~i'], ['<$1>', '<br>'], $value);

        if ($value === null || $value === '') {
            unset($all[$locale][$key]);
        } else {
            $all[$locale][$key] = $value;
        }

        $all = array_filter($all);
        app(Settings::class)->set(self::KEY, $all);
        self::$cache = $all;
        app('translator')->setLoaded([]);
    }

    public static function validLocale(string $locale): bool
    {
        return array_key_exists($locale, (array) config('qalam.locales')) && (bool) preg_match('/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/D', $locale);
    }

    public static function forget(): void
    {
        self::$cache = null;
    }

    /**
     * Every text of the core and of active plugins in one language, as key => text, read from the
     * language files (not from overrides), for the editor to list and search.
     *
     * @return array<string, string>
     */
    public static function catalog(string $locale): array
    {
        if (! self::validLocale($locale)) {
            return [];
        }

        $files = [];

        foreach (glob(lang_path($locale.'/*.php')) ?: [] as $path) {
            $files[basename($path, '.php')] = $path;
        }

        foreach (app('translator')->getLoader()->namespaces() as $namespace => $dir) {
            if (str_starts_with((string) $namespace, 'filament')) {
                continue;
            }

            foreach (glob(rtrim((string) $dir, '/'.DIRECTORY_SEPARATOR).'/'.$locale.'/*.php') ?: [] as $path) {
                $files[$namespace.'::'.basename($path, '.php')] = $path;
            }
        }

        $catalog = [];

        foreach ($files as $group => $path) {
            $lines = @include $path;

            foreach (Arr::dot(is_array($lines) ? $lines : []) as $key => $text) {
                if (is_string($text) && $text !== '') {
                    $catalog[$group.'.'.$key] = $text;
                }
            }
        }

        ksort($catalog);

        return $catalog;
    }
}
