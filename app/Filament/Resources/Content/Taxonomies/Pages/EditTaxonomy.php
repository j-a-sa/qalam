<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Taxonomies\Pages;

use App\Filament\Resources\Content\Taxonomies\TaxonomyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTaxonomy extends EditRecord
{
    protected static string $resource = TaxonomyResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
