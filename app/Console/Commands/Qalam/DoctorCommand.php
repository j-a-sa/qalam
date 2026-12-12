<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Media\UploadsFolder;
use App\Core\Security\FileIntegrity;
use App\Core\System\Container;
use App\Installer\RequirementsChecker;
use App\Plugins\PluginError;
use App\Plugins\PluginManager;
use App\Plugins\PluginRecord;
use App\Plugins\SafeMode;
use App\Search\Reindexer;
use App\Search\SearchEngines;
use App\Support\SiteHealth;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class DoctorCommand extends QalamCommand
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const DANGER = 'danger';

    protected $signature = 'qalam:doctor';

    protected $description = 'Check the server, settings, scheduler, queue, cache, updates and plugins, with advice';

    private array $checks = [];

    protected function perform(): int
    {
        $this->checks = [];
        $this->requirements();
        $database = $this->database();

        if ($database) {
            $this->health();
        }

        $this->appKey();
        $this->cache();

        if ($database) {
            $this->queue();
            $this->migrations();
            $this->search();
            $this->plugins();
        }

        $this->uploads();
        $this->integrity();
        $this->container();

        $problems = count(array_filter($this->checks, fn (array $c) => $c['status'] === self::DANGER));
        $warnings = count(array_filter($this->checks, fn (array $c) => $c['status'] === self::WARNING));
        $data = ['checks' => $this->checks, 'problems' => $problems, 'warnings' => $warnings, 'docker' => Container::detected()];

        if ($this->json()) {
            $this->writeJson(['ok' => $problems === 0, 'data' => $data]);

            return $problems === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->table(
            [$this->t('columns.status'), $this->t('columns.check'), $this->t('columns.detail')],
            array_map(fn (array $c) => [
                match ($c['status']) {
                    self::OK => '<fg=green>✔</>', self::WARNING => '<fg=yellow>!</>', default => '<fg=red>✘</>'
                },
                $c['label'],
                $c['detail'].($c['hint'] ? "\n<fg=gray>".$c['hint'].'</>' : ''),
            ], $this->checks),
        );

        if ($problems > 0) {
            return $this->failure($this->t('doctor.problems', ['problems' => $problems, 'warnings' => $warnings]), $data);
        }

        return $this->success($warnings > 0 ? $this->t('doctor.warnings', ['warnings' => $warnings]) : $this->t('doctor.healthy'), $data);
    }

    private function add(string $key, string $status, string $detail, ?string $hint = null, ?string $label = null): void
    {
        $this->checks[] = ['key' => $key, 'status' => $status, 'label' => $label ?? $this->t('doctor.checks.'.Str::before($key, ':')), 'detail' => $detail, 'hint' => $hint];
    }

    private function requirements(): void
    {
        $failed = array_filter(app(RequirementsChecker::class)->check(), fn (array $item) => ! ($item['ok'] ?? true));

        if ($failed === []) {
            $this->add('requirements', self::OK, $this->t('doctor.requirements.ok', ['php' => PHP_VERSION]));

            return;
        }

        $this->add('requirements', self::DANGER, $this->t('doctor.requirements.missing', ['items' => implode(', ', array_map(fn (array $i) => (string) $i['label'], $failed))]), $this->t('doctor.requirements.hint'));
    }

    private function database(): bool
    {
        $connection = (string) config('database.default');

        try {
            DB::connection()->select('select 1');
        } catch (Throwable $e) {
            $this->add('database', self::DANGER, $this->t('doctor.database.down', ['connection' => $connection, 'error' => Str::limit($e->getMessage(), 200)]), $this->t('doctor.hints.database'));

            return false;
        }

        $this->add('database', self::OK, $this->t('doctor.database.ok', ['connection' => $connection]));

        return true;
    }

    private function health(): void
    {
        $hints = [
            'scheduler' => Container::detected() ? $this->t('doctor.hints.scheduler_docker') : $this->t('doctor.hints.scheduler'),
            'https' => $this->t('doctor.hints.https'),
            'debug' => $this->t('doctor.hints.debug'),
            'storage' => $this->t('doctor.hints.storage'),
            'mail' => $this->t('doctor.hints.mail'),
        ];

        foreach (app(SiteHealth::class)->checks(null, ['version', 'scheduler', 'mail', 'backup', 'https', 'debug', 'storage', 'php']) as $check) {
            $status = match ($check['status']) {
                SiteHealth::OK => self::OK, SiteHealth::WARNING => self::WARNING, default => self::DANGER
            };
            $this->add($check['key'], $status, strip_tags((string) $check['detail']), $status === self::OK ? null : ($hints[$check['key']] ?? null), (string) $check['label']);
        }
    }

    private function appKey(): void
    {
        filled(config('app.key'))
            ? $this->add('app_key', self::OK, $this->t('doctor.app_key.ok'))
            : $this->add('app_key', self::DANGER, $this->t('doctor.app_key.missing'), 'php artisan key:generate');
    }

    private function cache(): void
    {
        $key = 'qalam.doctor.'.Str::random(8);

        try {
            Cache::put($key, 'ok', 30);
            $works = Cache::get($key) === 'ok';
            Cache::forget($key);
        } catch (Throwable) {
            $works = false;
        }

        $works
            ? $this->add('cache', self::OK, $this->t('doctor.cache.ok', ['store' => config('cache.default')]))
            : $this->add('cache', self::DANGER, $this->t('doctor.cache.broken', ['store' => config('cache.default')]), $this->t('doctor.hints.cache'));

        $objects = app(\App\Core\Cache\ObjectCache::class);
        $objects->healthy()
            ? $this->add('object_cache', self::OK, $this->t('doctor.object_cache.ok', ['driver' => \App\Core\Cache\ObjectCache::driver()]))
            : $this->add('object_cache', self::WARNING, $this->t('doctor.object_cache.broken', ['driver' => \App\Core\Cache\ObjectCache::driver()]), 'QALAM_OBJECT_CACHE=file');

        if (filled(ini_get('opcache.preload'))) {
            $this->add('opcache_preload', self::WARNING, $this->t('doctor.object_cache.preload'), $this->t('doctor.hints.preload'));
        }
    }

    private function queue(): void
    {
        $driver = (string) config('queue.default');
        $table = (string) config('queue.connections.'.$driver.'.table', 'jobs');
        $failedTable = (string) config('queue.failed.table', 'failed_jobs');

        try {
            $stuck = $driver === 'database' && Schema::hasTable($table)
                ? DB::table($table)->where('available_at', '<', now()->subMinutes(15)->getTimestamp())->count()
                : 0;
            $failed = Schema::hasTable($failedTable) ? DB::table($failedTable)->count() : 0;
        } catch (Throwable) {
            $this->add('queue', self::WARNING, $this->t('doctor.queue.unknown', ['driver' => $driver]));

            return;
        }

        if ($stuck > 0) {
            $this->add('queue', self::WARNING, $this->t('doctor.queue.stuck', ['count' => $stuck]), $this->t('doctor.hints.scheduler'));
        } elseif ($failed > 0) {
            $this->add('queue', self::WARNING, $this->t('doctor.queue.failed', ['count' => $failed]), 'php artisan queue:retry all');
        } else {
            $this->add('queue', self::OK, $this->t('doctor.queue.ok', ['driver' => $driver]));
        }
    }

    private function migrations(): void
    {
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        $pending = $migrator->repositoryExists() ? count(array_diff($files, $migrator->getRepository()->getRan())) : count($files);

        $pending > 0
            ? $this->add('migrations', self::DANGER, $this->t('doctor.migrations.pending', ['count' => $pending]), 'php artisan migrate --force')
            : $this->add('migrations', self::OK, $this->t('doctor.migrations.ok'));

        if (UpdateService::hasPendingUpdate()) {
            $this->add('update', self::WARNING, $this->t('doctor.update.pending'), 'php artisan qalam:update:apply --finish');
        }
    }

    private function search(): void
    {
        try {
            $engine = SearchEngines::active();
            $state = Reindexer::state();
            $label = SearchEngines::label($engine);

            if ($state !== null) {
                $this->add('search', self::WARNING, $this->t('doctor.search.building', ['engine' => $label, 'done' => $state['done'], 'total' => $state['total']]), 'php artisan qalam:search:reindex');
            } elseif (Reindexer::ready($engine)) {
                $this->add('search', self::OK, $this->t('doctor.search.ready', ['engine' => $label]));
            } else {
                $this->add('search', self::WARNING, $this->t('doctor.search.missing', ['engine' => $label]), 'php artisan qalam:search:reindex');
            }
        } catch (Throwable) {
        }
    }

    private function plugins(): void
    {
        $plugins = app(PluginManager::class);
        $safeMode = app(SafeMode::class);
        $plugins->absorbFailures();
        $found = false;

        if ($safeMode->enabled()) {
            $found = true;
            $this->add('safe_mode', self::WARNING, $this->t('doctor.plugins.safe_mode'), $this->t('doctor.hints.safe_mode'));
        }

        foreach ($plugins->broken() as $folder => $error) {
            $found = true;
            $this->add('plugin:'.$folder, self::DANGER, $this->t('doctor.plugins.broken', ['folder' => $folder, 'error' => (string) $error]), $this->t('doctor.hints.broken'), $this->t('doctor.plugins.label', ['name' => $folder]));
        }

        foreach ($plugins->records() as $slug => $record) {
            if (! $record->last_error || ! in_array($record->status, [PluginRecord::FAILED, PluginRecord::ACTIVE], true)) {
                continue;
            }

            $found = true;
            $detail = PluginError::parse($record->last_error);
            $failed = $record->status === PluginRecord::FAILED;
            $where = $detail['file'] ? ' '.$this->t('doctor.plugins.where', ['file' => $detail['file'], 'line' => $detail['line']]) : '';

            $this->add(
                'plugin:'.$slug,
                $failed ? self::DANGER : self::WARNING,
                $this->t($failed ? 'doctor.plugins.failed' : 'doctor.plugins.degraded', ['error' => $detail['message']]).$where,
                $failed ? $this->t('doctor.hints.failed', ['slug' => $slug]) : $this->t('doctor.hints.degraded'),
                $this->t('doctor.plugins.label', ['name' => $plugins->manifest($slug)?->name() ?? $slug]),
            );
        }

        if (! $found) {
            $this->add('plugins', self::OK, $this->t('doctor.plugins.ok', ['count' => count($plugins->activeSlugs())]));
        }
    }

    private function uploads(): void
    {
        $status = UploadsFolder::status();

        if ($status !== 'ok' && UploadsFolder::protect() && UploadsFolder::status() === 'ok') {
            $this->add('uploads', self::OK, $this->t('doctor.uploads.restored'));

            return;
        }

        $status === 'ok'
            ? $this->add('uploads', self::OK, $this->t('doctor.uploads.ok'))
            : $this->add('uploads', self::DANGER, $this->t('doctor.uploads.'.$status, ['path' => 'public/uploads/.htaccess']), $this->t('doctor.hints.uploads'));
    }

    private function integrity(): void
    {
        $result = FileIntegrity::check(save: false);

        if ($result['status'] === 'no_manifest') {
            $this->add('integrity', self::WARNING, $this->t('doctor.integrity.no_manifest'));
        } elseif ($result['signature'] === 'invalid') {
            $this->add('integrity', self::DANGER, $this->t('doctor.integrity.bad_signature'), 'php artisan qalam:integrity');
        } elseif ($result['counts']['suspicious'] > 0) {
            $this->add('integrity', self::DANGER, $this->t('doctor.integrity.suspicious', ['files' => implode(', ', array_slice($result['suspicious'], 0, 5))]), 'php artisan qalam:integrity');
        } elseif (FileIntegrity::problems($result) > 0) {
            $this->add('integrity', self::WARNING, $this->t('doctor.integrity.problems', $result['counts']), 'php artisan qalam:integrity');
        } else {
            $this->add('integrity', self::OK, $this->t('doctor.integrity.ok', ['version' => (string) $result['version']]));
        }
    }

    private function container(): void
    {
        if (! Container::detected()) {
            return;
        }

        $scheduler = (string) (getenv('QALAM_SCHEDULER') ?: 'on');
        $scheduler === 'on'
            ? $this->add('docker_scheduler', self::OK, $this->t('doctor.docker.scheduler_on'))
            : $this->add('docker_scheduler', self::WARNING, $this->t('doctor.docker.scheduler_off'), $this->t('doctor.hints.scheduler_docker'));

        Container::isMounted(base_path())
            ? $this->add('docker_volume', self::OK, $this->t('doctor.docker.volume_ok', ['path' => base_path()]))
            : $this->add('docker_volume', self::DANGER, $this->t('doctor.docker.volume_missing', ['path' => base_path()]), $this->t('doctor.hints.volume'));

        $https = str_starts_with((string) config('app.url'), 'https://');
        $proxies = (string) config('qalam.trusted_proxies');

        if ($https && $proxies === '') {
            $this->add('docker_proxy', self::WARNING, $this->t('doctor.docker.proxy_missing'), 'QALAM_TRUSTED_PROXIES=*');
        } else {
            $this->add('docker_proxy', self::OK, $https ? $this->t('doctor.docker.proxy_ok', ['proxies' => $proxies]) : $this->t('doctor.docker.proxy_http'));
        }
    }
}
