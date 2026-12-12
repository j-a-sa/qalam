<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Http\Middleware\CheckMaintenanceMode;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Throwable;

final class PluginRegistrar
{
    /** Plugins whose views, routes and scheduled tasks are registered in this process (activate() then boot must not add them twice). */
    private array $resourced = [];

    private int $batching = 0;

    private bool $stale = false;

    public function __construct(
        private readonly SafeMode $safeMode,
        private readonly HookRegistry $hooks,
    ) {}

    public function resources(Plugin $plugin): void
    {
        $slug = $plugin->slug();

        if (isset($this->resourced[$slug])) {
            return;
        }

        $this->resourced[$slug] = true;

        if (is_dir($plugin->path('resources/views'))) {
            View::addNamespace($slug, $plugin->path('resources/views'));
        }

        if (is_dir($plugin->path('lang'))) {
            app('translator')->addNamespace($slug, $plugin->path('lang'));
        }

        if (is_dir($plugin->path('database/migrations'))) {
            app('migrator')->path($plugin->path('database/migrations'));
            PluginPermissions::check($slug, 'db', 'database/migrations');
        }

        if (is_file($plugin->path('routes.php'))) {
            // Maintenance and coming-soon mode cover plugin pages too (llms.txt, portfolio, company
            // profile, downloads, chat...), not only routes that opt into the 'frontend' group. It is
            // listed separately so it stays even when a route drops 'web' (stateless JSON endpoints).
            Route::middleware(['web', CheckMaintenanceMode::class])->group($plugin->path('routes.php'));
            $this->refreshRoutes();
        }

        if (is_file($plugin->path('api.php'))) {
            PluginPermissions::check($slug, 'api-routes', 'api.php');
            Route::prefix('api/v1/plugins/'.$slug)->middleware('api')->name('api.plugins.'.$slug.'.')->group($plugin->path('api.php'));
            $this->refreshRoutes();
        }

        $register = function (Schedule $schedule) use ($slug, $plugin) {
            $before = count($schedule->events());
            $this->safeMode->run($slug, fn () => $this->hooks->withOwner($slug, fn () => $plugin->schedule($schedule)));

            if (count($schedule->events()) > $before) {
                PluginPermissions::check($slug, 'cron');
            }
        };

        app()->afterResolving(Schedule::class, $register);

        if (app()->resolved(Schedule::class)) {
            $register(app(Schedule::class));
        }
    }

    public function panelItems(Plugin $plugin): void
    {
        try {
            $panel = Filament::getPanel('admin');
            $pages = array_values(array_diff($plugin->adminPages(), $panel->getPages()));
            $resources = array_values(array_diff($plugin->adminResources(), $panel->getResources()));

            if ($pages === [] && $resources === []) {
                return;
            }

            PluginPermissions::check($plugin->slug(), 'admin-pages');

            $panel->pages($pages)->resources($resources);

            foreach ($panel->getDomains() ?: [null] as $domain) {
                Route::domain($domain)
                    ->middleware($panel->getMiddleware())
                    ->name('filament.'.$panel->getId().'.')
                    ->prefix($panel->getPath())
                    ->group(function () use ($panel, $pages, $resources) {
                        Route::middleware($panel->getAuthMiddleware())->group(function () use ($panel, $pages, $resources) {
                            foreach ($pages as $page) {
                                $page::registerRoutes($panel);
                            }

                            foreach ($resources as $resource) {
                                $resource::registerRoutes($panel);
                            }
                        });
                    });
            }

            $this->refreshRoutes();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function batch(callable $callback): void
    {
        $this->batching++;

        try {
            $callback();
        } finally {
            $this->batching--;

            if ($this->batching === 0 && $this->stale) {
                $this->stale = false;
                $this->refreshRoutes();
            }
        }
    }

    private function refreshRoutes(): void
    {
        if ($this->batching > 0) {
            $this->stale = true;

            return;
        }

        $routes = app('router')->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();
    }
}
