<?php

declare(strict_types=1);

namespace App\Models;

use App\Plugins\Hooks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    public const SIZES = [
        'thumbnail' => [150, 150, true],
        'medium' => [768, 768, false],
        'large' => [1536, 1536, false],
    ];

    protected $table = 'media';

    /**
     * The sizes made for each uploaded image: Settings, Media can change the width, height and (for the
     * thumbnail) cropping of each, within 16 to 10000 pixels.
     *
     * @return array<string, array{0: int, 1: int, 2: bool}>
     */
    public static function sizes(): array
    {
        $settings = (array) rescue(fn () => app(\App\Core\Settings\Settings::class)->group('media'), [], false);
        $sizes = [];

        foreach (self::SIZES as $name => [$width, $height, $crop]) {
            $pick = fn (string $key, int $default): int => is_numeric($settings[$name.'_'.$key] ?? null) ? min(10000, max(16, (int) $settings[$name.'_'.$key])) : $default;
            $sizes[$name] = [$pick('width', $width), $pick('height', $height), $name === 'thumbnail' ? (bool) ($settings['thumbnail_crop'] ?? $crop) : $crop];
        }

        return $sizes;
    }

    /** "  منتجات // أحذية " -> "منتجات/أحذية"; empty means no folder. */
    public static function folderName(?string $folder): ?string
    {
        $parts = array_filter(array_map(fn (string $p) => trim(strip_tags($p)), explode('/', (string) $folder)), fn (string $p) => $p !== '');

        return $parts === [] ? null : mb_substr(implode('/', $parts), 0, 120);
    }

    /** @return list<string> */
    public static function folders(): array
    {
        return static::query()->whereNotNull('folder')->distinct()->orderBy('folder')->pluck('folder')->all();
    }

    protected $attributes = ['disk' => 'uploads'];

    protected $fillable = ['disk', 'path', 'filename', 'original_name', 'mime', 'size', 'width', 'height', 'alt', 'caption', 'variants', 'formats', 'uploaded_by', 'folder'];

    protected function casts(): array
    {
        return [
            'alt' => 'array',
            'caption' => 'array',
            'variants' => 'array',
            'formats' => 'array',
        ];
    }

    /** The modern copy (AVIF or WebP) of the original or of one size, keyed by MIME type. */
    public function formatUrl(string $type, ?string $size = null): ?string
    {
        $path = $this->formats[$type][$size ?? 'original'] ?? null;

        return is_string($path) && $path !== '' ? Storage::disk($this->disk)->url($path) : null;
    }

    /** @return list<string> every stored file of this item: the original, its sizes and their modern copies */
    public function storedPaths(): array
    {
        $paths = [$this->path, ...array_column($this->variants ?? [], 'path')];

        foreach ((array) ($this->formats ?? []) as $copies) {
            array_push($paths, ...array_values((array) $copies));
        }

        return array_values(array_filter($paths, fn ($path) => is_string($path) && $path !== ''));
    }

    protected static function booted(): void
    {
        static::creating(function (Media $media) {
            $before = ['original_name' => $media->original_name, 'folder' => $media->folder, 'alt' => $media->alt, 'caption' => $media->caption];
            $after = Hooks::applyTypedFilters('array', 'media.file.uploading', $before, $media);

            foreach ($before as $key => $value) {
                if (! array_key_exists($key, $after) || $after[$key] === $value) {
                    continue;
                }

                $new = $after[$key];
                $media->{$key} = match ($key) {
                    'original_name' => is_string($new) && trim($new) !== '' ? mb_substr(strip_tags($new), 0, 255) : $value,
                    'folder' => is_string($new) || $new === null ? static::folderName($new) : $value,
                    default => is_array($new) || $new === null ? $new : $value,
                };
            }
        });

        static::updated(fn (Media $media) => Hooks::doAction('media.file.updated', $media));
        static::deleting(fn (Media $media) => Hooks::doAction('media.file.deleting', $media));

        static::deleted(function (Media $media) {
            $disk = Storage::disk($media->disk);
            $disk->delete($media->storedPaths());
            Hooks::doAction('media.file.deleted', $media);
        });
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function url(?string $size = null): string
    {
        $path = $size && isset($this->variants[$size]['path']) ? $this->variants[$size]['path'] : $this->path;

        return Storage::disk($this->disk)->url($path);
    }

    public function altText(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $alt = $this->alt ?? [];

        return (string) ($alt[$locale] ?? collect($alt)->filter()->first() ?? '');
    }
}
