<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Settings\Settings;
use App\Kits\DemoKitSwitch;
use App\Kits\SiteKits;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class ReadyMadeSites extends Page
{
    protected static ?string $slug = 'appearance/ready-made-sites';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    protected static ?int $navigationSort = 3;

    protected string $view = 'admin.ready-made-sites';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('kits.title');
    }

    public function getTitle(): string
    {
        return __('kits.title');
    }

    /** A showcase of the public demo only: a visitor switches the demo between site types. Real sites do not get this page. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) config('qalam.demo.enabled') && $user !== null && $user->can('plugins.manage') && $user->can('themes.manage');
    }

    public function apply(string $slug, SiteKits $kits, DemoKitSwitch $switch): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $kits->find($slug)) {
            return;
        }

        if ($switch->request($slug)) {
            Notification::make()->title(__('kits.demo_requested'))->success()->send();
        } else {
            Notification::make()->title(__('kits.demo_wait', ['minutes' => (int) ceil($switch->wait() / 60)]))->warning()->send();
        }
    }

    protected function getViewData(): array
    {
        $locale = app()->getLocale();
        $plugins = app(PluginManager::class);
        $themes = app(ThemeManager::class);
        $current = app(Settings::class)->get('kits.current');
        $demo = (bool) config('qalam.demo.enabled');
        $switch = app(DemoKitSwitch::class)->state();

        $kits = [];

        foreach (app(SiteKits::class)->all() as $slug => $kit) {
            $kits[] = [
                'slug' => $slug,
                'name' => $kit['name'][$locale] ?? $kit['name']['ar'] ?? $slug,
                'description' => $kit['description'][$locale] ?? $kit['description']['ar'] ?? '',
                'theme' => $themes->find($kit['theme'])?->name() ?? $kit['theme'],
                'current' => $current === $slug,
                'pending' => $demo && $switch['request'] === $slug,
                'plugins' => array_map(function (string $p) use ($plugins, $locale) {
                    $manifest = $plugins->manifest($p);

                    return [
                        'name' => $manifest?->name($locale) ?? $p,
                        'installed' => $manifest !== null,
                    ];
                }, $kit['plugins']),
            ];
        }

        return ['kits' => $kits, 'demo' => $demo];
    }
}
