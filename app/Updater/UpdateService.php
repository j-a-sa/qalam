<?php

declare(strict_types=1);

namespace App\Updater;

use App\Core\Cache\PageCache;
use App\Core\Maintenance\MaintenanceMode;
use App\Core\Settings\Settings;
use App\Marketplace\MarketApi;
use App\Marketplace\MarketClient;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Releases\ReleaseVerifier;
use App\Support\UpdateProgress;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class UpdateService
{
    public const MAX_DOWNLOAD = 200 * 1024 * 1024;

    public function __construct(
        private readonly Settings $settings,
        private readonly ReleaseVerifier $verifier,
        private readonly ?string $root = null,
        private readonly ?string $workDir = null,
    ) {}

    public function check(): array
    {
        $result = $this->latest();
        Hooks::doAction('system.update.checked', $result);

        if (isset($result['version']) && is_string($result['version']) && version_compare($result['version'], (string) config('qalam.version'), '>')) {
            $this->settings->set('updates.available', [
                'version' => $result['version'],
                'changelog' => $result['changelog'] ?? null,
                'min_php' => $result['min_php'] ?? null,
                'security' => ($result['security'] ?? false) === true,
                'checked_at' => now()->toIso8601String(),
            ]);

            return $result;
        }

        $this->settings->set('updates.available', null);
        $this->settings->set('updates.checked_at', now()->toIso8601String());

        return isset($result['error']) ? $result : ['up_to_date' => true];
    }

    private function latest(): array
    {
        $site = MarketClient::siteHash();

        if ($site === null) {
            return ['error' => 'unreachable'];
        }

        try {
            $response = MarketApi::request()->post(MarketApi::url('core/updates'), [
                'site' => $site,
                'version' => (string) config('qalam.version'),
            ]);
        } catch (Throwable) {
            return ['error' => 'unreachable'];
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return ['error' => 'server_unavailable'];
        }

        return $response->json();
    }

    public function available(): ?array
    {
        $available = $this->settings->get('updates.available');

        return is_array($available) && version_compare((string) ($available['version'] ?? '0'), (string) config('qalam.version'), '>') ? $available : null;
    }

    /**
     * Downloads the release and swaps the files in (Updater::stage()). The update is NOT complete when this
     * returns: the migrations run in finish(), which must be called from a new request so the new code is
     * loaded. The returned history is still "started" when the files were swapped, failed / rolled back otherwise.
     */
    public function run(?int $userId = null): UpdateHistory
    {
        self::keepRunning();
        $lock = $this->lock();

        if (! $lock->acquire()) {
            throw new RuntimeException('update_in_progress');
        }

        try {
            if ($this->pendingState() !== null) {
                throw new RuntimeException('update_pending');
            }

            $release = $this->check();

            if (! isset($release['version'], $release['download_url'], $release['sha256'], $release['signature'])) {
                throw new RuntimeException((string) ($release['error'] ?? 'no_update'));
            }

            if (! empty($release['min_php']) && version_compare(PHP_VERSION, (string) $release['min_php'], '<')) {
                throw new RuntimeException('php_too_old');
            }

            Hooks::doAction('system.update.starting', (string) config('qalam.version'), (string) $release['version']);

            $history = UpdateHistory::query()->create([
                'from_version' => config('qalam.version'),
                'to_version' => $release['version'],
                'status' => UpdateHistory::STARTED,
                'user_id' => $userId,
            ]);

            $workDir = $this->workDir();
            File::ensureDirectoryExists($workDir);
            $zip = $workDir.'/qalam-'.preg_replace('/[^0-9A-Za-z.\-]/', '', (string) $release['version']).'.zip';

            // Visitors get core's maintenance page until finish() (unless the admin already chose a mode).
            // Admins still reach /admin, and a switch left behind by a crashed update expires by itself
            // (MaintenanceMode::AUTO_STALE_MINUTES). Laravel's `artisan down` is deliberately not used: it
            // locks /admin out too, and only a successful `up` would lift it.
            $maintenance = app(MaintenanceMode::class);
            $autoMaintenance = $maintenance->autoEnable('core-update');
            $this->track('maintenance');

            try {
                $this->track('download');
                $this->download((string) $release['download_url'], $zip);

                $result = $this->updater($workDir)->onProgress(fn (string $step) => $this->track($step))->stage($zip, (string) $release['sha256'], (string) $release['signature'], (string) $release['version'], [
                    'history_id' => $history->id,
                    'maintenance' => $autoMaintenance,
                ]);

                $history->update(['backup_path' => $result['backup'], 'log' => implode("\n", $result['log'])]);
                UpdateProgress::staged();
            } catch (Throwable $e) {
                report($e);

                $history->update([
                    'status' => str_starts_with($e->getMessage(), 'rolled_back') ? UpdateHistory::ROLLED_BACK : UpdateHistory::FAILED,
                    'log' => $e->getMessage(),
                ]);

                if ($autoMaintenance) {
                    $maintenance->autoDisable();
                }

                UpdateProgress::fail(UpdateProgress::friendly($e->getMessage()));
            } finally {
                File::delete($zip);
            }

            WebOpcache::resetFromConsole();
            $history = $history->fresh();

            if ($history->status === UpdateHistory::STARTED) {
                Hooks::doAction('system.update.staged', $history);
            } else {
                Hooks::doAction('system.update.failed', $history);
            }

            return $history;
        } finally {
            $lock->release();
        }
    }

    /**
     * Completes a staged update, or recovers one a crashed request left behind: runs the migrations when
     * the files were fully swapped, rolls files (and database) back when the request died while swapping
     * or migrating. Idempotent: returns null when there is nothing to do. Throws "update_in_progress"
     * while another request still works on the update.
     */
    public function finish(): ?UpdateHistory
    {
        self::keepRunning();
        $lock = $this->lock();

        if (! $lock->acquire()) {
            throw new RuntimeException('update_in_progress');
        }

        try {
            $updater = $this->updater($this->workDir())->onProgress(fn (string $step) => $this->track($step));
            $state = $updater->pending();

            if ($state === null) {
                return null;
            }

            $context = (array) ($state['context'] ?? []);
            $history = isset($context['history_id']) ? UpdateHistory::query()->find($context['history_id']) : null;
            $history ??= UpdateHistory::query()->create([
                'from_version' => config('qalam.version'),
                'to_version' => (string) ($state['version'] ?? '?'),
                'status' => UpdateHistory::STARTED,
            ]);

            try {
                $result = $updater->finish();
                $this->track('cache');
                $this->afterUpdate();
                app(PluginManager::class)->retryDegraded();
                \App\Core\System\AutoOptimizer::afterResponse();
                $this->track('finish');

                $history->update(['status' => UpdateHistory::SUCCEEDED, 'backup_path' => $result['backup'], 'log' => implode("\n", $result['log'])]);
                $this->settings->set('updates.available', null);
                $this->pruneBackups($this->workDir());
                UpdateProgress::complete();
            } catch (Throwable $e) {
                report($e);

                $history->update([
                    'status' => str_starts_with($e->getMessage(), 'rolled_back') ? UpdateHistory::ROLLED_BACK : UpdateHistory::FAILED,
                    'log' => trim(implode("\n", $updater->log())."\n".$e->getMessage()),
                ]);
                $this->afterUpdate();
                UpdateProgress::fail(UpdateProgress::friendly($e->getMessage()));
            } finally {
                WebOpcache::resetFromConsole();

                if ($context['maintenance'] ?? false) {
                    app(MaintenanceMode::class)->autoDisable();
                }
            }

            $history = $history->fresh();

            if ($history->status === UpdateHistory::SUCCEEDED) {
                Hooks::doAction('system.update.finished', $history);
            } else {
                Hooks::doAction('system.update.failed', $history);
            }

            return $history;
        } finally {
            $lock->release();
        }
    }

    /**
     * The update waiting for finish(), or null. "running" tells whether a request still works on it
     * (then it must be left alone).
     */
    public function pendingUpdate(): ?array
    {
        $state = $this->pendingState();

        if ($state === null) {
            return null;
        }

        return [
            'version' => (string) ($state['version'] ?? ''),
            'phase' => (string) $state['phase'],
            'started_at' => (int) ($state['started_at'] ?? 0),
            'running' => $this->lock()->isHeld(),
        ];
    }

    /** Cheap check (one is_file) for the admin banner shown on every page. */
    public static function hasPendingUpdate(): bool
    {
        try {
            return is_file(app(self::class)->workDir().'/'.Updater::STATE);
        } catch (Throwable) {
            return false;
        }
    }

    /** True while an update runs or waits to be finished: files and database may not match yet. */
    public function updating(): bool
    {
        try {
            return self::hasPendingUpdate() || $this->lock()->isHeld();
        } catch (Throwable) {
            return false;
        }
    }

    public function workDir(): string
    {
        return $this->workDir ?? storage_path('app/qalam/updates');
    }

    public function updater(string $workDir): Updater
    {
        return new Updater(
            $this->root ?? base_path(),
            $workDir,
            $this->verifier,
            function () {
                $exit = Artisan::call('migrate', ['--force' => true]);

                if ($exit !== 0) {
                    throw new RuntimeException('migrate_failed: '.trim(Artisan::output()));
                }
            },
            new DatabaseBackup,
            fn () => app(SmokeTest::class)->run()['failures'],
        );
    }

    public static function pendingMigrations(): int
    {
        return Cache::remember('qalam.pending_migrations', now()->addMinutes(5), function () {
            try {
                $migrator = app('migrator');

                if (! $migrator->repositoryExists()) {
                    return 0;
                }

                $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));

                return count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
            } catch (Throwable) {
                return 0;
            }
        });
    }

    public static function migrateNow(): string
    {
        return app(MaintenanceMode::class)->during('migrations', function () {
            Artisan::call('migrate', ['--force' => true]);
            Cache::forget('qalam.pending_migrations');

            return trim(Artisan::output());
        });
    }

    private function pendingState(): ?array
    {
        return $this->updater($this->workDir())->pending();
    }

    private function lock(): UpdateLock
    {
        return new UpdateLock($this->workDir().'/update.lock');
    }

    /** A closed browser tab or a short default time limit must not stop the update half-way. */
    private function track(string $step): void
    {
        if (UpdateProgress::isRunning()) {
            UpdateProgress::step($step);
        }
    }

    private static function keepRunning(): void
    {
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
    }

    private function download(string $url, string $target): void
    {
        if (! MarketApi::trustedDownload($url)) {
            throw new RuntimeException('download_untrusted');
        }

        $response = Http::timeout(300)->connectTimeout(10)->withoutRedirecting()->sink($target)->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('download_failed');
        }

        if (filesize($target) > self::MAX_DOWNLOAD) {
            throw new RuntimeException('download_too_large');
        }
    }

    protected function afterUpdate(): void
    {
        foreach (['optimize:clear', 'filament:assets'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $e) {
                report($e);
            }
        }

        Cache::forget('qalam.pending_migrations');
        app(PageCache::class)->flush();
        \App\Core\Media\UploadsFolder::protect();
        \App\Core\Security\FileIntegrity::check();
    }

    private function pruneBackups(string $workDir): void
    {
        $backups = collect(File::glob($workDir.'/backup-*.zip'))->sortDesc()->values();

        foreach ($backups->slice(3) as $old) {
            File::delete($old);
        }
    }
}
