<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);

        if (! Role::query()->where('guard_name', 'web')->exists()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (! Role::query()->where('name', 'contributor')->where('guard_name', 'web')->exists()) {
            $permissions = array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), config('qalam.permissions.contributor'));
            Role::findOrCreate('contributor', 'web')->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->where('name', 'contributor')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
