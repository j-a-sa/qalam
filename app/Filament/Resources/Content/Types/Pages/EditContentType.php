<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Types\Pages;

use App\Filament\Resources\Content\Types\ContentTypeResource;
use Filament\Resources\Pages\EditRecord;

class EditContentType extends EditRecord
{
    protected static string $resource = ContentTypeResource::class;
}
