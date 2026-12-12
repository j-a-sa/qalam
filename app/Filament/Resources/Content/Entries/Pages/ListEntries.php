<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Entries\Pages;

use App\Content\ContentTypes;
use App\Content\Models\ContentType;
use App\Filament\Resources\Content\Entries\EntryResource;
use App\Filament\Resources\Posts\Pages\ListPosts;
use Filament\Actions\CreateAction;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListEntries extends ListPosts
{
    protected static string $resource = EntryResource::class;

    public function getTabs(): array
    {
        return ContentTypes::types()->map(fn (ContentType $type) => Tab::make($type->plural)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('type', $type->slug)))->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return ContentTypes::types()->keys()->first();
    }

    public function getTitle(): string
    {
        return ContentTypes::type($this->activeTab)?->plural ?? parent::getTitle();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(fn () => __('fields.new', ['type' => ContentTypes::type($this->activeTab)?->name ?? __('fields.entry')]))
                ->url(fn () => CreateEntry::getUrl(['type' => $this->activeTab])),
        ];
    }
}
