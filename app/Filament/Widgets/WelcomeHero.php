<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\HealthCheck;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Support\DashboardMetrics;
use App\Plugins\Hooks;
use App\Support\SiteHealth;
use Filament\Widgets\Widget;
use Throwable;

/** Greeting with today's date, what needs a reply, and the most common "new" actions. */
class WelcomeHero extends Widget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'admin.widgets.welcome-hero';

    protected static bool $isLazy = false;

    public function date(): string
    {
        return now()->locale(app()->getLocale())->translatedFormat('l، j F Y');
    }

    /** @return list<array{count: int, text: string, tone: string, url: ?string}> */
    public function attention(): array
    {
        return DashboardMetrics::attention();
    }

    /** @return list<array{label: string, url: string}> */
    public function health(): array
    {
        try {
            return array_map(fn (array $w) => ['label' => $w['label'], 'url' => HealthCheck::getUrl()], app(SiteHealth::class)->warnings());
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return list<array{label: string, icon: string, url: string, primary: bool}> */
    public function actions(): array
    {
        $actions = [];

        if (PageResource::canCreate()) {
            $actions[] = ['label' => __('dashboard.hero.page'), 'icon' => 'heroicon-o-document-plus', 'url' => PageResource::getUrl('create'), 'primary' => false, 'sort' => 20];
        }

        try {
            foreach ((array) Hooks::applyFilters('dashboard.actions', []) as $action) {
                if (is_array($action) && is_string($action['label'] ?? null) && is_string($action['url'] ?? null)) {
                    $actions[] = ['label' => $action['label'], 'icon' => is_string($action['icon'] ?? null) ? $action['icon'] : 'heroicon-o-plus', 'url' => $action['url'], 'primary' => false, 'sort' => (int) ($action['sort'] ?? 50)];
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        if (PostResource::canCreate()) {
            $actions[] = ['label' => __('dashboard.links.new_post'), 'icon' => 'heroicon-o-plus', 'url' => PostResource::getUrl('create'), 'primary' => true, 'sort' => 100];
        }

        usort($actions, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return $actions;
    }
}
