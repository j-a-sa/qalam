<?php

namespace QalamImageOptimizer;

use Illuminate\Support\Facades\Storage;
use QalamImageOptimizer\Models\ImageFile;

final class Picture
{
    public static function rewrite(string $html): string
    {
        $base = rtrim(Storage::disk('uploads')->url(''), '/').'/';
        $relativeBase = (string) parse_url($base, PHP_URL_PATH);

        if (! str_contains($html, '<img') || (! str_contains($html, $base) && ! str_contains($html, $relativeBase))) {
            return $html;
        }

        $kept = [];
        $html = (string) preg_replace_callback('~<picture\b.*?</picture>~is', function (array $m) use (&$kept) {
            $kept[] = $m[0];

            return '<!--qio-picture-'.(count($kept) - 1).'-->';
        }, $html);

        preg_match_all('~<img\b[^>]*\ssrc="([^"]+)"[^>]*>~i', $html, $matches);
        $paths = [];

        foreach (array_unique($matches[1]) as $src) {
            if ($path = self::relative(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base, $relativeBase)) {
                $paths[$src] = $path;
            }
        }

        if ($paths !== []) {
            $files = ImageFile::query()->whereIn('path', array_values($paths))->where(fn ($q) => $q->whereNotNull('webp')->orWhereNotNull('avif'))->get()->keyBy('path');
            $disk = Storage::disk('uploads');

            $html = (string) preg_replace_callback('~<img\b[^>]*\ssrc="([^"]+)"[^>]*>~i', function (array $m) use ($paths, $files, $disk) {
                $file = isset($paths[$m[1]]) ? $files->get($paths[$m[1]]) : null;

                if (! $file) {
                    return $m[0];
                }

                $sources = '';

                if ($file->avif) {
                    $sources .= '<source type="image/avif" srcset="'.e($disk->url($file->avif)).'">';
                }

                if ($file->webp) {
                    $sources .= '<source type="image/webp" srcset="'.e($disk->url($file->webp)).'">';
                }

                return '<picture>'.$sources.$m[0].'</picture>';
            }, $html);
        }

        return (string) preg_replace_callback('~<!--qio-picture-(\d+)-->~', fn (array $m) => $kept[(int) $m[1]] ?? '', $html);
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

        return $path !== '' && ! str_contains($path, '..') && Optimizer::eligible($path) ? $path : null;
    }
}
