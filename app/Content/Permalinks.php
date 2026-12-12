<?php

declare(strict_types=1);

namespace App\Content;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * The first part of public addresses: /blog/{slug}, /category/{slug}, /tag/{slug}, /author/{slug}
 * and /{type}/{slug} for content types. Site owners change them in Settings → Permalinks; the old
 * prefix keeps answering with a 301 to the new one, so links and search rankings keep working.
 */
final class Permalinks
{
    public const DEFAULTS = ['post' => 'blog', 'category' => 'category', 'tag' => 'tag', 'author' => 'author'];

    public const PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    public const RESERVED = ['admin', 'api', 'search', 'feed', 'sitemap', 'storage', 'livewire', 'filament', 'install', 'up', 'qalam-preview'];

    private static ?array $bases = null;

    public static function forget(): void
    {
        self::$bases = null;
    }

    public static function base(string $kind): string
    {
        return self::bases()[$kind] ?? self::DEFAULTS[$kind] ?? $kind;
    }

    public static function type(string $slug): string
    {
        $base = self::bases()['types'][$slug] ?? null;

        return is_string($base) && $base !== '' ? $base : $slug;
    }

    public static function bases(): array
    {
        if (self::$bases !== null) {
            return self::$bases;
        }

        try {
            $stored = (array) app(Settings::class)->group('permalinks');
        } catch (Throwable) {
            $stored = [];
        }

        $bases = [];

        foreach (self::DEFAULTS as $kind => $default) {
            $value = $stored[$kind] ?? null;
            $bases[$kind] = is_string($value) && preg_match(self::PATTERN, $value) ? $value : $default;
        }

        $bases['types'] = array_filter((array) ($stored['types'] ?? []), fn ($value, $slug) => is_string($slug) && is_string($value) && preg_match(self::PATTERN, $value), ARRAY_FILTER_USE_BOTH);

        return self::$bases = $bases;
    }

    /** Old prefixes that still answer with a 301: [old prefix => new prefix]. */
    public static function previous(): array
    {
        try {
            $previous = (array) app(Settings::class)->get('permalinks.previous', []);
        } catch (Throwable) {
            return [];
        }

        $live = self::live();

        return array_filter($previous, fn ($to, $from) => is_string($from) && is_string($to) && ! in_array($from, $live, true) && in_array($to, $live, true), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Saves new prefixes. Returns the error message for the first invalid or clashing one, or null.
     *
     * @param  array{post?: string, category?: string, tag?: string, author?: string, types?: array<string, string>}  $bases
     */
    public static function save(array $bases): ?string
    {
        $current = self::bases();
        $next = $current;

        foreach (array_keys(self::DEFAULTS) as $kind) {
            if (array_key_exists($kind, $bases)) {
                $next[$kind] = strtolower(trim((string) $bases[$kind]));
            }
        }

        $next['types'] = array_filter(array_map(fn ($value) => strtolower(trim((string) $value)), (array) ($bases['types'] ?? $current['types'])), fn ($value) => $value !== '');
        $types = ContentTypes::types()->keys()->all();
        $next['types'] = array_intersect_key($next['types'], array_flip($types));
        $all = array_map(fn (string $kind) => $next[$kind], array_keys(self::DEFAULTS));

        foreach ($types as $slug) {
            $all[] = $next['types'][$slug] ?? $slug;
        }

        foreach ($all as $base) {
            if (! preg_match(self::PATTERN, $base)) {
                return __('fields.permalinks.invalid', ['base' => $base]);
            }

            if (in_array($base, self::RESERVED, true)) {
                return __('fields.permalinks.reserved', ['base' => $base]);
            }
        }

        if (count($all) !== count(array_unique($all))) {
            return __('fields.permalinks.clash');
        }

        $old = self::live();
        $previous = (array) app(Settings::class)->get('permalinks.previous', []);

        foreach (array_keys(self::DEFAULTS) as $kind) {
            if ($current[$kind] !== $next[$kind]) {
                $previous[$current[$kind]] = $next[$kind];
            }
        }

        foreach ($types as $slug) {
            $was = $current['types'][$slug] ?? $slug;
            $now = $next['types'][$slug] ?? $slug;

            if ($was !== $now) {
                $previous[$was] = $now;
            }
        }

        $live = $all;

        foreach ($previous as $from => $to) {
            for ($hops = 0; $hops < count($previous) && ! in_array($to, $live, true) && isset($previous[$to]); $hops++) {
                $to = $previous[$to];
            }

            $previous[$from] = $to;
        }

        $previous = array_filter($previous, fn ($to, $from) => ! in_array((string) $from, $live, true) && in_array($to, $live, true), ARRAY_FILTER_USE_BOTH);

        app(Settings::class)->setMany([
            'permalinks.post' => $next['post'],
            'permalinks.category' => $next['category'],
            'permalinks.tag' => $next['tag'],
            'permalinks.author' => $next['author'],
            'permalinks.types' => $next['types'],
            'permalinks.previous' => $previous,
        ]);

        self::forget();

        if ($old !== self::live()) {
            self::refreshRoutes();
        }

        return null;
    }

    /** The new address for a path under an old prefix, or null. */
    public static function redirect(string $path): ?string
    {
        $segments = explode('/', trim($path, '/'), 2);
        $previous = self::previous();

        if ($segments[0] === '' || ! isset($previous[$segments[0]])) {
            return null;
        }

        return '/'.$previous[$segments[0]].(($segments[1] ?? '') === '' ? '' : '/'.$segments[1]);
    }

    private static function live(): array
    {
        $bases = self::bases();
        $live = array_map(fn (string $kind) => $bases[$kind], array_keys(self::DEFAULTS));

        foreach (ContentTypes::types()->keys() as $slug) {
            $live[] = $bases['types'][$slug] ?? $slug;
        }

        return $live;
    }

    private static function refreshRoutes(): void
    {
        try {
            if (app()->routesAreCached()) {
                Artisan::call('route:clear');
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
