<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Settings\Settings;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

class ThemeManager
{
    public const DEFAULT = 'qalam-default';

    public const FONTS = [
        'IBM Plex Sans Arabic' => 'ibm-plex-sans-arabic',
        'Tajawal' => 'tajawal',
        'Cairo' => 'cairo',
        'Almarai' => 'almarai',
        'Noto Kufi Arabic' => 'noto-kufi-arabic',
        'Readex Pro' => 'readex-pro',
    ];

    /** Minutes to wait before trying again to publish assets after public/themes turned out not writable. */
    public const PUBLISH_RETRY_MINUTES = 10;

    private ?array $themes = null;

    /** @var array<string, true> themes whose assets were (re)published in this request */
    private array $publishAttempted = [];

    public function __construct(private readonly Settings $settings) {}

    public function directory(): string
    {
        return base_path('themes');
    }

    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $manifests = [];

        foreach (File::isDirectory($this->directory()) ? File::directories($this->directory()) : [] as $dir) {
            $slug = basename($dir);
            $file = $dir.'/theme.json';

            if (! preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) || ! is_file($file)) {
                continue;
            }

            $manifest = json_decode((string) file_get_contents($file), true);

            if (is_array($manifest)) {
                $manifests[$slug] = [$dir, $manifest];
            }
        }

        $themes = [];

        foreach (array_keys($manifests) as $slug) {
            $theme = $this->build($slug, $manifests);

            if ($theme) {
                $themes[$slug] = $theme;
            }
        }

        ksort($themes);

        return $this->themes = $themes;
    }

    public function find(string $slug): ?Theme
    {
        return $this->all()[$slug] ?? null;
    }

    public function active(): Theme
    {
        if ($preview = ThemePreview::current()) {
            return $preview;
        }

        $themes = $this->all();
        $slug = (string) $this->settings->get('appearance.theme', self::DEFAULT);
        $theme = $themes[$slug] ?? null;

        return $theme ?? $themes[self::DEFAULT] ?? reset($themes) ?: throw new \RuntimeException('No themes installed.');
    }

    public function customizations(Theme $theme): array
    {
        $values = $this->settings->get('theme.'.$theme->slug, []);

        return is_array($values) ? $values : [];
    }

    public function tokens(Theme $theme, ?array $overrides = null): array
    {
        $tokens = $theme->tokens();
        $custom = $overrides ?? $this->customizations($theme);

        foreach (['colors', 'fonts'] as $group) {
            foreach ($custom[$group] ?? [] as $key => $value) {
                if (! array_key_exists($key, $tokens[$group] ?? [])) {
                    continue;
                }

                if ($group === 'colors' && is_string($value) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $value)) {
                    $tokens['colors'][$key] = $value;
                }

                if ($group === 'fonts' && is_string($value) && array_key_exists($value, self::FONTS)) {
                    $tokens['fonts'][$key] = $value;
                }
            }
        }

        foreach ($theme->customizerOptions() as $key => $option) {
            if (! array_key_exists($key, (array) ($custom['options'] ?? []))) {
                continue;
            }

            $value = $custom['options'][$key];

            if ($option['type'] === 'toggle' && is_bool($value)) {
                $tokens['options'][$key] = $value;
            }

            if ($option['type'] === 'select' && is_scalar($value) && array_key_exists((string) $value, $option['choices'])) {
                $tokens['options'][$key] = (string) $value;
            }
        }

        return $tokens;
    }

    public function activate(string $slug): Theme
    {
        $theme = $this->find($slug) ?? throw new \InvalidArgumentException("Theme [{$slug}] not found.");

        Hooks::doAction('appearance.theme.activating', $theme);
        $this->settings->set('appearance.theme', $theme->slug);
        $this->publishAssets($theme);
        Hooks::doAction('appearance.theme.activated', $theme);

        return $theme;
    }

    public function refresh(): void
    {
        $this->themes = null;
    }

    public function canDelete(string $slug): bool
    {
        $active = $this->active();

        return $slug !== self::DEFAULT
            && isset($this->all()[$slug])
            && ! in_array($slug, array_map(fn (Theme $t) => $t->slug, $active->chain()), true)
            && collect($this->all())->every(fn (Theme $t) => $t->parent?->slug !== $slug);
    }

    public function delete(string $slug): void
    {
        if (! $this->canDelete($slug)) {
            throw new \RuntimeException(__('themes.cannot_delete'));
        }

        Hooks::doAction('appearance.theme.deleting', $slug);
        File::deleteDirectory($this->directory().'/'.$slug);
        File::deleteDirectory(public_path('themes/'.$slug));
        app(\App\Plugins\PreviousVersions::class)->forget('theme', $slug);
        $this->settings->set('theme.'.$slug, null);
        $this->refresh();
        Hooks::doAction('appearance.theme.deleted', $slug);
    }

    /** Copies the theme's (and its parents') assets to public/themes. Returns false when that is not possible. */
    /** $clean (after an install, update or rollback) empties the public folder first, so files the version no longer ships do not stay served. */
    public function publishAssets(Theme $theme, bool $clean = false): bool
    {
        TwigFactory::forgetCompiled();
        $ok = $this->protectPublicThemes();

        foreach (array_reverse($theme->chain()) as $item) {
            $source = $item->path.'/assets';
            $target = public_path('themes/'.$item->slug);

            if (! is_dir($source)) {
                continue;
            }

            if ($clean && is_dir($target)) {
                File::deleteDirectory($target);
            }

            if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
                $ok = false;

                continue;
            }

            $ok = File::copyDirectory($source, $target) && $ok;
        }

        ThemeAssets::build($theme);

        return $ok;
    }

    /**
     * public/themes only serves static theme files: never run scripts there, even if a file slips
     * past the package checks (same rules as public/uploads/.htaccess).
     */
    public function protectPublicThemes(): bool
    {
        $dir = public_path('themes');
        $file = $dir.'/.htaccess';
        $rules = <<<'HTACCESS'
Options -Indexes -ExecCGI

<IfModule mod_php.c>
    php_flag engine off
</IfModule>
<IfModule mod_php7.c>
    php_flag engine off
</IfModule>
<IfModule mod_php8.c>
    php_flag engine off
</IfModule>

RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht .phps .cgi .pl .py .sh .shtml
RemoveType .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pht .phps

<FilesMatch "(?i)\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|shtml|htaccess|htpasswd|ini)$">
    Require all denied
</FilesMatch>

<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    <FilesMatch "(?i)\.svg$">
        Header set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; sandbox"
    </FilesMatch>
</IfModule>

HTACCESS;

        if (is_file($file) && @file_get_contents($file) === $rules) {
            return true;
        }

        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            return false;
        }

        return @file_put_contents($file, $rules) !== false;
    }

    public function assetUrl(Theme $theme, string $path): string
    {
        $path = ltrim(str_replace(['..', '\\'], '', $path), '/');

        foreach ($theme->chain() as $item) {
            if (ThemeAssets::isBundle($item, $path)) {
                if (! is_file(public_path('themes/'.$item->slug.'/'.$path))) {
                    $this->publishOnce($theme);
                }

                return asset('themes/'.$item->slug.'/'.$path).'?v='.rawurlencode($item->version());
            }

            if (is_file($item->path.'/assets/'.$path)) {
                $public = public_path('themes/'.$item->slug.'/'.$path);

                if (! is_file($public) || filemtime($public) < filemtime($item->path.'/assets/'.$path)) {
                    $this->publishOnce($theme);
                }

                $served = ThemeAssets::minified($public) !== null ? ThemeAssets::minifiedPath($path) : $path;

                return asset('themes/'.$item->slug.'/'.$served).'?v='.rawurlencode($item->version());
            }
        }

        return asset('themes/'.$theme->slug.'/'.$path);
    }

    /**
     * Republishes stale assets at most once per request, and, when public/themes is not writable, at most
     * once every few minutes instead of copying the whole theme again for every asset() call.
     */
    private function publishOnce(Theme $theme): void
    {
        if (isset($this->publishAttempted[$theme->slug])) {
            return;
        }

        $this->publishAttempted[$theme->slug] = true;
        $key = 'qalam.theme_publish_failed.'.$theme->slug;

        try {
            if (Cache::has($key)) {
                return;
            }

            if (! $this->publishAssets($theme)) {
                Cache::put($key, true, now()->addMinutes(self::PUBLISH_RETRY_MINUTES));
            }
        } catch (Throwable $e) {
            report($e);

            try {
                Cache::put($key, true, now()->addMinutes(self::PUBLISH_RETRY_MINUTES));
            } catch (Throwable) {
            }
        }
    }

    private function build(string $slug, array $manifests, array $seen = []): ?Theme
    {
        if (! isset($manifests[$slug]) || in_array($slug, $seen, true)) {
            return null;
        }

        [$dir, $manifest] = $manifests[$slug];
        $parentSlug = $manifest['parent'] ?? null;
        $parent = $parentSlug ? $this->build((string) $parentSlug, $manifests, [...$seen, $slug]) : null;

        if ($parentSlug && ! $parent) {
            return null;
        }

        return new Theme($slug, $dir, $manifest, $parent);
    }
}
