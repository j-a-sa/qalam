<?php

declare(strict_types=1);

namespace App\Core\Media;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Lets browsers pick the best copy of each uploaded image: the resized copies Qalam makes on upload
 * (srcset and sizes), the AVIF or WebP copy in a <picture> when one exists, and always width and height
 * so nothing shifts while loading. Every image is decoded asynchronously and loaded lazily except the
 * page's main (LCP) image, which is fetched early with fetchpriority="high".
 */
final class ResponsiveImages
{
    public const SIZES = '(max-width: 800px) 100vw, 800px';

    public static function srcset(Media $media, ?string $type = null): string
    {
        $candidates = [];

        foreach (['medium', 'large'] as $size) {
            $variant = $media->variants[$size] ?? null;

            if (is_array($variant) && ! empty($variant['width']) && ! empty($variant['path'])) {
                $url = $type === null ? $media->url($size) : $media->formatUrl($type, $size);

                if ($url !== null) {
                    $candidates[(int) $variant['width']] = $url.' '.(int) $variant['width'].'w';
                }
            }
        }

        if ($candidates === [] && $type === null) {
            return '';
        }

        if ($media->width && ! isset($candidates[(int) $media->width])) {
            $url = $type === null ? $media->url() : $media->formatUrl($type);

            if ($url !== null) {
                $candidates[(int) $media->width] = $url.' '.(int) $media->width.'w';
            }
        }

        ksort($candidates);

        return implode(', ', $candidates);
    }

    /** @return array<string, string> MIME type => srcset of the modern copies, best format first */
    public static function sources(Media $media): array
    {
        $sources = [];

        foreach (array_keys(ImageProcessor::MODERN) as $type) {
            if (! empty($media->formats[$type]) && ($srcset = self::srcset($media, $type)) !== '') {
                $sources[$type] = $srcset;
            }
        }

        return $sources;
    }

    /**
     * Builds the full markup for one image from its view data (ViewData::image): a <picture> when
     * modern copies exist, otherwise a plain <img>. Options: size (thumbnail|medium|large|url),
     * sizes, class, priority (true for the page's main image).
     */
    public static function tag(array $image, array $options = []): string
    {
        $size = in_array($options['size'] ?? null, ['thumbnail', 'medium', 'large', 'url'], true) ? $options['size'] : 'large';
        $src = (string) ($image[$size] ?? $image['url'] ?? '');

        if ($src === '') {
            return '';
        }

        $sizes = (string) ($options['sizes'] ?? self::SIZES);
        $attributes = ['src' => $src, 'alt' => (string) ($image['alt'] ?? '')];

        if (! empty($image['srcset']) && $size !== 'thumbnail') {
            $attributes['srcset'] = (string) $image['srcset'];
            $attributes['sizes'] = $sizes;
        }

        if (! empty($image['width']) && ! empty($image['height'])) {
            [$attributes['width'], $attributes['height']] = self::dimensions($image, $size);
        }

        if (! empty($options['class'])) {
            $attributes['class'] = (string) $options['class'];
        }

        $attributes += ! empty($options['priority'])
            ? ['fetchpriority' => 'high', 'decoding' => 'async']
            : ['loading' => 'lazy', 'decoding' => 'async'];

        $img = '<img';

        foreach ($attributes as $name => $value) {
            $img .= ' '.$name.'="'.e((string) $value).'"';
        }

        $img .= '>';
        $sources = $size === 'thumbnail' ? [] : (array) ($image['sources'] ?? []);

        if (! empty($options['priority'])) {
            self::preloadLead($src, $sources, $attributes['srcset'] ?? null, $sizes);
        }

        return $sources === [] ? $img : '<picture>'.self::sourceTags($sources, $sizes).$img.'</picture>';
    }

    /** Post content: adds srcset, sizes, width, height, decoding and loading, and wraps modern copies in <picture>. */
    public static function apply(string $html, bool $leadImage = false): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        try {
            $base = rtrim(Storage::disk('uploads')->url(''), '/').'/';
            $relativeBase = (string) parse_url($base, PHP_URL_PATH);

            $kept = [];
            $html = (string) preg_replace_callback('~<picture\b.*?</picture>~is', function (array $m) use (&$kept) {
                $kept[] = $m[0];

                return '<!--qalam-picture-'.(count($kept) - 1).'-->';
            }, $html);

            preg_match_all('~<img\b[^>]*\ssrc="([^"]+)"[^>]*>~i', $html, $matches);
            $paths = [];

            foreach (array_unique($matches[1]) as $src) {
                if ($path = self::relative(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base, $relativeBase)) {
                    $paths[$src] = $path;
                }
            }

            $media = $paths === [] ? collect() : Media::query()->where('disk', 'uploads')->whereIn('path', array_values($paths))
                ->get(['id', 'disk', 'path', 'width', 'height', 'variants', 'formats'])->keyBy('path');
            $first = true;

            $html = (string) preg_replace_callback('~<img\b[^>]*>~i', function (array $m) use ($paths, $media, $leadImage, &$first) {
                $lead = $leadImage && $first;
                $first = false;
                $tag = $m[0];
                $item = preg_match('~\ssrc="([^"]+)"~i', $tag, $src) && isset($paths[$src[1]]) ? $media->get($paths[$src[1]]) : null;
                $extra = '';
                $sources = [];

                if ($item) {
                    if (! preg_match('~\ssrcset=~i', $tag) && ($srcset = self::srcset($item)) !== '') {
                        $extra .= ' srcset="'.e($srcset).'" sizes="'.self::SIZES.'"';
                        $sources = self::sources($item);
                    }

                    if ($item->width && $item->height && ! preg_match('~\swidth=~i', $tag) && ! preg_match('~\sheight=~i', $tag)) {
                        $extra .= ' width="'.(int) $item->width.'" height="'.(int) $item->height.'"';
                    }
                }

                if (! preg_match('~\sdecoding=~i', $tag)) {
                    $extra .= ' decoding="async"';
                }

                if ($lead) {
                    if ($item && preg_match('~\ssrc="([^"]+)"~i', $tag, $leadSrc)) {
                        self::preloadLead(html_entity_decode($leadSrc[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $sources, self::srcset($item) ?: null, self::SIZES);
                    }

                    $tag = (string) preg_replace('~\sloading="lazy"~i', '', $tag);
                    $extra .= preg_match('~\sfetchpriority=~i', $tag) ? '' : ' fetchpriority="high"';
                } elseif (! preg_match('~\sloading=~i', $tag)) {
                    $extra .= ' loading="lazy"';
                }

                $img = '<img'.$extra.substr($tag, 4);

                return $sources === [] ? $img : '<picture>'.self::sourceTags($sources, self::SIZES).$img.'</picture>';
            }, $html);

            return (string) preg_replace_callback('~<!--qalam-picture-(\d+)-->~', fn (array $m) => $kept[(int) $m[1]] ?? '', $html);
        } catch (Throwable $e) {
            report($e);

            return $html;
        }
    }

    /** Asks for the main image early, in the best format the browser takes (a typed preload is skipped otherwise). */
    private static function preloadLead(string $src, array $sources, ?string $srcset, string $sizes): void
    {
        $type = array_key_first($sources);
        $attributes = ['fetchpriority' => 'high'];

        if ($type !== null) {
            $attributes += ['type' => (string) $type, 'imagesrcset' => (string) $sources[$type], 'imagesizes' => $sizes];
        } elseif ($srcset) {
            $attributes += ['imagesrcset' => $srcset, 'imagesizes' => $sizes];
        }

        \App\Themes\ThemeAssets::preload($src, 'image', $attributes);
    }

    private static function sourceTags(array $sources, string $sizes): string
    {
        $tags = '';

        foreach ($sources as $type => $srcset) {
            $tags .= '<source type="'.e((string) $type).'" srcset="'.e((string) $srcset).'" sizes="'.e($sizes).'">';
        }

        return $tags;
    }

    /** @return array{0: int, 1: int} the width and height of the chosen size, from the original's ratio */
    private static function dimensions(array $image, string $size): array
    {
        $width = (int) $image['width'];
        $height = (int) $image['height'];
        $box = Media::sizes()[$size] ?? null;

        if ($box && $box[2]) {
            return [$box[0], $box[1]];
        }

        if ($box && ($width > $box[0] || $height > $box[1])) {
            $scale = min($box[0] / $width, $box[1] / $height);

            return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        }

        return [$width, $height];
    }

    private static function relative(string $src, string $base, string $relativeBase): ?string
    {
        $src = strtok($src, '?#') ?: $src;

        if (str_starts_with($src, $base)) {
            $path = substr($src, strlen($base));
        } elseif ($relativeBase !== '' && $relativeBase !== '/' && str_starts_with($src, $relativeBase)) {
            $path = substr($src, strlen($relativeBase));
        } else {
            return null;
        }

        $path = rawurldecode(ltrim($path, '/'));

        return $path !== '' && ! str_contains($path, '..') ? $path : null;
    }
}
