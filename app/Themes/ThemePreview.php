<?php

declare(strict_types=1);

namespace App\Themes;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Live theme preview on the public demo: "?preview_theme=<slug>" shows the site in another installed
 * theme for this visitor only (a cookie), "?preview_theme=off" ends it. Other sites ignore it.
 */
class ThemePreview
{
    public const COOKIE = 'qalam_theme_preview';

    public const PARAM = 'preview_theme';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('qalam.demo.enabled') || ! $request->isMethod('GET') || ! $request->query->has(self::PARAM)) {
            return $next($request);
        }

        $slug = (string) $request->query(self::PARAM);
        $query = $request->query();
        unset($query[self::PARAM]);
        $target = $request->url().($query === [] ? '' : '?'.http_build_query($query));
        $response = redirect()->to($target);

        if ($slug !== 'off' && self::theme($slug) !== null) {
            return $response->withCookie(new Cookie(self::COOKIE, $slug, 0, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
        }

        return $response->withCookie(new Cookie(self::COOKIE, '', 1, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX));
    }

    /** The theme this visitor previews, or null. */
    public static function current(): ?Theme
    {
        if (! config('qalam.demo.enabled') || request()->is('admin', 'admin/*', 'livewire*')) {
            return null;
        }

        $slug = request()->cookies->get(self::COOKIE);

        return is_string($slug) ? self::theme($slug) : null;
    }

    private static function theme(string $slug): ?Theme
    {
        if (preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) !== 1) {
            return null;
        }

        return app(ThemeManager::class)->find($slug);
    }

    public static function bar(): string
    {
        $theme = self::current();

        if ($theme === null || $theme->slug === (string) app(\App\Core\Settings\Settings::class)->get('appearance.theme', ThemeManager::DEFAULT)) {
            return '';
        }

        return view('theme-preview-bar', ['name' => $theme->name(), 'exit' => request()->url().'?'.self::PARAM.'=off'])->render();
    }
}
