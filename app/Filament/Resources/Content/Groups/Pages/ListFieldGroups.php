<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Groups\Pages;

use App\Filament\Resources\Content\Groups\FieldGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFieldGroups extends ListRecords
{
    protected static string $resource = FieldGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
