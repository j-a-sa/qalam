<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Security\Csp;
use App\Core\Settings\Settings;
use App\Models\Post;
use App\Support\Locales;

/**
 * Code the site owner adds to every page (Site settings > Custom code) or to a single post or page:
 * verification tags, tracking snippets, chat widgets. Only staff who may manage settings can edit it,
 * and it is never added on the public demo, whose visitors are all administrators.
 */
final class CustomCode
{
    public const PAGE = 'qalam.custom_code';

    public const MAX = 20000;

    public const SLOTS = ['head', 'body_start', 'body_end'];

    public const ALL = 'all';

    public const ONLY = 'only';

    public const EXCEPT = 'except';

    public static function available(): bool
    {
        return ! config('qalam.demo.enabled');
    }

    public static function canEdit(): bool
    {
        return self::available() && (auth()->user()?->can('settings.manage') ?? false);
    }

    public static function forPage(Post $post): void
    {
        request()->attributes->set(self::PAGE, array_intersect_key((array) $post->custom_code, ['head' => true, 'body_end' => true]));
    }

    public static function inject(string $html): string
    {
        if (! self::available()) {
            return $html;
        }

        $settings = app(Settings::class);
        $page = (array) request()->attributes->get(self::PAGE, []);
        $path = self::currentPath();
        $site = fn (string $slot) => self::loadsOn($slot, $path, $settings) ? $settings->get('code.'.$slot) : null;
        $head = Csp::addNonce(self::join($site('head'), $page['head'] ?? null));
        $start = Csp::addNonce(self::join($site('body_start')));
        $end = Csp::addNonce(self::join($site('body_end'), $page['body_end'] ?? null));

        if ($head !== '' && ($at = stripos($html, '</head>')) !== false) {
            $html = substr_replace($html, $head."\n", $at, 0);
        }

        if ($start !== '' && preg_match('/<body\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            $html = substr_replace($html, "\n".$start, $match[0][1] + strlen($match[0][0]), 0);
        }

        if ($end !== '' && ($at = strripos($html, '</body>')) !== false) {
            $html = substr_replace($html, $end."\n", $at, 0);
        }

        return $html;
    }

    /**
     * Whether a site-wide slot loads on the given path (without its language prefix): on every page,
     * only on the chosen pages, or on every page except them. Chosen pages are path patterns, one per
     * line, where `*` matches anything, plus an optional "front page" choice.
     */
    public static function loadsOn(string $slot, string $path, ?Settings $settings = null): bool
    {
        $settings ??= app(Settings::class);
        $where = $settings->get('code.'.$slot.'_where');

        if (! in_array($where, [self::ONLY, self::EXCEPT], true)) {
            return true;
        }

        $path = self::normalize($path);
        $chosen = ($settings->get('code.'.$slot.'_front') && $path === '/') || self::matchesAny($path, (string) $settings->get('code.'.$slot.'_pages', ''));

        return $where === self::ONLY ? $chosen : ! $chosen;
    }

    public static function matchesAny(string $path, string $patterns): bool
    {
        $path = self::normalize($path);

        foreach (preg_split('/\r\n|\r|\n/', $patterns) ?: [] as $pattern) {
            $pattern = trim($pattern);

            if ($pattern === '') {
                continue;
            }

            if (self::glob(self::normalize($pattern), $path)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the path matches the pattern, where * stands for any run of characters; linear, no regex. */
    private static function glob(string $pattern, string $path): bool
    {
        $parts = explode('*', $pattern);
        $last = count($parts) - 1;

        if ($last === 0) {
            return $pattern === $path;
        }

        if (! str_starts_with($path, $parts[0])) {
            return false;
        }

        $offset = strlen($parts[0]);

        for ($i = 1; $i < $last; $i++) {
            if ($parts[$i] === '') {
                continue;
            }

            $found = strpos($path, $parts[$i], $offset);

            if ($found === false) {
                return false;
            }

            $offset = $found + strlen($parts[$i]);
        }

        return strlen($path) - $offset >= strlen($parts[$last]) && str_ends_with($path, $parts[$last]);
    }

    /** The request path without the language prefix that the front end resolved the locale from. */
    public static function currentPath(): string
    {
        return Locales::strip(self::normalize(request()->path()));
    }

    private static function normalize(string $path): string
    {
        $path = (string) (@parse_url($path, PHP_URL_PATH) ?? '');

        return '/'.trim(rawurldecode($path), '/');
    }

    private static function join(mixed ...$parts): string
    {
        return implode("\n", array_filter(array_map(fn (mixed $part) => is_string($part) ? trim($part) : '', $parts), fn (string $part) => $part !== ''));
    }
}
