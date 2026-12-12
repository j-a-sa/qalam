<?php

declare(strict_types=1);

namespace App\Plugins;

use Illuminate\Support\ServiceProvider;

class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SafeMode::class);
        $this->app->singleton(HookProfiler::class);
        $this->app->singleton(HookRegistry::class, fn ($app) => new HookRegistry($app->make(SafeMode::class), $app->make(HookProfiler::class)));
        $this->app->singleton(PluginManager::class);
        $this->app->singleton(PackageInstaller::class);
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole() && HookProfiler::wanted()) {
            $this->app->make(HookProfiler::class)->enable();
        }

        $plugins = $this->app->make(PluginManager::class);
        $plugins->bootActive();

        Hooks::doAction('qalam.booted');
    }
}
