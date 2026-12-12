<?php

declare(strict_types=1);

namespace App\Filament\Resources\Concerns;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\Layout\Component as LayoutComponent;
use Filament\Tables\Filters\BaseFilter;

/** Keeps only the Filament components of a list a plugin filtered, so a wrong entry can't break an admin screen. */
final class HookedComponents
{
    public static function schema(mixed $components): array
    {
        return self::only($components, [Component::class, Action::class, ActionGroup::class]);
    }

    public static function columns(mixed $columns): array
    {
        return self::only($columns, [Column::class, ColumnGroup::class, LayoutComponent::class]);
    }

    public static function filters(mixed $filters): array
    {
        return self::only($filters, [BaseFilter::class]);
    }

    public static function actions(mixed $actions): array
    {
        return self::only($actions, [Action::class, ActionGroup::class]);
    }

    private static function only(mixed $items, array $classes): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, function (mixed $item) use ($classes): bool {
            foreach ($classes as $class) {
                if ($item instanceof $class) {
                    return true;
                }
            }

            return false;
        }));
    }
}
