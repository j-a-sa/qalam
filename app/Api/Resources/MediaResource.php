<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Abilities;
use App\Api\Support\Viewer;
use App\Models\Media;
use Illuminate\Http\Request;

/** @property Media $resource */
final class MediaResource extends ApiResource
{
    protected function resourceName(): string
    {
        return 'media';
    }

    protected function payload(Request $request): array
    {
        $media = $this->resource;
        $library = Viewer::can($request, Abilities::CONTENT_READ, 'view', $media);

        return [
            'id' => $media->id,
            'url' => $media->url(),
            'mime' => $media->mime,
            'size' => (int) $media->size,
            'width' => $media->width,
            'height' => $media->height,
            'alt' => (object) ($media->alt ?? []),
            'caption' => (object) ($media->caption ?? []),
            'sizes' => (object) collect($media->variants ?? [])->map(fn ($variant, $size) => [
                'url' => $media->url((string) $size),
                'width' => $variant['width'] ?? null,
                'height' => $variant['height'] ?? null,
            ])->all(),
            'filename' => $this->when($library, fn () => $media->filename),
            'original_name' => $this->when($library, fn () => $media->original_name),
            'folder' => $this->when($library, fn () => $media->folder),
            'uploaded_by' => $this->when($library, fn () => $media->uploaded_by),
            'created_at' => self::date($media->created_at),
        ];
    }
}
