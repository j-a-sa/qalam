<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Media;

/**
 * The media library: uploaded images and files.
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(MediaLibrary::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface MediaLibrary
{
    public function find(int $id): ?Media;

    /** The public address of the file, or of one of its image sizes (thumbnail, medium, large). */
    public function url(Media $media, ?string $size = null): string;

    /**
     * Adds a local file to the library after checking its real type, as an upload from the dashboard would.
     *
     * @param  array{alt?: array<string, string>|null, caption?: array<string, string>|null, folder?: string|null, uploaded_by?: int|null}  $attributes
     *
     * @throws \InvalidArgumentException when the file is not a type the library accepts
     */
    public function store(string $path, ?string $originalName = null, array $attributes = []): Media;
}
