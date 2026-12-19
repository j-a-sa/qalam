<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages;

use App\Core\Content\DefaultCategory;
use App\Filament\Resources\Posts\PostResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePost extends CreateRecord
{
    protected static string $resource = PostResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $resource = static::getResource();
        $data['type'] = $resource::TYPE;
        $data['author_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        DefaultCategory::apply($this->getRecord());
    }
}
