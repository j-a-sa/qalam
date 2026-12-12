<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Support\Locales;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Throwable;

/**
 * Page slugs that can never be reached because a fixed route (search, feed, admin, a plugin's
 * routes...) or a public folder/file (themes, uploads...) answers that path first. Pages live at
 * /{slug}, so a page with one of these slugs would silently be hidden.
 */
final class ReservedSlugs
{
    /** Always reserved, even before routes load. (blog, category and tag are not: only /blog/{slug} etc. are taken.) */
    public const ALWAYS = [
        'admin', 'api', 'install', 'up', 'search', 'feed', 'sitemap.xml', 'robots.txt', 'qalam-preview',
        'storage', 'themes', 'uploads', 'build', 'vendor', 'index.php', 'favicon.ico',
    ];

    /** Whether a new page may not take the slug: a path that is answered first, or one no language can prefix. */
    public static function isReserved(string $slug): bool
    {
        $slug = mb_strtolower(trim($slug, '/'));

        return $slug !== '' && (self::isAnswered($slug) || ! Locales::localizes($slug));
    }

    /** Whether something else answers the path, so a page there is never reached. */
    public static function isAnswered(string $slug): bool
    {
        $slug = mb_strtolower(trim($slug, '/'));

        return $slug !== '' && in_array($slug, self::all(), true);
    }

    /** A free slug for a page: one that numbering cannot free (qalam-...) is put under page-. */
    public static function free(string $slug): string
    {
        return Locales::localizes($slug) || Locales::localizes($slug.'-2') ? $slug : 'page-'.$slug;
    }

    /** @return list<string> lowercased first path segments */
    public static function all(): array
    {
        $reserved = self::ALWAYS;

        try {
            foreach (Router::getRoutes()->getRoutes() as $route) {
                /** @var Route $route */
                if ($route->isFallback) {
                    continue;
                }

                // Only routes answering exactly /{segment} hide a page; /blog/{slug} leaves /blog free.
                $uri = trim($route->uri(), '/');

                if ($uri !== '' && ! str_contains($uri, '/') && ! str_contains($uri, '{')) {
                    $reserved[] = $uri;
                }
            }
        } catch (Throwable) {
        }

        try {
            $reserved = [...$reserved, ...Locales::prefixed()];
        } catch (Throwable) {
        }

        foreach (@scandir(public_path()) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && ! str_starts_with($entry, '.')) {
                $reserved[] = $entry;
            }
        }

        return array_values(array_unique(array_map('mb_strtolower', $reserved)));
    }
}
