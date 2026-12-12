<?php

declare(strict_types=1);

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Pages\PageResource;
use App\Plugins\Hooks;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.pages.header_actions', [CreateAction::make()], $this));
    }
}
