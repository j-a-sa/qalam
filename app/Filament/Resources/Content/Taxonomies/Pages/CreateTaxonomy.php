<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Taxonomies\Pages;

use App\Filament\Resources\Content\Taxonomies\TaxonomyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTaxonomy extends CreateRecord
{
    protected static string $resource = TaxonomyResource::class;
}
