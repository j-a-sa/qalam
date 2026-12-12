<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Entries\Pages;

use App\Content\ContentTypes;
use App\Filament\Resources\Content\Entries\EntryResource;
use App\Filament\Resources\Posts\Pages\CreatePost;

class CreateEntry extends CreatePost
{
    protected static string $resource = EntryResource::class;

    public function getTitle(): string
    {
        $type = ContentTypes::type($this->data['type'] ?? request()->query('type'));

        return $type ? __('fields.new', ['type' => $type->name]) : parent::getTitle();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(ContentTypes::type($data['type'] ?? null) !== null, 422);
        $data['author_id'] = auth()->id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return EditEntry::getUrl(['record' => $this->getRecord()]);
    }
}
