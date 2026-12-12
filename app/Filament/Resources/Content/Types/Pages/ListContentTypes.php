<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Types\Pages;

use App\Filament\Resources\Content\Types\ContentTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContentTypes extends ListRecords
{
    protected static string $resource = ContentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
