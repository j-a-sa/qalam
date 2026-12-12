<?php

declare(strict_types=1);

namespace App\Core\Tools\Tools;

use App\Core\Cache\PageCache;
use App\Core\Tools\Tool;
use App\Models\ToolRun;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Throwable;

/**
 * Clears the application, view, route or config cache (or all of them) in one step.
 *
 * Production sites may run with cached config/routes and with `filament:optimize` / `icons:cache`.
 * Whatever was cached before is cached again afterwards, so clearing never leaves a production site
 * slower than it was (and never caches something the site did not cache before).
 */
class ClearCaches extends Tool
{
    public const TARGETS = ['application', 'view', 'route', 'config', 'all'];

    public function key(): string
    {
        return 'clear_cache';
    }

    public function validate(array $params): array
    {
        $target = (string) ($params['target'] ?? 'all');

        if (! in_array($target, self::TARGETS, true)) {
            throw new InvalidArgumentException(__('tools.errors.invalid_target'));
        }

        return ['target' => $target];
    }

    public function prepare(ToolRun $run): void
    {
        $run->total = 1;
    }

    public function step(ToolRun $run): bool
    {
        $target = $run->params['target'] ?? 'all';
        $all = $target === 'all';
        Hooks::doAction('cache.store.clearing', $target);
        $cleared = [];
        $recached = [];
        $warnings = [];
        $affected = 0;

        $had = [
            'config' => app()->configurationIsCached(),
            'route' => app()->routesAreCached(),
            'filament' => is_dir(app()->bootstrapPath('cache/filament')),
            'icons' => is_file(app()->bootstrapPath('cache/blade-icons.php')),
        ];

        $exec = function (string $command) use (&$warnings): bool {
            try {
                $this->call($command);

                return true;
            } catch (Throwable $e) {
                report($e);
                $warnings[] = $command;

                return false;
            }
        };

        if ($all || $target === 'application') {
            if ($exec('cache:clear')) {
                $cleared[] = 'application';
                $affected++;
            }

            app(\App\Core\Cache\ObjectCache::class)->flush();
            app(PageCache::class)->flush();
        }

        if ($all || $target === 'view') {
            $views = $this->compiledViews();

            if ($exec('view:clear')) {
                $cleared[] = 'view';
                $affected += $views;
            }

            File::deleteDirectory(storage_path('framework/twig'));
        }

        if ($all || $target === 'route') {
            if ($exec('route:clear')) {
                $cleared[] = 'route';
                $affected++;
            }
        }

        if ($all || $target === 'config') {
            if ($exec('config:clear')) {
                $cleared[] = 'config';
                $affected++;
            }
        }

        // "All" also refreshes Filament's component cache (which includes the icons) or the icon cache, when the site uses them.
        if ($all && $had['filament'] && $exec('filament:optimize-clear')) {
            $cleared[] = 'filament';
        } elseif ($all && $had['icons'] && $exec('icons:clear')) {
            $cleared[] = 'icons';
        }

        // Cache again what production had cached, so the site stays as fast as before.
        foreach (['config' => 'config:cache', 'route' => 'route:cache', 'filament' => 'filament:optimize', 'icons' => 'icons:cache'] as $what => $command) {
            if ($had[$what] && in_array($what, $cleared, true) && $exec($command)) {
                $recached[] = $what;
            }
        }

        $run->progress = 1;
        $run->affected = $affected;
        $run->result = array_filter(['cleared' => $cleared, 'recached' => $recached, 'warnings' => $warnings]);
        Hooks::doAction('cache.store.cleared', $target, $cleared);

        return true;
    }

    /** Runs an Artisan command; separate so tests can observe it. */
    protected function call(string $command): void
    {
        Artisan::call($command);
    }

    private function compiledViews(): int
    {
        $path = (string) config('view.compiled');

        try {
            return is_dir($path) ? count(File::glob($path.'/*.php')) : 0;
        } catch (Throwable) {
            return 0;
        }
    }
}
