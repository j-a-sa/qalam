<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Cache\ObjectCache;
use App\Core\Cache\PageCache;
use Closure;

/**
 * Theme fragments kept by {% cache 'name' %}: rendered once per name, language and host and reused
 * until the content changes (the fragments group follows the page-cache generation) or the time runs
 * out. Signed-in visitors and pages kept out of the page cache always get a fresh render, so a
 * fragment never holds anyone's personal data.
 */
final class Fragments
{
    public const DEFAULT_TTL = 3600;

    public const MAX_TTL = 86400;

    public static function remember(mixed $name, mixed $ttl, Closure $render): string
    {
        if (! self::shareable()) {
            return (string) $render();
        }

        $seconds = is_numeric($ttl) ? max(1, min(self::MAX_TTL, (int) $ttl)) : self::DEFAULT_TTL;

        return (string) app(ObjectCache::class)->remember(
            'fragments',
            [is_scalar($name) ? (string) $name : serialize($name), app()->getLocale(), strtolower(request()->getHttpHost()), app(ThemeManager::class)->active()->slug],
            $seconds,
            fn () => (string) $render(),
        );
    }

    private static function shareable(): bool
    {
        if (! app()->bound('request')) {
            return false;
        }

        $request = request();

        return ! $request->user()
            && ! $request->cookies->has(ThemePreview::COOKIE)
            && ! $request->attributes->get('qalam.no_cache')
            && in_array(strtolower($request->getHttpHost()), app(PageCache::class)->hosts(), true);
    }
}
