<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Cache\PageCache;
use App\Core\Content\BlockCategory;
use App\Core\Settings\Settings;
use App\Installer\Installer;
use App\Updater\UpdateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class PluginManager
{
    private const MANIFEST_CACHE = 'qalam.plugin-manifests';

    private ?array $manifests = null;

    private ?array $records = null;

    /** @var array<string, string> */
    private array $broken = [];

    private array $instances = [];

    private array $booted = [];

    private array $autoloaded = [];

    /** @var array<string, true> */
    private array $upgradesInProgress = [];

    private readonly PendingUpgradeStore $upgradeStore;

    private readonly PluginMigrator $migrator;

    private readonly PluginRegistrar $registrar;

    public function __construct(
        private readonly SafeMode $safeMode,
        private readonly HookRegistry $hooks,
    ) {
        $this->upgradeStore = new PendingUpgradeStore;
        $this->migrator = new PluginMigrator;
        $this->registrar = new PluginRegistrar($safeMode, $hooks);
    }

    public function directory(): string
    {
        return base_path('plugins');
    }

    public function manifests(): array
    {
        if ($this->manifests !== null) {
            return $this->manifests;
        }

        $dirs = File::isDirectory($this->directory()) ? File::directories($this->directory()) : [];
        $signature = $this->manifestSignature($dirs);
        $cached = rescue(fn () => Cache::get(self::MANIFEST_CACHE), null, false);

        if (is_array($cached) && ($cached['signature'] ?? null) === $signature && is_array($cached['data'] ?? null)) {
            $this->broken = is_array($cached['broken'] ?? null) ? $cached['broken'] : [];

            return $this->manifests = array_map(
                fn (array $item) => new PluginManifest($item['slug'], $item['path'], $item['data']),
                $cached['data'],
            );
        }

        $manifests = [];
        $this->broken = [];

        foreach ($dirs as $dir) {
            try {
                $manifest = PluginManifest::fromDirectory($dir);
                $manifests[$manifest->slug] = $manifest;
            } catch (Throwable $e) {
                if (! str_starts_with(basename($dir), '.')) {
                    $this->broken[basename($dir)] = $e->getMessage();
                }
            }
        }

        ksort($manifests);

        rescue(fn () => Cache::forever(self::MANIFEST_CACHE, [
            'signature' => $signature,
            'broken' => $this->broken,
            'data' => array_map(fn (PluginManifest $m) => ['slug' => $m->slug, 'path' => $m->path, 'data' => $m->data], $manifests),
        ]), null, false);

        return $this->manifests = $manifests;
    }

    /**
     * Reading and decoding every plugin.json on each request is slow on shared hosting; the parsed list is
     * kept in the cache and reused while no plugin folder or plugin.json has changed (size and time).
     */
    private function manifestSignature(array $dirs): string
    {
        return sha1(implode('|', array_map(function (string $dir) {
            $file = $dir.'/plugin.json';

            return $dir.':'.@filemtime($dir).':'.@filemtime($file).':'.@filesize($file);
        }, $dirs)));
    }

    /**
     * Folders in plugins/ that are not a valid plugin (missing or unreadable plugin.json), with the reason.
     * They are left out of the Plugins page, so Site health lists them instead.
     *
     * @return array<string, string>
     */
    public function broken(): array
    {
        $this->manifests();

        return $this->broken;
    }

    public function manifest(string $slug): ?PluginManifest
    {
        return $this->manifests()[$slug] ?? null;
    }

    public function refresh(): void
    {
        $this->manifests = null;
        $this->broken = [];
        rescue(fn () => Cache::forget(self::MANIFEST_CACHE), null, false);
    }

    public function records(): array
    {
        if ($this->records !== null) {
            return $this->records;
        }

        if (! Installer::isInstalled()) {
            return [];
        }

        // No Schema::hasTable() round-trip on every request: an installed site has the table, and when it
        // does not (mid-install, broken database) the query fails and is treated as "no records".
        try {
            return $this->records = PluginRecord::query()->get()->keyBy('slug')->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function forgetRecords(): void
    {
        $this->records = null;
    }

    public function status(string $slug): string
    {
        return $this->records()[$slug]->status ?? PluginRecord::INSTALLED;
    }

    public function isActive(string $slug): bool
    {
        return $this->status($slug) === PluginRecord::ACTIVE;
    }

    public function activeSlugs(): array
    {
        if ($this->safeMode->enabled()) {
            return [];
        }

        return array_values(array_filter(
            array_keys($this->records()),
            fn (string $slug) => $this->isActive($slug) && $this->manifest($slug),
        ));
    }

    public function instance(string $slug): ?Plugin
    {
        if (isset($this->instances[$slug])) {
            return $this->instances[$slug];
        }

        $manifest = $this->manifest($slug);

        if (! $manifest) {
            return null;
        }

        $this->autoload($manifest);
        $class = $manifest->className();

        if (! class_exists($class) || ! is_subclass_of($class, Plugin::class)) {
            throw new RuntimeException("Plugin class [{$class}] not found or invalid.");
        }

        return $this->instances[$slug] = new $class($manifest);
    }

    public function bootActive(): void
    {
        if (! Installer::isInstalled()) {
            return;
        }

        $this->safeMode->registerShutdownHandler();
        $this->absorbFailures();

        if (! UpdateService::hasPendingUpdate()) {
            $this->queueCoreModuleUpgrades();
        }

        $pending = $this->pendingUpgrades();

        $this->registrar->batch(function () use ($pending) {
            foreach ($this->activeSlugs() as $slug) {
                // Upgraded plugins boot through finishPendingUpgrades(), after their migrations ran.
                if (! isset($pending[$slug])) {
                    $this->bootPlugin($slug);
                }
            }

            if ($pending !== []) {
                $this->finishPendingUpgrades($pending);
            }
        });
    }

    /**
     * Called after a plugin's files were replaced by a newer version. The old version's classes are
     * already loaded in this request, so running its migrations or activate() now would mix old code
     * with new files; the next request (a fresh process) does it instead, see finishPendingUpgrades().
     */
    public function deferUpgrade(string $slug): void
    {
        $this->refresh();
        \App\Themes\TwigFactory::forgetCompiled();
        self::invalidateOpcache($this->directory().'/'.$slug);

        if (! $this->isActive($slug)) {
            return;
        }

        // Locked read-modify-write: two upgrades finishing at once must not drop each other's slug.
        $this->upgradeStore->mutate(function (array $pending) use ($slug) {
            $pending[$slug] = time();

            return $pending;
        });
    }

    /**
     * Queues every active plugin whose last re-activation failed for one more try on the next request.
     * Called when a Qalam update finishes: a plugin that needed the new Qalam version passes now.
     */
    public function retryDegraded(): void
    {
        $this->records = null;
        $slugs = array_map(fn (PluginRecord $r) => $r->slug, $this->degraded());

        if ($slugs === []) {
            return;
        }

        $this->upgradeStore->mutate(function (array $pending) use ($slugs) {
            foreach ($slugs as $slug) {
                $pending[$slug] ??= time();
            }

            return $pending;
        });
    }

    /**
     * A Qalam update replaces built-in modules' files without going through deferUpgrade(); an active
     * module whose recorded version differs from its files is re-activated like any upgraded plugin.
     * Not while a Qalam update still waits for its finish step: the site still reports the old version
     * then, and a module that needs the new one would be refused.
     */
    private function queueCoreModuleUpgrades(): void
    {
        $stale = [];

        foreach ($this->activeSlugs() as $slug) {
            $manifest = self::isCoreModule($slug) ? $this->manifest($slug) : null;

            if ($manifest && ($this->records()[$slug]->version ?? null) !== $manifest->version()) {
                $stale[] = $slug;
            }
        }

        if ($stale === []) {
            return;
        }

        $this->upgradeStore->mutate(function (array $pending) use ($stale) {
            foreach ($stale as $slug) {
                $pending[$slug] ??= time();
            }

            return $pending;
        });
    }

    /**
     * Active plugins this request could not boot because another request is still re-activating their
     * upgraded code. A page rendered without them would miss their hooks (e.g. a members-only gate),
     * so PluginUpgradeGuard answers 503 instead.
     *
     * @return list<string>
     */
    public function upgradesInProgress(): array
    {
        return array_keys($this->upgradesInProgress);
    }

    public function isBooted(string $slug): bool
    {
        return isset($this->booted[$slug]);
    }

    /** Active plugins whose last re-activation failed but that keep running; shown to admins. */
    public function degraded(): array
    {
        return array_values(array_filter(
            $this->records(),
            fn (PluginRecord $r) => $r->status === PluginRecord::ACTIVE && filled($r->last_error),
        ));
    }

    /** @return array<string, int> slug => time the new files were installed */
    public function pendingUpgrades(): array
    {
        return $this->upgradeStore->all();
    }

    /**
     * Re-activates upgraded plugins with their new code: migrations, activate(), boot. Runs early in the
     * first request after the upgrade; the old code never runs against the new files.
     *
     * Fails closed: a request that loses the lock waits briefly for the winner, then boots the upgraded
     * plugins normally once they are done; if the winner is still busy, they are reported through
     * upgradesInProgress() and PluginUpgradeGuard answers 503 rather than rendering without them.
     *
     * A failed re-activation does not silently drop an active plugin (that would remove e.g. a members-only
     * gate and fail open): it stays active with last_error set (an admin banner shows it) and its new
     * code is still booted. Only if booting itself fails does SafeMode stop it, as for any plugin.
     *
     * @param  array<string, int>|null  $pending  the upgrades this request saw when it started booting
     */
    public function finishPendingUpgrades(?array $pending = null): void
    {
        $pending ??= $this->pendingUpgrades();
        $lock = \Illuminate\Support\Facades\Cache::lock('qalam.plugin-upgrades', 300);

        if (! $this->acquireWithin($lock, (float) config('qalam.plugin_upgrade_wait', 5))) {
            // The winner is still migrating/activating: these plugins can't be booted safely yet.
            foreach (array_keys($pending) as $slug) {
                if ($this->manifest($slug) && $this->isActive($slug)) {
                    $this->upgradesInProgress[$slug] = true;
                }
            }

            return;
        }

        // A fatal error in the new code ends the process without the finally below: free the lock
        // anyway so other requests are not held at 503 until it expires.
        register_shutdown_function(function () use ($lock) {
            try {
                $lock->release();
            } catch (Throwable) {
            }
        });

        try {
            // Cleared first (under the file lock, so a slug deferred meanwhile is not lost): a fatal error
            // in the new code must not be retried on every request (SafeMode records it as the failure).
            $current = [];
            $this->upgradeStore->mutate(function (array $now) use (&$current) {
                $current = $now;

                return [];
            });

            $this->records = null;

            // Upgrades another request finished while this one waited: the new code is migrated and
            // active, so boot it like any other active plugin.
            foreach (array_keys(array_diff_key($pending, $current)) as $slug) {
                if ($this->manifest($slug) && $this->isActive($slug)) {
                    $this->bootPlugin($slug);
                }
            }

            $upgraded = [];

            foreach (array_keys($current) as $slug) {
                if (! $this->manifest($slug) || ! $this->isActive($slug)) {
                    continue;
                }

                $errors = $this->activate($slug);

                if ($errors !== []) {
                    $this->keepActiveAfterFailedUpgrade($slug, $errors);
                } else {
                    $upgraded[] = $slug;
                }
            }

            if ($upgraded !== [] && \App\Updater\SmokeTest::enabled()) {
                app()->terminating(fn () => app(UpgradeHealth::class)->check($upgraded));
            }
        } finally {
            $lock->release();
        }
    }

    /** See finishPendingUpgrades(): keep the plugin on with its error recorded, and boot its new code. */
    private function keepActiveAfterFailedUpgrade(string $slug, array $errors): void
    {
        $message = implode("\n", $errors);
        report(new RuntimeException("Re-activating upgraded plugin [{$slug}] failed: {$message}"));

        PluginRecord::query()->updateOrCreate(['slug' => $slug], [
            'version' => $this->manifest($slug)?->version() ?? '0.0.0',
            'status' => PluginRecord::ACTIVE,
            'last_error' => mb_substr($message, 0, 1000),
            'failed_at' => now(),
        ]);
        // Pages cached during the upgrade window were rendered without this plugin's hooks.
        $this->afterChange();

        $this->bootPlugin($slug);
    }

    private function acquireWithin(\Illuminate\Contracts\Cache\Lock $lock, float $seconds): bool
    {
        $deadline = microtime(true) + max(0.0, $seconds);

        while (! $lock->get()) {
            if (microtime(true) >= $deadline) {
                return false;
            }

            usleep(200_000);
        }

        return true;
    }

    /** Makes PHP load a plugin's replaced files instead of the compiled old ones (also with validate_timestamps=0). */
    public static function invalidateOpcache(string $directory): void
    {
        clearstatcache(true);

        if (! function_exists('opcache_invalidate') || ! is_dir($directory)) {
            return;
        }

        try {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                    @opcache_invalidate($file->getPathname(), true);
                }
            }
        } catch (Throwable) {
        }
    }

    public function pendingUpgradesPath(): string
    {
        return $this->upgradeStore->path();
    }

    public function bootPlugin(string $slug): bool
    {
        if (isset($this->booted[$slug])) {
            return true;
        }

        if ($this->manifest($slug) === null) {
            return false;
        }

        $ok = $this->safeMode->run($slug, function () use ($slug) {
            $plugin = $this->instance($slug);

            $this->hooks->withOwner($slug, function () use ($plugin) {
                $this->registrar->resources($plugin);
                $plugin->register();
                $plugin->boot();
            });
        });

        if (! $ok) {
            $this->hooks->removeOwner($slug);
            $this->absorbFailures();

            return false;
        }

        $this->booted[$slug] = true;

        return true;
    }

    public function activate(string $slug): array
    {
        $manifest = $this->manifest($slug) ?? throw new RuntimeException("Plugin [{$slug}] not found.");
        $errors = $this->requirementErrors($manifest);

        if ($errors !== []) {
            return $errors;
        }

        Hooks::doAction('plugin.activating', $slug);

        $ok = $this->safeMode->run($slug, function () use ($slug, $manifest) {
            $plugin = $this->instance($slug);
            $this->migrator->migrate($manifest);
            $this->registrar->resources($plugin);
            $this->hooks->withOwner($slug, fn () => $plugin->activate());
        });

        if (! $ok) {
            $this->absorbFailures();
            $this->records = null;

            return [$this->records()[$slug]->last_error ?? __('plugins.errors.activation_failed')];
        }

        PluginRecord::query()->updateOrCreate(['slug' => $slug], [
            'version' => $manifest->version(),
            'status' => PluginRecord::ACTIVE,
            'last_error' => null,
            'failed_at' => null,
            'activated_at' => now(),
        ]);

        $this->records = null;
        $this->bootPlugin($slug);
        $this->registerPanelItems($slug);
        Hooks::doAction('plugin.activated', $slug);
        $this->afterChange();

        return [];
    }

    private function registerPanelItems(string $slug): void
    {
        if (! app()->isBooted() || ! isset($this->booted[$slug])) {
            return;
        }

        $this->registrar->panelItems($this->instance($slug));
    }

    public function deactivate(string $slug): void
    {
        Hooks::doAction('plugin.deactivating', $slug);

        if ($this->manifest($slug) && $this->isActive($slug)) {
            $this->safeMode->run($slug, fn () => $this->hooks->withOwner($slug, fn () => $this->instance($slug)?->deactivate()));
        }

        PluginRecord::query()->updateOrCreate(['slug' => $slug], [
            'version' => $this->manifest($slug)?->version() ?? '0.0.0',
            'status' => PluginRecord::INACTIVE,
        ]);
        $this->records = null;
        $this->hooks->removeOwner($slug);
        unset($this->booted[$slug]);

        Hooks::doAction('plugin.deactivated', $slug);
        $this->afterChange();
    }

    /** @return list<string> migration file names that the other installed plugins ship */
    private function migrationsOfOthers(string $slug): array
    {
        $names = [];

        foreach ($this->manifests() as $other => $manifest) {
            $dir = $manifest->path.'/database/migrations';

            if ($other !== $slug && is_dir($dir)) {
                foreach (File::files($dir) as $file) {
                    $names[] = $file->getFilename();
                }
            }
        }

        return array_values(array_unique($names));
    }

    public static function isCoreModule(string $slug): bool
    {
        return in_array($slug, (array) config('qalam.core_modules', []), true);
    }

    public function uninstall(string $slug): void
    {
        $manifest = $this->manifest($slug) ?? throw new RuntimeException("Plugin [{$slug}] not found.");

        if (self::isCoreModule($slug)) {
            throw new RuntimeException(__('plugins.errors.core_module'));
        }

        Hooks::doAction('plugin.package.uninstalling', $slug);

        if ($this->isActive($slug)) {
            $this->deactivate($slug);
        }

        $cleaned = $this->safeMode->run($slug, function () use ($slug, $manifest) {
            $this->hooks->withOwner($slug, fn () => $this->instance($slug)?->uninstall());
            $this->migrator->rollback($manifest, $this->migrationsOfOthers($slug));
        });

        if (! $cleaned) {
            $error = $this->safeMode->pending()[$slug]['message'] ?? '';
            $this->absorbFailures();

            throw new RuntimeException(trim(__('plugins.errors.uninstall_failed').' '.$error));
        }

        app(Settings::class)->set('plugin.'.$slug, null);
        PluginRecord::query()->where('slug', $slug)->delete();
        File::deleteDirectory($manifest->path);
        app(PreviousVersions::class)->forget('plugin', $slug);
        PluginPermissions::forget($slug);

        unset($this->instances[$slug], $this->booted[$slug]);
        $this->refresh();
        $this->afterChange();
        Hooks::doAction('plugin.package.uninstalled', $slug);
    }

    /**
     * Where a plugin's settings are edited: its own page when plugin.json names one ("settings_page"), else
     * the generic page built from settings.json. So the Plugins page links to every plugin's settings.
     */
    public function settingsUrl(PluginManifest $manifest): ?string
    {
        $page = $manifest->data['settings_page'] ?? null;

        try {
            if (is_string($page) && $this->isBooted($manifest->slug) && class_exists($page) && is_subclass_of($page, \Filament\Pages\Page::class)) {
                return $page::canAccess() ? $page::getUrl() : null;
            }

            if ($manifest->settingsSchema() !== [] && \App\Filament\Pages\Plugins\PluginSettings::canAccess()) {
                return \App\Filament\Pages\Plugins\PluginSettings::getUrl(['plugin' => $manifest->slug]);
            }
        } catch (Throwable $e) {
            report($e);
        }

        return null;
    }

    /**
     * Why the plugin could not run here. $withDependencies false skips the required plugins: a plugin that is
     * switched off may be updated or rolled back while they are off too; activating it checks them again.
     */
    public function requirementErrors(PluginManifest $manifest, bool $withDependencies = true): array
    {
        $errors = [];
        $requires = $manifest->requires();

        if (isset($requires['php']) && ! $this->satisfies(PHP_VERSION, (string) $requires['php'])) {
            $errors[] = __('plugins.errors.php', ['version' => $requires['php']]);
        }

        if (isset($requires['qalam']) && ! $this->satisfies((string) config('qalam.version'), (string) $requires['qalam'])) {
            $errors[] = __('plugins.errors.qalam', ['version' => $requires['qalam']]);
        }

        foreach ($withDependencies ? (array) ($requires['plugins'] ?? []) : [] as $dependency) {
            [$slug, $constraint] = self::dependency((string) $dependency);

            if (! $this->isActive($slug)) {
                $errors[] = __('plugins.errors.dependency', ['plugin' => $slug]);
            } elseif ($constraint !== null && ! $this->satisfies((string) $this->manifest($slug)?->version(), $constraint)) {
                $errors[] = __('plugins.errors.dependency_version', ['plugin' => $slug, 'version' => $constraint]);
            }
        }

        return $errors;
    }

    /**
     * A required plugin as written in plugin.json: "slug" or "slug:>=1.1.0".
     *
     * @return array{0: string, 1: ?string}
     */
    public static function dependency(string $entry): array
    {
        $parts = explode(':', $entry, 2);

        return [trim($parts[0]), isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : null];
    }

    /**
     * Active plugins that need $slug to run. Switching it off or deleting it would break them, so the
     * Plugins page refuses until they are switched off first.
     *
     * @return list<string> their names
     */
    public function dependents(string $slug): array
    {
        $names = [];

        foreach ($this->activeSlugs() as $active) {
            $manifest = $this->manifest($active);

            foreach ((array) ($manifest?->requires()['plugins'] ?? []) as $dependency) {
                if (self::dependency((string) $dependency)[0] === $slug) {
                    $names[] = $manifest->name();
                }
            }
        }

        return array_values(array_unique($names));
    }

    public function adminPages(): array
    {
        return $this->collect(fn (Plugin $p) => $p->adminPages());
    }

    public function adminResources(): array
    {
        return $this->collect(fn (Plugin $p) => $p->adminResources());
    }

    /**
     * Saved content refers to a block by its id only, so two blocks with the same id would render each
     * other's content. The first one registered keeps the id; later ones are left out and reported.
     */
    public function editorBlocks(): array
    {
        $blocks = [];

        foreach ((array) Hooks::applyFilters('editor.blocks', $this->collect(fn (Plugin $p) => $p->editorBlocks())) as $block) {
            $id = is_string($block) && method_exists($block, 'getId') ? (string) $block::getId() : null;

            if ($id === null) {
                $blocks[] = $block;
            } elseif (! isset($blocks[$id])) {
                $blocks[$id] = $block;
            } elseif ($blocks[$id] !== $block) {
                report(new RuntimeException("Editor block id [{$id}] is used by both {$blocks[$id]} and {$block}; the second one is ignored."));
            }
        }

        return array_values($blocks);
    }

    /**
     * The same blocks for the editor's picker: translated group label => block classes, groups in the
     * fixed order of BlockCategory::ORDER and empty groups left out.
     *
     * @return array<string, array<int, class-string>>
     */
    public function groupedEditorBlocks(): array
    {
        $groups = array_fill_keys(BlockCategory::ORDER, []);

        foreach ($this->editorBlocks() as $block) {
            $groups[BlockCategory::of($block)][] = $block;
        }

        $labelled = [];

        foreach (array_filter($groups) as $category => $blocks) {
            $labelled[BlockCategory::label($category)] = $blocks;
        }

        return $labelled;
    }

    public function partials(string $hook): array
    {
        $templates = [];

        foreach (array_keys($this->booted) as $slug) {
            foreach ((array) ($this->instances[$slug]?->partials()[$hook] ?? []) as $template) {
                $templates[] = '@'.$slug.'/'.ltrim((string) $template, '/');
            }
        }

        return $templates;
    }

    public function templatePaths(): array
    {
        $paths = [];

        foreach (array_keys($this->booted) as $slug) {
            $dir = $this->instances[$slug]->path('templates');

            if (is_dir($dir)) {
                $paths[$slug] = $dir;
            }
        }

        return $paths;
    }

    public function absorbFailures(): void
    {
        $this->absorbHookErrors();
        $failures = $this->safeMode->pending();

        if ($failures === []) {
            return;
        }

        try {
            foreach ($failures as $slug => $failure) {
                PluginRecord::query()->updateOrCreate(['slug' => $slug], [
                    'version' => $this->manifest($slug)?->version() ?? '0.0.0',
                    'status' => PluginRecord::FAILED,
                    'last_error' => $failure['message'] ?? 'Unknown error',
                    'failed_at' => now(),
                ]);

                $this->hooks->removeOwner($slug);
                unset($this->booted[$slug]);
            }

            $this->safeMode->clear();
            // Pages cached while the plugin was failing (or before it was switched off) were rendered
            // without its hooks, such as an access gate; do not keep serving them.
            $this->afterChange();
        } catch (Throwable) {
            $this->records = null;
        }
    }

    /** Hooks that kept throwing: the plugin stays active, with the error shown to admins (degraded()). */
    private function absorbHookErrors(): void
    {
        $errors = $this->safeMode->hookErrors();

        if ($errors === []) {
            return;
        }

        try {
            foreach ($errors as $slug => $error) {
                PluginRecord::query()->where('slug', $slug)->where('status', PluginRecord::ACTIVE)
                    ->update(['last_error' => mb_substr((string) ($error['message'] ?? 'Unknown error'), 0, 1000)]);
            }

            $this->safeMode->clearHookErrors();
            $this->records = null;
        } catch (Throwable) {
            $this->records = null;
        }
    }

    public function failed(): array
    {
        return array_values(array_filter($this->records(), fn (PluginRecord $r) => $r->status === PluginRecord::FAILED));
    }

    private function collect(callable $callback): array
    {
        $items = [];

        foreach ($this->activeSlugs() as $slug) {
            if ($this->manifest($slug) === null) {
                continue;
            }

            try {
                $instance = $this->instance($slug);
                $items = [...$items, ...array_values((array) $callback($instance))];
            } catch (Throwable $e) {
                $this->safeMode->fail($slug, $e);
            }
        }

        return array_values(array_unique($items, SORT_REGULAR));
    }

    private function autoload(PluginManifest $manifest): void
    {
        if (isset($this->autoloaded[$manifest->slug])) {
            return;
        }

        $this->autoloaded[$manifest->slug] = true;
        $prefix = $manifest->namespace();
        $base = $manifest->path.'/src/';

        spl_autoload_register(function (string $class) use ($prefix, $base) {
            if (! str_starts_with($class, $prefix)) {
                return;
            }

            $file = $base.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }

    private function satisfies(string $version, string $constraint): bool
    {
        return VersionConstraint::satisfies($version, $constraint);
    }

    private function afterChange(): void
    {
        $this->records = null;
        app(PageCache::class)->flush();
        $this->clearFilamentComponentCache();
        \App\Core\System\AutoOptimizer::afterResponse();
    }

    private function clearFilamentComponentCache(): void
    {
        try {
            foreach (\Filament\Facades\Filament::getPanels() as $panel) {
                $panel->clearCachedComponents();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
