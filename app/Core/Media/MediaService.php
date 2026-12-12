<?php

declare(strict_types=1);

namespace App\Core\Media;

use App\Contracts\MediaLibrary;
use App\Models\Media;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class MediaService implements MediaLibrary
{
    public function find(int $id): ?Media
    {
        return Media::query()->find($id);
    }

    public function url(Media $media, ?string $size = null): string
    {
        return $media->url($size);
    }

    public function store(string $path, ?string $originalName = null, array $attributes = []): Media
    {
        $mime = is_file($path) ? UploadGuard::inspect($path) : null;

        if ($mime === null) {
            throw new InvalidArgumentException(__('content.media.invalid_type'));
        }

        $disk = Storage::disk('uploads');
        $stored = (string) $disk->putFileAs(now()->format('Y/m'), new File($path), Str::lower(Str::random(40)).'.'.UploadGuard::extension($mime));

        return Media::query()->create([
            'disk' => 'uploads',
            'path' => $stored,
            'filename' => basename($stored),
            'original_name' => mb_substr(strip_tags($originalName ?? basename($path)), 0, 255),
            'mime' => $mime,
            'size' => (int) $disk->size($stored),
            'alt' => $attributes['alt'] ?? null,
            'caption' => $attributes['caption'] ?? null,
            'folder' => Media::folderName($attributes['folder'] ?? null),
            'uploaded_by' => $attributes['uploaded_by'] ?? null,
        ])->fresh();
    }
}
