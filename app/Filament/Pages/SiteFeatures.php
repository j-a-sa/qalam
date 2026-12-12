<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;
use UnitEnum;

/** The features built into Qalam (core modules): on/off and a way into each one, instead of the plugins page. */
class SiteFeatures extends Page
{
    public const ICONS = [
        'qalam-security' => 'heroicon-o-shield-check',
        'qalam-cache' => 'heroicon-o-bolt',
        'qalam-smtp' => 'heroicon-o-envelope',
        'qalam-seo' => 'heroicon-o-magnifying-glass',
        'qalam-cookie-consent' => 'heroicon-o-finger-print',
        'qalam-image-optimizer' => 'heroicon-o-photo',
        'qalam-backup' => 'heroicon-o-archive-box',
        'qalam-social-share' => 'heroicon-o-share',
    ];

    protected static ?string $slug = 'site-features';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 1;

    protected string $view = 'admin.site-features';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.site');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.features.title');
    }

    public function getTitle(): string
    {
        return __('admin.features.title');
    }

    public function getSubheading(): ?string
    {
        return __('admin.features.lead');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('plugins.manage') ?? false;
    }

    public function toggle(string $slug, PluginManager $plugins): void
    {
        abort_unless(static::canAccess() && PluginManager::isCoreModule($slug) && $plugins->manifest($slug), 403);
        abort_if(\App\Demo\DemoGuard::protectsPlugin(auth()->user(), $slug), 403);

        if ($plugins->isActive($slug)) {
            $plugins->deactivate($slug);
            Notification::make()->title(__('admin.features.turned_off', ['name' => $plugins->manifest($slug)->name()]))->success()->send();
        } else {
            $errors = $plugins->activate($slug);

            $errors === []
                ? Notification::make()->title(__('admin.features.turned_on', ['name' => $plugins->manifest($slug)->name()]))->success()->send()
                : Notification::make()->title(__('admin.features.failed'))->body(implode(' ', $errors))->danger()->send();
        }

        $this->redirect(static::getUrl(), navigate: false);
    }

    public function getViewData(): array
    {
        $plugins = app(PluginManager::class);
        $records = $plugins->records();
        $paused = app(SafeMode::class)->enabled();
        $features = [];

        foreach ((array) config('qalam.core_modules') as $slug) {
            $manifest = $plugins->manifest($slug);

            if (! $manifest) {
                continue;
            }

            $status = $records[$slug]->status ?? PluginRecord::INSTALLED;
            $features[] = [
                'slug' => $slug,
                'name' => $manifest->name(),
                'description' => $manifest->description(),
                'icon' => self::ICONS[$slug] ?? 'heroicon-o-cube',
                'active' => $status === PluginRecord::ACTIVE,
                'failed' => $status === PluginRecord::FAILED,
                'paused' => $paused && $status === PluginRecord::ACTIVE,
                'manageUrl' => $status === PluginRecord::ACTIVE && ! $paused ? self::manageUrl($plugins, $slug) : null,
                'settingsUrl' => $status === PluginRecord::ACTIVE && ! $paused ? $plugins->settingsUrl($manifest) : null,
            ];
        }

        return ['features' => $features, 'safeMode' => $paused];
    }

    private static function manageUrl(PluginManager $plugins, string $slug): ?string
    {
        try {
            $plugin = $plugins->instance($slug);

            foreach ($plugin?->adminPages() ?? [] as $page) {
                if ($page::canAccess()) {
                    return $page::getUrl();
                }
            }

            foreach ($plugin?->adminResources() ?? [] as $resource) {
                if ($resource::canViewAny()) {
                    return $resource::getUrl('index');
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
