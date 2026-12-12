<?php

declare(strict_types=1);

namespace App\Core\Maintenance;

use App\Core\Settings\Settings;
use App\Core\Settings\SiteIdentity;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The self-contained maintenance / coming-soon page: inline CSS and JS, the active theme's colours
 * and its bundled (local) font, the site logo. No external requests.
 */
class MaintenancePage
{
    private const FALLBACK_COLORS = ['primary' => '#0f3d3e', 'accent' => '#F3A73A'];

    public function __construct(
        private readonly MaintenanceMode $maintenance,
        private readonly Settings $settings,
    ) {}

    public function response(string $mode): Response
    {
        $status = $mode === 'maintenance' ? 503 : 200;
        $headers = [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'X-Robots-Tag' => 'noindex',
        ];

        if ($status === 503) {
            $headers['Retry-After'] = (string) $this->maintenance->retryAfter();
        }

        return new Response($this->html($mode), $status, $headers);
    }

    public function robots(string $mode): Response
    {
        if ($mode === 'maintenance') {
            // Crawlers treat a 503 robots.txt as "come back later" instead of a permanent Disallow.
            return new Response("User-agent: *\nDisallow: /\n", 503, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Retry-After' => (string) $this->maintenance->retryAfter(),
                'Cache-Control' => 'no-store',
            ]);
        }

        return new Response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function html(string $mode): string
    {
        $locale = app()->getLocale();
        $launch = $this->maintenance->launchAt();
        [$colors, $font] = $this->theme();
        $background = (string) $this->maintenance->get('background', '');

        return view('maintenance.page', [
            'mode' => $mode,
            'locale' => $locale,
            'dir' => qalam_dir($locale),
            'title' => $this->maintenance->text('title', $locale, $mode),
            'message' => $this->maintenance->text('message', $locale, $mode),
            'site' => SiteIdentity::title($locale),
            'logo' => $this->logo(),
            'launch' => $launch && $launch->isFuture() ? $launch->toIso8601String() : null,
            'colors' => $colors,
            'background' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $background) ? $background : ($colors['primary'] ?? self::FALLBACK_COLORS['primary']),
            'fontFace' => $font['face'] ?? '',
            'fontFamily' => $font['family'] ?? null,
            'contact' => trim((string) $this->maintenance->get('contact', '')),
        ])->render();
    }

    private function logo(): ?string
    {
        foreach (['general.logo_light', 'general.logo'] as $key) {
            $path = $this->settings->get($key);

            if (is_string($path) && $path !== '') {
                return Storage::disk('uploads')->url($path);
            }
        }

        return null;
    }

    /** @return array{0: array<string, string>, 1: array{face?: string, family?: string}} */
    private function theme(): array
    {
        try {
            $themes = app(ThemeManager::class);
            $theme = $themes->active();
            $tokens = $themes->tokens($theme);
        } catch (Throwable) {
            return [self::FALLBACK_COLORS, []];
        }

        $colors = [];

        foreach ((array) ($tokens['colors'] ?? []) as $key => $value) {
            if (is_string($value) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) && preg_match('/^[a-z0-9_]+$/i', (string) $key)) {
                $colors[str_replace('_', '-', (string) $key)] = $value;
            }
        }

        $family = $tokens['fonts']['body'] ?? null;
        $font = [];

        if (is_string($family) && isset(ThemeManager::FONTS[$family])) {
            $faces = [];

            foreach ([400 => 'regular', 700 => 'bold'] as $weight => $name) {
                $relative = 'fonts/'.ThemeManager::FONTS[$family].'/'.$name.'.woff2';

                foreach ($theme->chain() as $item) {
                    if (is_file($item->path.'/assets/'.$relative)) {
                        $faces[] = '@font-face{font-family:"'.$family.'";font-style:normal;font-weight:'.$weight.';font-display:swap;src:url("'.e($themes->assetUrl($theme, $relative)).'") format("woff2")}';
                        break;
                    }
                }
            }

            $font = ['face' => implode('', $faces), 'family' => $faces === [] ? null : $family];
        }

        return [$colors + self::FALLBACK_COLORS, $font];
    }
}
