<?php

namespace QalamImageOptimizer;

use App\Models\Media;
use GdImage;
use Illuminate\Support\Facades\Storage;
use QalamImageOptimizer\Models\ImageFile;
use Throwable;

class Optimizer
{
    public const SOURCES = ['jpg', 'jpeg', 'png', 'webp'];

    /** Never raise memory_limit above this for a single image. */
    public const MEMORY_CEILING = 512 * 1024 * 1024;

    public function __construct(private Plugin $plugin) {}

    public static function supports(string $format): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }

        $info = gd_info();

        return match ($format) {
            'webp' => function_exists('imagewebp') && ! empty($info['WebP Support']),
            'avif' => function_exists('imageavif') && ! empty($info['AVIF Support']),
            default => false,
        };
    }

    public static function eligible(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::SOURCES, true)
            && ! preg_match('~\.(webp|avif)\.(webp|avif)$|\.(jpe?g|png)\.(webp|avif)$~i', $path);
    }

    public function optimize(string $path): ?ImageFile
    {
        $disk = Storage::disk('uploads');

        if (! self::eligible($path) || ! $disk->exists($path) || ! extension_loaded('gd')) {
            return null;
        }

        $file = ImageFile::query()->firstOrNew(['path' => $path]);
        $full = $disk->path($path);
        $originalBytes = (int) filesize($full);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        try {
            $size = @getimagesize($full);

            if (! $size || ! $this->hasMemoryFor((int) $size[0], (int) $size[1])) {
                throw new \RuntimeException('Image too large for available memory');
            }

            $image = match ($ext) {
                'jpg', 'jpeg' => @imagecreatefromjpeg($full),
                'png' => @imagecreatefrompng($full),
                'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($full) : false,
                default => false,
            };

            if (! $image instanceof GdImage) {
                throw new \RuntimeException('Unreadable image');
            }

            $orientation = 1;

            if (in_array($ext, ['jpg', 'jpeg'], true) && function_exists('exif_read_data')) {
                $orientation = (int) (@exif_read_data($full)['Orientation'] ?? 1);
                $image = match ($orientation) {
                    2 => tap($image, fn ($i) => imageflip($i, IMG_FLIP_HORIZONTAL)),
                    3 => imagerotate($image, 180, 0) ?: $image,
                    4 => tap($image, fn ($i) => imageflip($i, IMG_FLIP_VERTICAL)),
                    5 => tap(imagerotate($image, -90, 0) ?: $image, fn ($i) => imageflip($i, IMG_FLIP_HORIZONTAL)),
                    6 => imagerotate($image, -90, 0) ?: $image,
                    7 => tap(imagerotate($image, 90, 0) ?: $image, fn ($i) => imageflip($i, IMG_FLIP_HORIZONTAL)),
                    8 => imagerotate($image, 90, 0) ?: $image,
                    default => $image,
                };
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);
            [$image, $resized] = $this->resize($image);

            if ($resized || $orientation > 1) {
                $this->write($image, $ext, $full);
                clearstatcache(true, $full);
                Media::query()->where('disk', 'uploads')->where('path', $path)->update(['width' => imagesx($image), 'height' => imagesy($image), 'size' => (int) filesize($full)]);
            } else {
                $this->recompress($image, $ext, $full);
            }

            clearstatcache(true, $full);

            $webp = $avif = null;
            $reuse = ! $resized && $orientation <= 1;

            if ($ext !== 'webp' && $this->plugin->setting('webp', true) && self::supports('webp')) {
                $webp = $path.'.webp';

                if (! ($reuse && $disk->exists($webp))) {
                    imagewebp($image, $disk->path($webp), $this->quality('webp_quality', 80, 40, 95));
                }

                $webp = $this->keepIfSmaller($disk, $webp, $full);
            }

            if ($this->plugin->setting('avif', false) && self::supports('avif')) {
                $avif = $path.'.avif';

                if (! ($reuse && $disk->exists($avif))) {
                    imageavif($image, $disk->path($avif), $this->quality('avif_quality', 55, 30, 90), 6);
                }

                $avif = $this->keepIfSmaller($disk, $avif, $full);
            }

            $file->fill([
                'original_bytes' => $file->exists ? $file->original_bytes : $originalBytes,
                'bytes' => (int) filesize($full),
                'width' => imagesx($image),
                'height' => imagesy($image),
                'webp' => $webp,
                'webp_bytes' => $webp ? $disk->size($webp) : null,
                'avif' => $avif,
                'avif_bytes' => $avif ? $disk->size($avif) : null,
                'error' => null,
                'processed_at' => now(),
            ])->save();

            imagedestroy($image);
        } catch (Throwable $e) {
            $file->fill(['original_bytes' => $file->original_bytes ?: $originalBytes, 'bytes' => $originalBytes, 'error' => mb_substr($e->getMessage(), 0, 255), 'processed_at' => now()])->save();
        }

        return $file;
    }

    private function resize(GdImage $image): array
    {
        $max = (int) $this->plugin->setting('max_dimension', 2560);
        $width = imagesx($image);
        $height = imagesy($image);

        if ($max <= 0 || ($width <= $max && $height <= $max)) {
            return [$image, false];
        }

        $ratio = min($max / $width, $max / $height);
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));
        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);

        return [$canvas, true];
    }

    private function recompress(GdImage $image, string $ext, string $full): void
    {
        if (! in_array($ext, ['jpg', 'jpeg'], true)) {
            return;
        }

        $temp = $full.'.qio-tmp';
        imageinterlace($image, true);
        imagejpeg($image, $temp, $this->quality('jpeg_quality', 82, 40, 95));

        if (is_file($temp) && filesize($temp) > 0 && filesize($temp) < filesize($full)) {
            @rename($temp, $full);
        }

        @unlink($temp);
    }

    /**
     * Replaces the original only once the resized copy is fully written and readable,
     * so a full disk or a crash never leaves a truncated original behind.
     */
    private function write(GdImage $image, string $ext, string $full): void
    {
        imageinterlace($image, in_array($ext, ['jpg', 'jpeg'], true));
        $temp = $full.'.qio-tmp';

        try {
            $ok = match ($ext) {
                'jpg', 'jpeg' => @imagejpeg($image, $temp, $this->quality('jpeg_quality', 82, 40, 95)),
                'png' => @imagepng($image, $temp, 7),
                'webp' => @imagewebp($image, $temp, $this->quality('webp_quality', 80, 40, 95)),
            };
            clearstatcache(true, $temp);

            if (! $ok || ! is_file($temp) || filesize($temp) === 0 || @getimagesize($temp) === false || ! @rename($temp, $full)) {
                throw new \RuntimeException('Could not write the resized image');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    private function keepIfSmaller($disk, string $derived, string $source): ?string
    {
        clearstatcache(true, $disk->path($derived));

        if (! $disk->exists($derived) || $disk->size($derived) === 0 || $disk->size($derived) >= filesize($source)) {
            $disk->delete($derived);

            return null;
        }

        return $derived;
    }

    private function quality(string $key, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int) $this->plugin->setting($key, $default)));
    }

    private function hasMemoryFor(int $width, int $height): bool
    {
        return self::memoryAllows($width, $height);
    }

    /**
     * Whether an image of this size can be processed. memory_limit may be raised for it,
     * but never above MEMORY_CEILING (shared hosting); bigger images are skipped.
     */
    public static function memoryAllows(int $width, int $height): bool
    {
        $needed = (int) ($width * $height * 5 * 2.2) + 24 * 1024 * 1024;
        $total = memory_get_usage(true) + $needed;

        if ($total > self::MEMORY_CEILING) {
            return false;
        }

        $limit = (string) ini_get('memory_limit');

        if ($limit === '-1') {
            return true;
        }

        $bytes = (int) $limit * match (strtolower(substr($limit, -1))) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };

        if ($total > $bytes) {
            @ini_set('memory_limit', (string) $total);

            return ini_get('memory_limit') === (string) $total;
        }

        return true;
    }
}
