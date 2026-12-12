<?php

declare(strict_types=1);

namespace App\Core\System;

use App\Installer\RequirementsChecker;
use App\Plugins\PluginManager;
use App\Themes\ThemeManager;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Collects what support needs to know about an installation. Read-only and cheap; never includes
 * secrets (no keys, passwords, tokens or database credentials).
 */
class SystemInfo
{
    /** Optional extensions worth reporting (not required by the installer). */
    public const OPTIONAL_EXTENSIONS = ['imagick', 'gd', 'exif', 'bcmath', 'sodium', 'Zend OPcache', 'redis', 'apcu'];

    /** Stop counting uploads after this many files, so the page stays fast on big sites. */
    public const UPLOADS_FILE_LIMIT = 20000;

    public function __construct(
        private readonly RequirementsChecker $requirements,
        private readonly PluginManager $plugins,
        private readonly ThemeManager $themes,
    ) {}

    public function collect(): array
    {
        $checks = collect($this->guard(fn () => $this->requirements->check(), []));

        return [
            'qalam' => (string) config('qalam.version'),
            'php' => PHP_VERSION,
            'php_ok' => (bool) ($checks->firstWhere('group', 'php')['ok'] ?? true),
            'php_required' => (string) config('qalam.requirements.php'),
            'sapi' => PHP_SAPI,
            'os' => PHP_OS_FAMILY,
            'memory_limit' => (string) ini_get('memory_limit'),
            'max_execution_time' => (string) ini_get('max_execution_time'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'database' => $this->guard(fn () => DB::connection()->getDriverName().' '.DB::connection()->getServerVersion(), DB::connection()->getDriverName()),
            'extensions' => $checks->where('group', 'extensions')->values()->all(),
            'optional' => collect(self::OPTIONAL_EXTENSIONS)->map(fn (string $ext) => ['label' => $ext, 'ok' => extension_loaded($ext)])->all(),
            'writable' => $checks->where('group', 'writable')->values()->all(),
            'proc_open' => ServerCapabilities::procOpenAvailable(),
            'mailer' => $this->guard(fn () => (string) (app(\App\Core\Settings\Settings::class)->get('mail.mailer') ?? ''), ''),
            'theme' => $this->guard(function () {
                $theme = $this->themes->active();

                return ['slug' => $theme->slug, 'name' => $theme->name(), 'version' => $theme->version()];
            }, null),
            'plugins' => $this->pluginList(),
            'scheduler' => [
                'last' => SchedulerHeartbeat::lastRun(),
                'healthy' => SchedulerHeartbeat::healthy(),
            ],
            'queue' => $this->queue(),
            'disk' => $this->disk(),
            'cache_store' => (string) config('cache.default'),
            'debug' => (bool) config('app.debug'),
            'environment' => (string) app()->environment(),
            'locale' => (string) config('app.locale'),
            'url' => (string) config('app.url'),
        ];
    }

    /** Plain text for support tickets. */
    public function report(?array $info = null): string
    {
        $info ??= $this->collect();
        $yes = fn (bool $ok) => $ok ? 'OK' : 'MISSING';
        $lines = [];

        $lines[] = '== Qalam system report ('.now()->toDateTimeString().') ==';
        $lines[] = 'Qalam: '.$info['qalam'];
        $lines[] = 'Site URL: '.$info['url'];
        $lines[] = 'Environment: '.$info['environment'].($info['debug'] ? ' (debug ON)' : '');
        $lines[] = 'PHP: '.$info['php'].' ('.$info['sapi'].', '.$info['os'].') required >= '.$info['php_required'];
        $lines[] = 'memory_limit='.$info['memory_limit'].' max_execution_time='.$info['max_execution_time'].' upload_max_filesize='.$info['upload_max_filesize'];
        $lines[] = 'Database: '.$info['database'];
        $lines[] = 'proc_open: '.($info['proc_open'] ? 'available' : 'DISABLED (the sendmail mailer cannot send; use SMTP)').' / mailer: '.($info['mailer'] ?: '-');
        $lines[] = '';
        $lines[] = '-- Required extensions';

        foreach ($info['extensions'] as $item) {
            $lines[] = '  '.$item['label'].': '.$yes((bool) $item['ok']).(! empty($item['current']) ? ' ('.$item['current'].')' : '');
        }

        $lines[] = '-- Optional extensions';

        foreach ($info['optional'] as $item) {
            $lines[] = '  '.$item['label'].': '.($item['ok'] ? 'yes' : 'no');
        }

        $lines[] = '-- Writable';

        foreach ($info['writable'] as $item) {
            $lines[] = '  '.$item['label'].': '.($item['ok'] ? 'writable' : 'NOT WRITABLE');
        }

        $lines[] = '';
        $lines[] = 'Theme: '.($info['theme'] ? $info['theme']['slug'].' '.$info['theme']['version'] : '-');
        $lines[] = '-- Plugins';

        foreach ($info['plugins'] as $plugin) {
            $lines[] = '  '.$plugin['slug'].' '.$plugin['version'].' ['.$plugin['status'].']';
        }

        $lines[] = '';
        $lines[] = 'Scheduler last run: '.($info['scheduler']['last']?->toDateTimeString() ?? 'never').($info['scheduler']['healthy'] ? '' : ' (NOT RUNNING)');
        $lines[] = 'Queue: '.$info['queue']['driver'].', pending '.($info['queue']['pending'] ?? '-').', failed '.($info['queue']['failed'] ?? '-');
        $lines[] = 'Cache store: '.$info['cache_store'];
        $lines[] = 'Disk: free '.$this->bytes($info['disk']['free']).' of '.$this->bytes($info['disk']['total'])
            .', uploads '.$this->bytes($info['disk']['uploads']).($info['disk']['uploads_capped'] ? '+' : '');

        return implode("\n", $lines)."\n";
    }

    public function bytes(int|float|null $bytes): string
    {
        if ($bytes === null) {
            return '-';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return round($bytes, $i === 0 ? 0 : 1).' '.$units[$i];
    }

    private function pluginList(): array
    {
        return $this->guard(function () {
            $list = [];

            foreach ($this->plugins->manifests() as $slug => $manifest) {
                $list[] = ['slug' => $slug, 'name' => $manifest->name(), 'version' => $manifest->version(), 'status' => $this->plugins->status($slug)];
            }

            usort($list, fn ($a, $b) => strcmp($a['slug'], $b['slug']));

            return $list;
        }, []);
    }

    private function queue(): array
    {
        $driver = (string) config('queue.default');
        $connection = (array) config('queue.connections.'.$driver, []);
        $pending = null;
        $failed = null;

        if (($connection['driver'] ?? $driver) === 'database') {
            $table = (string) ($connection['table'] ?? 'jobs');
            $pending = $this->guard(fn () => Schema::hasTable($table) ? DB::table($table)->count() : null, null);
        }

        $failedTable = (string) config('queue.failed.table', 'failed_jobs');
        $failed = $this->guard(fn () => Schema::hasTable($failedTable) ? DB::table($failedTable)->count() : null, null);

        return ['driver' => $driver, 'pending' => $pending, 'failed' => $failed];
    }

    private function disk(): array
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(base_path()) : false;
        $total = function_exists('disk_total_space') ? @disk_total_space(base_path()) : false;
        [$uploads, $capped] = Cache::remember('qalam.system.uploads_size', now()->addMinutes(10), fn () => $this->directorySize(public_path('uploads')));

        return [
            'free' => $free === false ? null : (float) $free,
            'total' => $total === false ? null : (float) $total,
            'uploads' => $uploads,
            'uploads_capped' => $capped,
        ];
    }

    /** @return array{0: int, 1: bool} size in bytes, and whether counting stopped at the file limit */
    private function directorySize(string $path): array
    {
        if (! is_dir($path)) {
            return [0, false];
        }

        $size = 0;
        $files = 0;

        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();

                    if (++$files >= self::UPLOADS_FILE_LIMIT) {
                        return [$size, true];
                    }
                }
            }
        } catch (Throwable) {
        }

        return [$size, false];
    }

    private function guard(callable $callback, mixed $default): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            report($e);

            return $default;
        }
    }
}
