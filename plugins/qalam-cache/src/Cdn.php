<?php

namespace QalamCache;

use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Serves uploads, theme assets and (optionally) core static files from a pull CDN. The uploads disk URL
 * is pointed at the CDN for public requests, and same-origin asset URLs left in the HTML (post content,
 * theme assets, icons and stylesheets) are rewritten to the CDN host. Links, forms, scripts' contents,
 * meta tags and JSON-LD are never touched.
 */
final class Cdn
{
    public const GROUPS = [
        'uploads' => ['/uploads/'],
        'theme' => ['/themes/'],
        'static' => ['/brand/', '/css/', '/js/', '/fonts/', '/build/', '/vendor/', '/plugins/'],
    ];

    private const LINK_RELS = ['stylesheet', 'preload', 'modulepreload', 'icon', 'apple-touch-icon', 'mask-icon'];

    public static function validUrl(mixed $url): bool
    {
        if (! is_string($url) || ! preg_match('#^https://([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+)(?::\d{1,5})?(?:/[A-Za-z0-9._~%/-]*)?$#iD', $url, $m)) {
            return false;
        }

        return strtolower($m[1]) !== strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    public static function base(?array $config = null): ?string
    {
        $config ??= Config::get();
        $url = rtrim(trim((string) $config['cdn_url']), '/');

        return $config['cdn_enabled'] && self::validUrl($url) && self::prefixes($config) !== [] ? $url : null;
    }

    public static function prefixes(array $config): array
    {
        $prefixes = [];

        foreach ((array) $config['cdn_assets'] as $group) {
            array_push($prefixes, ...(self::GROUPS[$group] ?? []));
        }

        return $prefixes;
    }

    public static function applyToUploads(?array $config = null): void
    {
        $config ??= Config::get();
        $base = self::base($config);

        if ($base === null || ! in_array('uploads', (array) $config['cdn_assets'], true)) {
            return;
        }

        config(['filesystems.disks.uploads.url' => $base.'/uploads']);
        Storage::forgetDisk('uploads');
    }

    public static function preconnect(string $tags, ?array $config = null): string
    {
        $base = self::base($config);

        if ($base === null) {
            return $tags;
        }

        $origin = 'https://'.parse_url($base, PHP_URL_HOST).(($port = parse_url($base, PHP_URL_PORT)) ? ':'.$port : '');

        return $tags.'<link rel="preconnect" href="'.e($origin).'">'."\n";
    }

    public static function html(string $html, ?array $config = null): string
    {
        $config ??= Config::get();
        $base = self::base($config);

        if ($base === null || $html === '') {
            return $html;
        }

        $site = self::site();
        $prefixes = self::prefixes($config);
        $map = fn (string $url) => self::rewriteUrl($url, $base, $site, $prefixes);
        $kept = [];

        $masked = preg_replace_callback('~<!--.*?-->|<(script|textarea)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>.*?</\1\s*>~is', function (array $m) use (&$kept, $map) {
            $block = $m[0];

            if (strtolower($m[1] ?? '') === 'script') {
                $block = (string) preg_replace_callback('~^<script\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', fn (array $t) => self::tag($t[0], 'script', $map), $block);
            }

            $kept[] = $block;

            return "\x00".(count($kept) - 1)."\x00";
        }, $html);

        if ($masked === null) {
            return $html;
        }

        $done = preg_replace_callback('~<style\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>(.*?)</style\s*>~is', fn (array $m) => self::css($m[0], $map), $masked);
        $done = $done === null ? null : preg_replace_callback('~<([a-z][a-z0-9-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', fn (array $m) => self::tag($m[0], strtolower($m[1]), $map), $done);
        $done = $done === null ? null : preg_replace_callback('/\x00(\d+)\x00/', fn (array $m) => $kept[(int) $m[1]] ?? '', $done);

        return $done ?? $html;
    }

    public static function rewriteUrl(string $url, string $base, array $site, array $prefixes): ?string
    {
        if (preg_match('~^(?:(https?:)?//([^/?#]+))(.*)$~is', $url, $m)) {
            if (strtolower($m[2]) !== $site['authority']) {
                return null;
            }

            $rest = $m[3];
        } elseif (str_starts_with($url, '/')) {
            $rest = $url;
        } else {
            return null;
        }

        if ($site['path'] !== '') {
            if (! str_starts_with($rest, $site['path'].'/')) {
                return null;
            }

            $rest = substr($rest, strlen($site['path']));
        }

        $path = strtok($rest, '?#') ?: $rest;

        if (str_contains($path, '..') || ! preg_match('~\.[a-z0-9]{1,8}$~i', $path)) {
            return null;
        }

        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $base.$rest;
            }
        }

        return null;
    }

    public static function test(?array $config = null): array
    {
        $base = self::base($config);
        $file = self::sampleFile();

        if ($base === null || $file === null) {
            return ['ok' => false, 'url' => null, 'status' => null, 'local' => null, 'remote' => null];
        }

        $url = $base.'/'.str_replace('%2F', '/', rawurlencode($file));
        $local = (int) filesize(public_path($file));

        foreach (@gethostbynamel((string) parse_url($url, PHP_URL_HOST)) ?: [] as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return ['ok' => false, 'url' => $url, 'status' => null, 'local' => $local, 'remote' => null];
            }
        }

        try {
            $response = Http::withoutRedirecting()->timeout(10)->get($url);
            $remote = strlen($response->body());

            return ['ok' => $response->status() === 200 && $remote === $local, 'url' => $url, 'status' => $response->status(), 'local' => $local, 'remote' => $remote];
        } catch (Throwable) {
            return ['ok' => false, 'url' => $url, 'status' => null, 'local' => $local, 'remote' => null];
        }
    }

    public static function sampleFile(): ?string
    {
        try {
            $slug = app(ThemeManager::class)->active()->slug;
            $dir = public_path('themes/'.$slug);

            if (is_dir($dir)) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file->isFile() && preg_match('/\.(css|js|svg|png|jpe?g|webp|woff2?)$/i', $file->getFilename())) {
                        return 'themes/'.$slug.'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return is_file(public_path('brand/favicon.svg')) ? 'brand/favicon.svg' : null;
    }

    private static function site(): array
    {
        $parts = parse_url((string) config('app.url')) ?: [];

        return [
            'authority' => strtolower(($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '')),
            'path' => rtrim($parts['path'] ?? '', '/'),
        ];
    }

    private static function tag(string $tag, string $name, callable $map): string
    {
        $attributes = [];
        preg_match_all('~\s([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $tag, $found, PREG_SET_ORDER);

        foreach ($found as $a) {
            $attributes[strtolower($a[1])] ??= html_entity_decode(($a[2] ?? '').($a[3] ?? '').($a[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $rewrite = [];

        if (in_array($name, ['img', 'source', 'video', 'audio', 'track', 'script', 'embed'], true) || ($name === 'input' && strtolower($attributes['type'] ?? '') === 'image')) {
            $rewrite['src'] = 'url';
        }

        if (in_array($name, ['img', 'source'], true)) {
            $rewrite['srcset'] = 'srcset';
        }

        if ($name === 'video') {
            $rewrite['poster'] = 'url';
        }

        if ($name === 'link' && array_intersect(preg_split('/\s+/', strtolower(trim($attributes['rel'] ?? ''))) ?: [], self::LINK_RELS) !== []) {
            $rewrite['href'] = 'url';
        }

        if (isset($attributes['style'])) {
            $rewrite['style'] = 'css';
        }

        if ($rewrite === []) {
            return $tag;
        }

        return (string) (preg_replace_callback('~(\s)([^\s"\'>/=]+)(\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~', function (array $a) use ($rewrite, $map) {
            $kind = $rewrite[strtolower((string) $a[2])] ?? null;

            if ($kind === null) {
                return $a[0];
            }

            [$quote, $value] = match (true) {
                $a[4] !== null => ['"', $a[4]],
                $a[5] !== null => ["'", $a[5]],
                default => ['', (string) $a[6]],
            };
            $new = match ($kind) {
                'url' => $map($value) ?? $value,
                'srcset' => self::srcset($value, $map),
                'css' => self::css($value, $map),
            };

            return $new === $value ? $a[0] : $a[1].$a[2].$a[3].$quote.$new.$quote;
        }, $tag, -1, $count, PREG_UNMATCHED_AS_NULL) ?? $tag);
    }

    private static function srcset(string $value, callable $map): string
    {
        return (string) (preg_replace_callback('~(^|,)(\s*)([^\s,](?:\S*[^\s,])?)~', fn (array $m) => $m[1].$m[2].($map($m[3]) ?? $m[3]), $value) ?? $value);
    }

    private static function css(string $css, callable $map): string
    {
        return (string) (preg_replace_callback('~url\(\s*(&quot;|&#0?39;|&apos;|["\']?)(.+?)\1\s*\)~i', function (array $m) use ($map) {
            $new = $map($m[2]);

            return $new === null ? $m[0] : 'url('.$m[1].$new.$m[1].')';
        }, $css) ?? $css);
    }
}
