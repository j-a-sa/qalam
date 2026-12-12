<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\Marketplace;
use App\Filament\Pages\SiteSettings;
use App\Filament\Pages\ThemeCustomizer;
use App\Filament\Resources\Media\MediaResource;
use Filament\Widgets\Widget;

/** Shortcuts to the places the signed-in user may go, as a two-by-two grid. */
class QuickLinks extends Widget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 2];

    protected string $view = 'admin.widgets.quick-links';

    protected static bool $isLazy = false;

    /** @return list<array{label: string, icon: string, url: string, external?: bool}> */
    public function links(): array
    {
        $links = [];

        if (MediaResource::canViewAny()) {
            $links[] = ['label' => __('dashboard.tiles.media'), 'icon' => 'heroicon-o-photo', 'url' => MediaResource::getUrl('index')];
        }

        if (ThemeCustomizer::canAccess()) {
            $links[] = ['label' => __('dashboard.tiles.theme'), 'icon' => 'heroicon-o-paint-brush', 'url' => ThemeCustomizer::getUrl()];
        }

        if (Marketplace::canAccess()) {
            $links[] = ['label' => __('dashboard.tiles.market'), 'icon' => 'heroicon-o-puzzle-piece', 'url' => Marketplace::getUrl()];
        }

        if (SiteSettings::canAccess()) {
            $links[] = ['label' => __('dashboard.tiles.settings'), 'icon' => 'heroicon-o-cog-6-tooth', 'url' => SiteSettings::getUrl()];
        }

        if (count($links) < 4) {
            $links[] = ['label' => __('dashboard.links.view_site'), 'icon' => 'heroicon-o-arrow-top-right-on-square', 'url' => url('/'), 'external' => true];
        }

        return $links;
    }
}
