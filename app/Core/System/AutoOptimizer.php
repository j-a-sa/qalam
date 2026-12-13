<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Plugins\Hooks;
use App\Updater\Updater;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * Caches configuration, routes, views and events after a Qalam update or a plugin change, then resets
 * OPcache, so production sites run from compiled caches without anyone running Artisan. Each step is
 * undone by its own clear command if it fails, and a final check boots a fresh process from the new
 * caches: if that fails too, every cache made here is cleared again, leaving the site as it was.
 * Runs only in production and never under PHP's built-in development server (QALAM_AUTO_OPTIMIZE=false
 * turns it off).
 */
final class AutoOptimizer
{
    public const STEPS = [
        'config' => ['config:cache', 'config:clear'],
        'route' => ['route:cache', 'route:clear'],
        'view' => ['view:cache', 'view:clear'],
        'event' => ['event:cache', 'event:clear'],
    ];

    private static bool $scheduled = false;

    public static function enabled(): bool
    {
        return (bool) config('qalam.auto_optimize') && app()->isProduction() && ! app()->runningUnitTests() && PHP_SAPI !== 'cli-server';
    }

    /** Gives the run after a web response its own time and keeps it going if the visitor leaves, so it is never cut off before its checks and rollback. */
    public static function allowTime(int $seconds = 300): void
    {
        ignore_user_abort(true);

        $limit = (int) ini_get('max_execution_time');

        if ($limit > 0 && $limit < $seconds && function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }

    /** Runs once after the current response (or at the end of the command), however many changes asked for it. */
    public static function afterResponse(): void
    {
        if (self::$scheduled || ! self::enabled()) {
            return;
        }

        self::$scheduled = true;
        app()->terminating(function () {
            self::$scheduled = false;
            self::allowTime();
            self::run();
        });
    }

    /**
     * @param  Closure(string): void|null  $exec  runs one Artisan command (tests pass their own)
     * @param  Closure(): bool|null  $verify  boots a fresh process from the new caches
     * @return array{cached: list<string>, failed: array<string, string>, rolled_back: bool, opcache: bool}
     */
    public static function run(?Closure $exec = null, ?Closure $verify = null): array
    {
        $exec ??= fn (string $command) => self::artisan($command);
        $verify ??= fn () => self::verify();
        $steps = (array) Hooks::applyTypedFilters('array', 'system.optimize.steps', self::STEPS);
        $cached = [];
        $failed = [];

        foreach ($steps as $name => $commands) {
            if (! is_string($name) || ! is_array($commands) || count($commands) !== 2) {
                continue;
            }

            [$cache, $clear] = array_values($commands);

            try {
                $exec((string) $cache);
                $cached[] = $name;
            } catch (Throwable $e) {
                $failed[$name] = mb_substr($e->getMessage(), 0, 300);
                self::quietly($exec, (string) $clear);
            }
        }

        $rolledBack = false;

        if ($cached !== [] && ! self::quietlyTrue($verify)) {
            foreach (array_reverse($cached) as $name) {
                self::quietly($exec, (string) array_values($steps[$name])[1]);
            }

            $failed['verify'] = 'The site did not start from the new caches; they were cleared.';
            $cached = [];
            $rolledBack = true;
        }

        Updater::resetOpcache();
        $result = ['cached' => $cached, 'failed' => $failed, 'rolled_back' => $rolledBack, 'opcache' => function_exists('opcache_reset')];

        if ($failed !== []) {
            report(new \RuntimeException('Auto-optimize: '.json_encode($failed, JSON_UNESCAPED_UNICODE)));
        }

        Hooks::doAction('system.optimized', $result);

        return $result;
    }

    /** Boots Qalam in a new PHP process from the caches just written; without a PHP CLI, checks the config cache loads. */
    public static function verify(): bool
    {
        $php = (new PhpExecutableFinder)->find(false);

        if ($php && ! str_contains(basename($php), 'fpm') && is_file(base_path('artisan'))) {
            return Process::path(base_path())->timeout(60)->run([$php, 'artisan', 'route:list', '--path=__qalam_optimize_check', '--json'])->successful();
        }

        $config = app()->getCachedConfigPath();

        return ! is_file($config) || is_array(@include $config);
    }

    private static function artisan(string $command): void
    {
        if (Artisan::call($command) !== 0) {
            throw new \RuntimeException(trim(Artisan::output()) ?: $command.' failed');
        }
    }

    private static function quietly(Closure $exec, string $command): void
    {
        try {
            $exec($command);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function quietlyTrue(Closure $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
