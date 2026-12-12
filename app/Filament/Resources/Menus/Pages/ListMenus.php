<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus\Pages;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Menus\MenuResource;
use App\Plugins\Hooks;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMenus extends ListRecords
{
    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.menus.header_actions', [CreateAction::make()], $this));
    }
}
