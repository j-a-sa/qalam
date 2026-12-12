<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Settings\Settings;
use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The site's languages: which ones are enabled (Settings → Languages), whether the site is
 * multilingual, and the language-prefixed addresses (/en/...) of the enabled languages other
 * than the default one. Texts stored per language are kept as {language code: text}; the default
 * language is filled first and is the fallback.
 */
final class Locales
{
    public const SETTINGS = 'languages';

    public const SWITCHER_POSITIONS = ['header', 'footer', 'floating', 'none'];

    private const RESERVED = '/^(?:qalam-|(?:admin|install|livewire|uploads|themes|plugins|storage|build|vendor|sitemap\.xml|robots\.txt|up|filament|css|js)(?:\/|$))/';

    /** @return array<string, array{name?: string, dir?: string}> every language Qalam knows, by code */
    public static function all(): array
    {
        return (array) config('qalam.locales');
    }

    public static function default(): string
    {
        $locales = self::all();
        $locale = (string) app(Settings::class)->get('general.default_locale', config('app.locale'));

        return array_key_exists($locale, $locales) ? $locale : (string) (array_key_first($locales) ?? 'ar');
    }

    /**
     * The languages the site publishes in, default language first. A stored list of fewer than two
     * languages means a single-language site, which always follows the default language.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        $default = self::default();
        $chosen = self::known(app(Settings::class)->get(self::SETTINGS.'.enabled'));

        if (count($chosen) < 2) {
            return [$default];
        }

        return [$default, ...array_values(array_diff($chosen, [$default]))];
    }

    /** @return list<string> the known language codes in a stored list, in the order Qalam lists them */
    private static function known(mixed $codes): array
    {
        $codes = is_array($codes) ? array_map('strval', array_filter($codes, 'is_scalar')) : [];

        return array_values(array_filter(array_map('strval', array_keys(self::all())), fn (string $code) => in_array($code, $codes, true)));
    }

    public static function multilingual(): bool
    {
        return count(self::enabled()) > 1;
    }

    /** @return list<string> enabled languages whose pages live under /{code} */
    public static function prefixed(): array
    {
        return array_slice(self::enabled(), 1);
    }

    public static function isEnabled(string $code): bool
    {
        return in_array($code, self::enabled(), true);
    }

    public static function name(string $code): string
    {
        return (string) (self::all()[$code]['name'] ?? strtoupper($code));
    }

    /** @return array<string, string> code => name of the enabled languages, default language first */
    public static function editable(): array
    {
        $names = [];

        foreach (self::enabled() as $code) {
            $names[$code] = self::name($code);
        }

        return $names;
    }

    public static function dir(string $code): string
    {
        return (string) (config('qalam.locales.'.$code.'.dir') ?? 'auto');
    }

    public static function exists(string $code): bool
    {
        return array_key_exists($code, self::all());
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get(self::SETTINGS.'.'.$key, $default);
    }

    /** The first-segment pattern of the language-prefixed routes: every known language code. */
    public static function routePattern(): string
    {
        $codes = array_map(fn ($code) => preg_quote((string) $code, '/'), array_keys(self::all()));

        return $codes === [] ? '(?!)' : implode('|', $codes);
    }

    /** The language a request's address is prefixed with, or null on the default language's addresses. */
    public static function fromRequest(?Request $request): ?string
    {
        if (! $request) {
            return null;
        }

        $first = explode('/', trim($request->path(), '/'))[0] ?? '';

        return $first !== '' && in_array($first, self::prefixed(), true) ? $first : null;
    }

    public static function strip(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        foreach (self::prefixed() as $code) {
            if ($path === '/'.$code || str_starts_with($path, '/'.$code.'/')) {
                return '/'.ltrim(substr($path, strlen($code) + 1), '/');
            }
        }

        return $path;
    }

    /** False for paths that are never content: the dashboard, assets and plugin endpoints. */
    public static function localizes(string $path): bool
    {
        $first = explode('/', trim($path, '/'))[0] ?? '';

        return ! preg_match(self::RESERVED, $first);
    }

    /**
     * Whether the language-prefixed routes can serve the path: home, search, feed, posts, categories,
     * tags and existing pages. A plugin route exists only without a prefix unless the plugin also
     * registers it under /{locale} and claims its paths through the `locales.servable` filter.
     */
    public static function servable(string $path): bool
    {
        $path = '/'.trim((string) parse_url('/'.ltrim($path, '/'), PHP_URL_PATH), '/');

        if (in_array($path, ['/', '/search', '/feed'], true)) {
            return true;
        }

        $segments = explode('/', ltrim($path, '/'));

        if (count($segments) === 2 && in_array($segments[0], [\App\Content\Permalinks::base('post'), \App\Content\Permalinks::base('category'), \App\Content\Permalinks::base('tag')], true) && $segments[1] !== '') {
            return true;
        }

        if ((bool) Hooks::applyFilters('locales.servable', false, $path)) {
            return true;
        }

        if (count($segments) !== 1) {
            return false;
        }

        $attributes = request()->attributes;
        $pages = $attributes->get('qalam.locales.pages');

        if (! is_array($pages)) {
            $pages = array_fill_keys(Post::query()->published()->ofType(Post::TYPE_PAGE)->toBase()->pluck('slug')->map(fn ($slug) => mb_strtolower((string) $slug))->all(), true);
            $attributes->set('qalam.locales.pages', $pages);
        }

        return isset($pages[mb_strtolower(rawurldecode($segments[0]))]);
    }

    public static function url(string $path, ?string $locale = null): string
    {
        $path = '/'.ltrim($path, '/');
        $locale ??= app()->getLocale();

        if (! in_array($locale, self::prefixed(), true) || ! self::localizes($path) || ! self::servable($path)) {
            return url($path);
        }

        return url('/'.$locale.($path === '/' ? '' : $path));
    }

    /** The path in the given language, or that language's home page when the path has no prefixed version. */
    public static function switchUrl(string $path, string $locale): string
    {
        $path = '/'.ltrim($path, '/');

        if (in_array($locale, self::prefixed(), true) && (! self::localizes($path) || ! self::servable($path))) {
            return self::url('/', $locale);
        }

        return self::url($path, $locale);
    }

    /**
     * The rules of public listings for a posts query: on a multilingual site only the given language,
     * then whatever plugins add through the `frontend.query` filter (e.g. members-only posts).
     */
    public static function scope(Builder $query, ?string $locale = null): Builder
    {
        $locale ??= app()->getLocale();

        if (self::multilingual()) {
            $query->where($query->qualifyColumn('locale'), $locale);
        }

        return Hooks::applyTypedFilters(Builder::class, 'frontend.query', $query, $locale);
    }

    /**
     * What Settings → Languages stores, cleaned: only known languages, the default one always enabled.
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $values, string $default): array
    {
        $codes = array_map('strval', array_keys(self::all()));
        $enabled = self::known([...(is_array($values['enabled'] ?? null) ? $values['enabled'] : []), $default]);
        $texts = fn (mixed $stored) => collect(is_array($stored) ? $stored : [])
            ->only($codes)
            ->map(fn ($text) => is_scalar($text) ? trim((string) $text) : '')
            ->filter(fn (string $text) => $text !== '')
            ->all();

        return [
            'enabled' => count($enabled) > 1 ? $enabled : [$default],
            'switcher' => in_array($values['switcher'] ?? null, self::SWITCHER_POSITIONS, true) ? $values['switcher'] : 'header',
            'notice' => (bool) ($values['notice'] ?? true),
            'suggest' => (bool) ($values['suggest'] ?? true),
            'translated_only' => (bool) ($values['translated_only'] ?? false),
            'site_titles' => $texts($values['site_titles'] ?? []),
            'taglines' => $texts($values['taglines'] ?? []),
            'descriptions' => $texts($values['descriptions'] ?? []),
            'footers' => $texts($values['footers'] ?? []),
        ];
    }
}
