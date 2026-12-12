<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content\Groups\Pages;

use App\Filament\Resources\Content\Groups\FieldGroupResource;
use Filament\Resources\Pages\EditRecord;

class EditFieldGroup extends EditRecord
{
    protected static string $resource = FieldGroupResource::class;
}
