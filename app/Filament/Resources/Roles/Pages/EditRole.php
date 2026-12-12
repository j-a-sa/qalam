<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Core\Users\Roles;
use App\Filament\Resources\Roles\RoleResource;
use App\Plugins\Hooks;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        abort_unless(RoleResource::canEdit($this->getRecord()), 403);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RoleResource::fillFrom($this->getRecord()->load('permissions'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        abort_unless(RoleResource::canEdit($record), 403);

        if (! in_array($record->name, Roles::BUILT_IN, true) && isset($data['name']) && $data['name'] !== $record->name) {
            Roles::forget($record->name);
            $record->update(['name' => $data['name']]);
        }

        $record->syncPermissions(RoleResource::permissionsFrom($data));
        Hooks::doAction('permission.role.synced', $record, RoleResource::permissionsFrom($data));

        if (! in_array($record->name, Roles::BUILT_IN, true)) {
            Roles::saveLabels($record->name, ['ar' => $data['label_ar'] ?? '', 'en' => $data['label_en'] ?? '']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn () => RoleResource::canDelete($this->getRecord()))->after(fn () => Roles::forget($this->getRecord()->name))];
    }
}
