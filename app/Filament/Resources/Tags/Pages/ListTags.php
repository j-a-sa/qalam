<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Pages;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Tags\TagResource;
use App\Plugins\Hooks;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTags extends ListRecords
{
    protected static string $resource = TagResource::class;

    protected function getHeaderActions(): array
    {
        return HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.tags.header_actions', [CreateAction::make()], $this));
    }
}
