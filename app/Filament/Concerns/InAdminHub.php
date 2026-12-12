<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Filament\Support\AdminHubs;

trait InAdminHub
{
    public static function getNavigationItems(): array
    {
        return app(AdminHubs::class)->navigationItems(static::class) ?? parent::getNavigationItems();
    }
}
