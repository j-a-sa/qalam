<?php

declare(strict_types=1);

namespace App\Filament\Clusters;

use App\Models\User;
use BackedEnum;
use Filament\Clusters\Cluster;
use UnitEnum;

/**
 * System → Maintenance & Tools. Pages join it with `protected static ?string $cluster = MaintenanceTools::class;`
 * and should gate themselves with `MaintenanceTools::isSuperAdmin()` in canAccess().
 */
class MaintenanceTools extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'maintenance-tools';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.maintenance_tools');
    }

    public static function getClusterBreadcrumb(): ?string
    {
        return __('admin.nav.maintenance_tools');
    }

    /** "Super-admin": a real administrator. Demo accounts never qualify, even with the admin role. */
    public static function isSuperAdmin(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user instanceof User && $user->hasRole('admin') && ! $user->isDemoAccount();
    }

    public static function canAccess(): bool
    {
        return static::isSuperAdmin();
    }
}
