<?php

declare(strict_types=1);

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Concerns\AutosavesPosts;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostTable;
use App\Models\Post;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use AutosavesPosts;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->autosaveActions(), PostTable::duplicateAction(Post::TYPE_PAGE), DeleteAction::make(), RestoreAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['type'], $data['author_id']);

        return $data;
    }
}
