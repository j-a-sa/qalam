<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Roles\RoleResource;
use App\Plugins\Hooks;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRoles extends ListRecords
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.roles.header_actions', [CreateAction::make()], $this));
    }
}
