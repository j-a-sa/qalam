<?php

declare(strict_types=1);

namespace App\Filament\Resources\Media\Pages;

use App\Core\Media\UploadGuard;
use App\Filament\Resources\Media\MediaResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CreateMedia extends CreateRecord
{
    protected static string $resource = MediaResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $disk = Storage::disk('uploads');
        $path = $data['path'];
        $mime = UploadGuard::inspect($disk->path($path));

        if ($mime === null) {
            $disk->delete($path);

            throw ValidationException::withMessages(['data.path' => __('content.media.invalid_type')]);
        }

        return array_merge($data, [
            'disk' => 'uploads',
            'filename' => basename($path),
            'original_name' => mb_substr((string) ($data['original_name'] ?? basename($path)), 0, 255),
            'mime' => $mime,
            'size' => (int) $disk->size($path),
            'uploaded_by' => auth()->id(),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
