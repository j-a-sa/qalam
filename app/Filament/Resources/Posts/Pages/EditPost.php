<?php

declare(strict_types=1);

namespace App\Filament\Resources\Posts\Pages;

use App\Core\Content\DefaultCategory;
use App\Filament\Resources\Concerns\AutosavesPosts;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Posts\PostTable;
use App\Models\Post;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditPost extends EditRecord
{
    use AutosavesPosts {
        afterSave as clearAutosave;
    }

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->autosaveActions(), PostTable::duplicateAction(Post::TYPE_POST), DeleteAction::make(), RestoreAction::make()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['type'], $data['author_id']);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->clearAutosave();
        DefaultCategory::apply($this->getRecord());
    }
}
