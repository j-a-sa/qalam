<?php

declare(strict_types=1);

namespace App\Themes;

use App\Plugins\Hooks;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Front-end asset work done once, when a theme's files are published (activation, install, update),
 * instead of on every request: every CSS and JS file gets a minified twin ("style.min.css") and the
 * bundles a theme declares in theme.json ("bundles": {"site.css": ["base.css", "blog.css"]}) are joined
 * into one minified file. A theme may ship an optional assets/critical.css: it is inlined in the head
 * and the full stylesheet moves to the end of the body. Preloads (the body font, the stylesheet, the
 * page's main image) are written into the head and sent as a Link header, which servers and CDNs that
 * support 103 Early Hints send before the page.
 */
final class ThemeAssets
{
    public const PRELOAD_MARKER = '<!--qalam:preload-->';

    public const BUNDLE_NAME = '~^[a-z0-9_-]+\.(css|js)$~';

    public const MAX_LINK_PRELOADS = 6;

    private const ATTRIBUTE = 'qalam.preloads';

    private const DEFERRED = 'qalam.deferred_styles';

    /** Writes the minified twins and the declared bundles of every theme in the chain. */
    public static function build(Theme $theme): void
    {
        foreach ($theme->chain() as $item) {
            $public = public_path('themes/'.$item->slug);

            if (! is_dir($public)) {
                continue;
            }

            try {
                foreach (File::allFiles($public) as $file) {
                    $path = $file->getPathname();

                    if (in_array($file->getExtension(), ['css', 'js'], true) && ! preg_match('~\.min\.(css|js)$~', $path) && ! self::isBundle($item, $file->getFilename())) {
                        self::write(self::minifiedPath($path), self::minify((string) file_get_contents($path), $file->getExtension()));
                    }
                }

                foreach (self::bundles($item) as $name => $sources) {
                    $parts = [];

                    foreach ($sources as $source) {
                        if (is_file($public.'/'.$source)) {
                            $parts[] = (string) file_get_contents($public.'/'.$source);
                        }
                    }

                    $type = pathinfo($name, PATHINFO_EXTENSION);
                    self::write($public.'/'.$name, self::minify(implode($type === 'js' ? ";\n" : "\n", $parts), $type));
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** @return array<string, list<string>> bundle file name => source files, from theme.json */
    public static function bundles(Theme $theme): array
    {
        $bundles = [];

        foreach ((array) ($theme->manifest['bundles'] ?? []) as $name => $sources) {
            if (! is_string($name) || ! preg_match(self::BUNDLE_NAME, $name) || ! is_array($sources)) {
                continue;
            }

            $type = pathinfo($name, PATHINFO_EXTENSION);
            $bundles[$name] = array_values(array_filter($sources, fn ($source) => is_string($source)
                && ! str_contains($source, '..') && preg_match('~^[a-z0-9_./-]+\.'.$type.'$~i', $source)));
        }

        return $bundles;
    }

    public static function isBundle(Theme $theme, string $name): bool
    {
        return array_key_exists($name, self::bundles($theme));
    }

    public static function minifiedPath(string $path): string
    {
        return (string) preg_replace('~\.(css|js)$~', '.min.$1', $path);
    }

    /** The minified twin of a published file when it is at least as new as the file itself. */
    public static function minified(string $publicPath): ?string
    {
        $min = self::minifiedPath($publicPath);

        return $min !== $publicPath && is_file($min) && is_file($publicPath) && filemtime($min) >= filemtime($publicPath) ? $min : null;
    }

    public static function minify(string $code, string $type): string
    {
        return $type === 'css' ? self::minifyCss($code) : self::minifyJs($code);
    }

    /** Removes comments and spaces that never matter; quoted strings keep their contents. */
    public static function minifyCss(string $css): string
    {
        $strings = [];
        $css = (string) preg_replace_callback('~"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'~s', function (array $m) use (&$strings) {
            $strings[] = $m[0];

            return '"__QS'.(count($strings) - 1).'__"';
        }, $css);

        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $css = (string) preg_replace('~\s+~', ' ', $css);
        $css = (string) preg_replace('~\s*([{};,>])\s*~', '$1', $css);
        $css = str_replace(';}', '}', $css);

        return trim((string) preg_replace_callback('~"__QS(\d+)__"~', fn (array $m) => $strings[(int) $m[1]] ?? '', $css));
    }

    /**
     * A safe minifier for scripts: leading block comments, whole-line // comments, indentation and empty
     * lines go; code inside lines is left as written, so automatic semicolons and regex literals keep working.
     */
    public static function minifyJs(string $js): string
    {
        $js = (string) preg_replace('~^\s*/\*(?!!).*?\*/~ms', '', $js);
        $lines = [];

        foreach (preg_split('~\R~', $js) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '' && ! str_starts_with($line, '//')) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** The minified contents of the theme's critical.css (the closest theme in the chain that has one). */
    public static function critical(Theme $theme): ?string
    {
        foreach ($theme->chain() as $item) {
            $file = $item->path.'/assets/critical.css';

            if (is_file($file) && filesize($file) <= 50_000) {
                $css = self::minifyCss((string) file_get_contents($file));

                return $css === '' ? null : str_ireplace('</style', '<\/style', $css);
            }
        }

        return null;
    }

    /** The markup for a theme stylesheet: a <link> in the head, or inlined critical CSS with the link after the content. */
    public static function stylesheet(Theme $theme, string $url): string
    {
        $critical = self::critical($theme);
        self::preload($url, 'style');

        if ($critical === null || ! app()->bound('request')) {
            return '<link rel="stylesheet" href="'.e($url).'">';
        }

        $deferred = (array) request()->attributes->get(self::DEFERRED, []);
        $deferred[] = $url;
        request()->attributes->set(self::DEFERRED, array_values(array_unique($deferred)));

        return '<style>'.$critical.'</style>';
    }

    /** Remembers a file to preload for this page (the first image wins: it is the page's main image). */
    public static function preload(string $url, string $as, array $attributes = []): void
    {
        if (! app()->bound('request') || $url === '' || ! in_array($as, ['image', 'font', 'style', 'script'], true)) {
            return;
        }

        $preloads = (array) request()->attributes->get(self::ATTRIBUTE, []);

        if ($as === 'image' && collect($preloads)->contains(fn ($p) => $p['as'] === 'image')) {
            return;
        }

        $preloads[$as.'|'.$url] = ['url' => $url, 'as' => $as, 'attributes' => $attributes];
        request()->attributes->set(self::ATTRIBUTE, $preloads);
    }

    /** @return list<array{url: string, as: string, attributes: array}> */
    public static function preloads(): array
    {
        if (! app()->bound('request')) {
            return [];
        }

        $preloads = (array) Hooks::applyTypedFilters('array', 'theme.preloads', array_values((array) request()->attributes->get(self::ATTRIBUTE, [])));

        return array_values(array_filter($preloads, fn ($p) => is_array($p) && is_string($p['url'] ?? null) && is_string($p['as'] ?? null)));
    }

    /** Fills the head marker with the main image preload and puts deferred stylesheets before </body>. */
    public static function inject(string $html): string
    {
        $tags = '';

        foreach (self::preloads() as $preload) {
            if ($preload['as'] === 'image') {
                $tags .= '<link rel="preload" as="image" href="'.e($preload['url']).'"'.self::attributes((array) ($preload['attributes'] ?? [])).'>';
            }
        }

        $html = str_replace(self::PRELOAD_MARKER, $tags, $html);
        $deferred = app()->bound('request') ? (array) request()->attributes->get(self::DEFERRED, []) : [];

        if ($deferred !== []) {
            $links = implode('', array_map(fn ($url) => '<link rel="stylesheet" href="'.e((string) $url).'">', $deferred));
            $position = strripos($html, '</body>');
            $html = $position === false ? $html.$links : substr_replace($html, $links, $position, 0);
        }

        return $html;
    }

    /** Adds the page's preloads as a Link header (servers with 103 Early Hints send it ahead of the page). */
    public static function withLinkHeader(Response $response): Response
    {
        if ($response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || $response->headers->has('Link')) {
            return $response;
        }

        $links = [];

        foreach (array_slice(self::preloads(), 0, self::MAX_LINK_PRELOADS) as $preload) {
            $url = $preload['url'];

            if (preg_match('~[\r\n<>]~', $url)) {
                continue;
            }

            $link = '<'.$url.'>; rel=preload; as='.$preload['as'];
            $link .= $preload['as'] === 'font' ? '; crossorigin' : '';

            foreach ((array) ($preload['attributes'] ?? []) as $name => $value) {
                if (in_array($name, ['type', 'fetchpriority', 'imagesrcset', 'imagesizes'], true) && is_string($value) && ! preg_match('~[\r\n"]~', $value)) {
                    $link .= '; '.$name.'="'.$value.'"';
                }
            }

            $links[] = $link;
        }

        if ($links !== []) {
            $response->headers->set('Link', implode(', ', $links));
        }

        return $response;
    }

    private static function attributes(array $attributes): string
    {
        $out = '';

        foreach ($attributes as $name => $value) {
            if (in_array($name, ['type', 'fetchpriority', 'imagesrcset', 'imagesizes', 'crossorigin'], true) && is_string($value)) {
                $out .= ' '.$name.'="'.e($value).'"';
            }
        }

        return $out;
    }

    private static function write(string $path, string $contents): void
    {
        if (@file_get_contents($path) === $contents) {
            @touch($path);

            return;
        }

        File::put($path, $contents, true);
    }
}
