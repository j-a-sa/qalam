<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages;

use App\Filament\Resources\Concerns\HookedComponents;
use App\Filament\Resources\Posts\PostResource;
use App\Plugins\Hooks;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPosts extends ListRecords
{
    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return HookedComponents::actions(Hooks::applyTypedFilters('array', 'admin.posts.header_actions', [CreateAction::make()], $this));
    }
}
