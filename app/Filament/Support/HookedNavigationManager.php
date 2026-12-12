<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Plugins\Hooks;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Navigation\NavigationManager;

class HookedNavigationManager extends NavigationManager
{
    public function mountNavigation(): void
    {
        parent::mountNavigation();

        $items = Hooks::applyTypedFilters('array', 'admin.navigation.items', $this->navigationItems);
        $this->navigationItems = array_values(array_filter($items, fn (mixed $item) => $item instanceof NavigationItem));
    }

    public function get(): array
    {
        $groups = parent::get();
        $filtered = Hooks::applyTypedFilters('array', 'admin.navigation.groups', $groups);

        return array_filter($filtered, fn (mixed $group) => $group instanceof NavigationGroup);
    }
}
