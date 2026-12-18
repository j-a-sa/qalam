<?php

declare(strict_types=1);

namespace App\Core\Media;

use App\Jobs\ProcessImage;
use App\Models\Media;
use App\Plugins\Hooks;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImageProcessor
{
    public const PROCESSABLE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /** memory_limit is never raised above this for image resizing (about 50 megapixels fit). */
    public const MEMORY_CEILING = 512 * 1024 * 1024;

    /** Modern formats, best first, with the extension added to the copy's file name. */
    public const MODERN = ['image/avif' => 'avif', 'image/webp' => 'webp'];

    /** Images above this many pixels are processed by the queue, so an upload never waits on them. */
    public const QUEUE_PIXELS = 8_000_000;

    /**
     * Processes a new upload: small images at once, large ones on the queue (when a real queue runs),
     * where a worker can take the memory and time they need without slowing the upload.
     */
    public function handleUpload(Media $media): void
    {
        if (! in_array($media->mime, self::PROCESSABLE, true)) {
            return;
        }

        $size = @getimagesize(Storage::disk($media->disk)->path($media->path));

        if ($size && $size[0] * $size[1] > self::QUEUE_PIXELS && config('queue.default') !== 'sync') {
            $media->forceFill(['width' => $size[0], 'height' => $size[1]])->saveQuietly();
            ProcessImage::dispatch($media->id);

            return;
        }

        $this->process($media);
    }

    /** The modern format this server can write: AVIF when GD or Imagick can, otherwise WebP, otherwise none. */
    public static function modernType(): ?string
    {
        $type = Hooks::applyFilters('media.image.modern_format', self::bestType());

        return is_string($type) && isset(self::MODERN[$type]) && self::canWrite($type) ? $type : null;
    }

    public static function canWrite(string $type): bool
    {
        return match ($type) {
            'image/avif' => self::gdAvif() || self::imagickAvif(),
            'image/webp' => function_exists('imagewebp') && ! empty(gd_info()['WebP Support']),
            default => false,
        };
    }

    private static function bestType(): ?string
    {
        foreach (array_keys(self::MODERN) as $type) {
            if (self::canWrite($type)) {
                return $type;
            }
        }

        return null;
    }

    private static function gdAvif(): bool
    {
        return function_exists('imageavif') && function_exists('gd_info') && ! empty(gd_info()['AVIF Support']);
    }

    private static function imagickAvif(): bool
    {
        try {
            return extension_loaded('imagick') && \Imagick::queryFormats('AVIF') !== [];
        } catch (Throwable) {
            return false;
        }
    }

    public function process(Media $media): void
    {
        if (! in_array($media->mime, self::PROCESSABLE, true) || ! extension_loaded('gd')) {
            return;
        }

        $disk = Storage::disk($media->disk);
        $source = $disk->path($media->path);
        $size = @getimagesize($source);

        if (! $size || ! $this->hasMemoryFor((int) $size[0], (int) $size[1])) {
            if ($size) {
                $media->forceFill(['width' => $size[0], 'height' => $size[1]])->saveQuietly();
            }

            return;
        }

        try {
            $image = $this->load($source, $media->mime);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        if (! $image) {
            return;
        }

        Hooks::doAction('media.image.processing', $media);

        $width = imagesx($image);
        $height = imagesy($image);
        $variants = [];
        $modern = $media->mime === 'image/gif' ? null : self::modernType();
        $modern = $modern === $media->mime ? null : $modern;
        $copies = [];

        foreach ($this->sizes($media) as $name => [$maxWidth, $maxHeight, $crop]) {
            if ($width <= $maxWidth && $height <= $maxHeight && ! $crop) {
                continue;
            }

            $resized = $crop
                ? $this->crop($image, $width, $height, $maxWidth, $maxHeight)
                : $this->fit($image, $width, $height, $maxWidth, $maxHeight);

            $info = pathinfo($media->path);
            $path = ($info['dirname'] !== '.' ? $info['dirname'].'/' : '').$info['filename'].'-'.$name.'.'.$info['extension'];

            $this->save($resized, $disk->path($path), $media->mime, $this->quality($media->mime, $name));

            $variants[$name] = ['path' => $path, 'width' => imagesx($resized), 'height' => imagesy($resized)];

            if ($modern !== null && ($copy = $this->modernCopy($resized, $disk, $path, $modern, $name)) !== null) {
                $copies[$name] = $copy;
            }

            imagedestroy($resized);
        }

        if ($modern !== null && ($copy = $this->modernCopy($image, $disk, $media->path, $modern, 'original')) !== null) {
            $copies['original'] = $copy;
        }

        imagedestroy($image);

        $media->forceFill([
            'width' => $width,
            'height' => $height,
            'variants' => $variants,
            'formats' => $copies === [] ? null : [$modern => $copies],
        ])->saveQuietly();

        Hooks::doAction('media.image.processed', $media, $variants);
    }

    public function sizes(?Media $media = null): array
    {
        $sizes = [];

        foreach (Hooks::applyTypedFilters('array', 'media.image.sizes', Media::sizes(), $media) as $name => $size) {
            $size = is_array($size) ? array_values($size) : [];

            if (! is_string($name) || ! preg_match('/^[a-z0-9_-]{1,40}$/', $name) || ! is_int($size[0] ?? null) || ! is_int($size[1] ?? null)) {
                continue;
            }

            if ($size[0] < 1 || $size[1] < 1 || $size[0] > 10000 || $size[1] > 10000) {
                continue;
            }

            $sizes[$name] = [$size[0], $size[1], (bool) ($size[2] ?? false)];
        }

        return $sizes;
    }

    public function quality(string $mime, string $size): int
    {
        [$default, $max] = match ($mime) {
            'image/png' => [6, 9],
            'image/webp' => [80, 100],
            'image/avif' => [55, 100],
            default => [82, 100],
        };

        $quality = Hooks::applyTypedFilters('int', 'media.image.quality', $default, $mime, $size);

        return is_int($quality) && $quality >= 0 && $quality <= $max ? $quality : $default;
    }

    /** Estimated bytes GD needs to decode and resize an image of this size. */
    public static function memoryNeeded(int $width, int $height): int
    {
        return (int) ($width * $height * 5 * 1.8) + 16 * 1024 * 1024;
    }

    /**
     * Whether resizing fits in memory. memory_limit is raised when needed, but never above MEMORY_CEILING:
     * a small file declaring huge dimensions (decompression bomb) would otherwise take the server's memory.
     * Such images are kept as uploaded, without resized variants.
     */
    public function hasMemoryFor(int $width, int $height): bool
    {
        if ($width <= 0 || $height <= 0) {
            return false;
        }

        $needed = self::memoryNeeded($width, $height);
        $usage = memory_get_usage(true);

        if ($usage + $needed > self::MEMORY_CEILING) {
            return false;
        }

        $limit = $this->bytes((string) ini_get('memory_limit'));

        if ($limit <= 0) {
            return true;
        }

        if ($usage + $needed > $limit) {
            @ini_set('memory_limit', (string) min(self::MEMORY_CEILING, $usage + $needed));
            $limit = $this->bytes((string) ini_get('memory_limit'));
        }

        return $limit <= 0 || $usage + $needed <= $limit;
    }

    private function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function load(string $path, string $mime): GdImage|false
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif' => @imagecreatefromgif($path),
            default => false,
        };
    }

    private function fit(GdImage $image, int $width, int $height, int $maxWidth, int $maxHeight): GdImage
    {
        $ratio = min($maxWidth / $width, $maxHeight / $height, 1);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $canvas = $this->canvas($newWidth, $newHeight);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    private function crop(GdImage $image, int $width, int $height, int $targetWidth, int $targetHeight): GdImage
    {
        $ratio = max($targetWidth / $width, $targetHeight / $height);
        $cropWidth = (int) round($targetWidth / $ratio);
        $cropHeight = (int) round($targetHeight / $ratio);
        $x = (int) (($width - $cropWidth) / 2);
        $y = (int) (($height - $cropHeight) / 2);

        $canvas = $this->canvas($targetWidth, $targetHeight);
        imagecopyresampled($canvas, $image, 0, 0, $x, $y, $targetWidth, $targetHeight, $cropWidth, $cropHeight);

        return $canvas;
    }

    private function canvas(int $width, int $height): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        return $canvas;
    }

    /**
     * Writes the modern copy of one file next to it ("photo-medium.jpg.avif") and keeps it only when it
     * is smaller than the file it stands for; returns its path.
     */
    private function modernCopy(GdImage $image, Filesystem $disk, string $path, string $type, string $size): ?string
    {
        $copy = $path.'.'.self::MODERN[$type];
        $target = $disk->path($copy);

        try {
            $written = match ($type) {
                'image/avif' => self::gdAvif()
                    ? @imageavif($image, $target, $this->quality($type, $size), 6)
                    : $this->writeWithImagick($disk->path($path), $target, 'avif', $this->quality($type, $size)),
                'image/webp' => @imagewebp($image, $target, $this->quality($type, $size)),
                default => false,
            };
        } catch (Throwable $e) {
            report($e);
            $written = false;
        }

        clearstatcache(true, $target);

        if (! $written || ! is_file($target) || filesize($target) === 0 || filesize($target) >= (int) @filesize($disk->path($path))) {
            @unlink($target);

            return null;
        }

        return $copy;
    }

    private function writeWithImagick(string $source, string $target, string $format, int $quality): bool
    {
        $imagick = new \Imagick($source);
        $imagick->setImageFormat($format);
        $imagick->setImageCompressionQuality($quality);
        $written = $imagick->writeImage($target);
        $imagick->clear();

        return $written;
    }

    private function save(GdImage $image, string $path, string $mime, int $quality): void
    {
        match ($mime) {
            'image/jpeg' => imagejpeg($image, $path, $quality),
            'image/png' => imagepng($image, $path, $quality),
            'image/webp' => imagewebp($image, $path, $quality),
            'image/gif' => imagegif($image, $path),
        };
    }
}
