<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Posts\PostResource;
use App\Filament\Support\DashboardMetrics;
use Filament\Widgets\Widget;

/** Four headline numbers with their trend over the last six months. */
class StatsOverview extends Widget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'admin.widgets.stats-overview';

    public static function canView(): bool
    {
        return PostResource::canViewAny();
    }

    /** @return list<array> */
    public function cards(): array
    {
        return DashboardMetrics::cards();
    }

    public static function sparkline(array $series): ?string
    {
        if (count($series) < 2) {
            return null;
        }

        $max = max(max($series), 1);
        $step = 84 / (count($series) - 1);
        $points = [];

        foreach (array_values($series) as $i => $value) {
            $points[] = round($i * $step, 1).','.round(28 - ($value / $max) * 26, 1);
        }

        return implode(' ', $points);
    }
}
