<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Plugins\Hooks;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class Dashboard extends BaseDashboard
{
    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 5];
    }

    public function getWidgets(): array
    {
        $widgets = Hooks::applyTypedFilters('array', 'admin.dashboard.widgets', parent::getWidgets());

        return array_values(array_filter($widgets, fn (mixed $widget) => $widget instanceof WidgetConfiguration
            || (is_string($widget) && is_subclass_of($widget, Widget::class))));
    }
}
