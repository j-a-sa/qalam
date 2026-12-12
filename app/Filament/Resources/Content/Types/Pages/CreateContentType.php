<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Types\Pages;

use App\Filament\Resources\Content\Types\ContentTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContentType extends CreateRecord
{
    protected static string $resource = ContentTypeResource::class;
}
