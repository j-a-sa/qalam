<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Entries\Pages;

use App\Content\ContentTypes;
use App\Filament\Resources\Content\Entries\EntryResource;
use App\Filament\Resources\Posts\Pages\EditPost;
use App\Models\Post;
use App\Themes\ViewData;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;

class EditEntry extends EditPost
{
    protected static string $resource = EntryResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label(__('fields.view'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (Post $record) => ViewData::postUrl($record), shouldOpenInNewTab: true)
                ->visible(fn (Post $record) => $record->status === Post::PUBLISHED && ContentTypes::type($record->type) !== null),
            DeleteAction::make()->successRedirectUrl(fn (Post $record) => ListEntries::getUrl(['tab' => $record->type])),
        ];
    }
}
