<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Pages\HealthCheck;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Filament\Pages\Updates;
use App\Marketplace\MarketCatalog;
use App\Plugins\PluginManager;
use App\Support\SiteHealth;
use App\Updater\UpdateService;
use Throwable;

/** What the topbar bell lists: things an administrator should look at, in order of urgency. */
class AdminAttention
{
    /** @return list<array{text: string, url: ?string, tone: string}> */
    public static function items(): array
    {
        $user = auth()->user();

        if (! $user) {
            return [];
        }

        $items = [];

        try {
            if ($user->can('plugins.manage') || $user->can('themes.manage')) {
                foreach (app(MarketCatalog::class)->advisoriesInstalled() as $advisory) {
                    if ($advisory['severity'] !== 'low') {
                        $items[] = ['text' => __('admin.attention.advisory', ['title' => $advisory['title']]), 'url' => ManagePlugins::getUrl(), 'tone' => 'danger'];
                    }
                }
            }

            $failed = $user->can('plugins.manage') ? count(app(PluginManager::class)->failed()) : 0;

            if ($failed > 0) {
                $items[] = ['text' => trans_choice('admin.attention.failed_plugins', $failed, ['count' => $failed]), 'url' => ManagePlugins::getUrl(), 'tone' => 'danger'];
            }

            if ($user->can('updates.manage') && ($available = app(UpdateService::class)->available())) {
                $security = ($available['security'] ?? false) === true;
                $items[] = ['text' => __($security ? 'admin.attention.update_security' : 'admin.attention.update', ['version' => (string) ($available['version'] ?? '')]), 'url' => Updates::getUrl(), 'tone' => $security ? 'danger' : 'tint'];
            }

            foreach (app(SiteHealth::class)->warnings($user) as $warning) {
                $items[] = ['text' => $warning['label'].': '.$warning['detail'], 'url' => HealthCheck::getUrl(), 'tone' => 'warning'];
            }
        } catch (Throwable $e) {
            report($e);
        }

        foreach (DashboardMetrics::attention() as $attention) {
            $items[] = ['text' => $attention['text'], 'url' => $attention['url'], 'tone' => $attention['tone']];
        }

        return $items;
    }
}
