<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Core\Users\Roles;
use App\Filament\Resources\Roles\RoleResource;
use App\Plugins\Hooks;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions(RoleResource::permissionsFrom($data));
        Hooks::doAction('permission.role.synced', $role, RoleResource::permissionsFrom($data));
        Roles::saveLabels($role->name, ['ar' => $data['label_ar'] ?? '', 'en' => $data['label_en'] ?? '']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $role;
    }
}
