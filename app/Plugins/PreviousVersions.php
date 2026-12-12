<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Maintenance\MaintenanceMode;
use App\Marketplace\MarketCatalog;
use App\Themes\ThemeManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps the files of the version a plugin or theme update replaced, so an administrator can go back to
 * it with one click. One previous version per item; restoring swaps the two, so a restore can be undone.
 * Only files are restored: data the newer version migrated stays as it is.
 */
class PreviousVersions
{
    public const TYPES = ['plugin', 'theme'];

    public function directory(string $type, string $slug): string
    {
        self::guard($type, $slug);

        return storage_path('app/qalam/previous/'.$type.'/'.$slug);
    }

    /** Takes over a folder of replaced files (it is moved, not copied); a version the market flagged is not kept. */
    public function keep(string $type, string $slug, string $folder): void
    {
        $target = $this->directory($type, $slug);
        $version = self::manifestVersion($folder.'/'.self::manifestFile($type));

        if ($version === null || app(MarketCatalog::class)->flagged($slug, $version)) {
            File::deleteDirectory($folder);

            return;
        }

        File::deleteDirectory($target);
        File::ensureDirectoryExists(dirname($target));

        if (! File::moveDirectory($folder, $target)) {
            File::deleteDirectory($folder);
        }
    }

    /** The version a rollback would restore, or null when there is none or the market flagged it since. */
    public function version(string $type, string $slug): ?string
    {
        $version = self::manifestVersion($this->directory($type, $slug).'/'.self::manifestFile($type));

        return $version !== null && ! app(MarketCatalog::class)->flagged($slug, $version) ? $version : null;
    }

    public function forget(string $type, string $slug): void
    {
        File::deleteDirectory($this->directory($type, $slug));
    }

    /** @return string the version now installed */
    public function restore(string $type, string $slug): string
    {
        $previous = $this->version($type, $slug);
        $live = base_path(($type === 'plugin' ? 'plugins' : 'themes').'/'.$slug);

        if ($previous === null || ! is_dir($live)) {
            throw new RuntimeException(__('plugins.rollback.none'));
        }

        if ($type === 'plugin' && PluginManager::isCoreModule($slug)) {
            throw new RuntimeException(__('plugins.errors.core_module'));
        }

        if ($type === 'plugin' && ($newer = $this->newerMigrations($slug, $live)) !== []) {
            throw new RuntimeException(__('plugins.rollback.schema', ['count' => count($newer)]));
        }

        if ($type === 'plugin' && ($problems = app(PluginManager::class)->requirementErrors(PluginManifest::fromDirectory($this->directory($type, $slug)), app(PluginManager::class)->isActive($slug))) !== []) {
            throw new RuntimeException(implode(' ', $problems));
        }

        $swap = function () use ($type, $slug, $live) {
            $hold = storage_path('app/qalam/tmp/rollback-'.$slug.'-'.Str::random(8));
            File::ensureDirectoryExists(dirname($hold));

            if (! File::moveDirectory($live, $hold)) {
                throw new RuntimeException(__('plugins.errors.write_failed'));
            }

            if (! File::moveDirectory($this->directory($type, $slug), $live)) {
                File::moveDirectory($hold, $live);

                throw new RuntimeException(__('plugins.errors.write_failed'));
            }

            $this->keep($type, $slug, $hold);
        };

        $type === 'plugin'
            ? Hooks::doAction('plugin.package.rolling_back', $slug, $previous)
            : Hooks::doAction('appearance.theme.rolling_back', $slug, $previous);

        $lock = Cache::lock('qalam.previous-versions.'.$type.'.'.$slug, 120);

        if (! $lock->get()) {
            throw new RuntimeException(__('plugins.rollback.busy'));
        }

        try {
            $type === 'plugin' ? app(MaintenanceMode::class)->during('plugin-install', $swap) : $swap();
        } finally {
            $lock->release();
        }

        if ($type === 'plugin') {
            app(PluginManager::class)->deferUpgrade($slug);
        } else {
            $themes = app(ThemeManager::class);
            $themes->refresh();

            if ($theme = $themes->find($slug)) {
                $themes->publishAssets($theme, true);
            }
        }

        $type === 'plugin'
            ? Hooks::doAction('plugin.package.rolled_back', $slug, $previous)
            : Hooks::doAction('appearance.theme.rolled_back', $slug, $previous);

        return $previous;
    }

    /**
     * Database changes the installed version already made that the previous version does not know.
     * Its code would run against tables it was not written for, so going back is refused.
     *
     * @return list<string>
     */
    public function newerMigrations(string $slug, string $live): array
    {
        $names = fn (string $dir) => array_map(fn (string $file) => basename($file, '.php'), File::glob($dir.'/database/migrations/*.php') ?: []);
        $only = array_diff($names($live), $names($this->directory('plugin', $slug)));

        if ($only === []) {
            return [];
        }

        try {
            $migrator = app('migrator');

            return $migrator->repositoryExists() ? array_values(array_intersect($only, $migrator->getRepository()->getRan())) : [];
        } catch (\Throwable) {
            return array_values($only);
        }
    }

    private static function manifestVersion(string $file): ?string
    {
        $manifest = json_decode((string) @file_get_contents($file), true);

        return is_array($manifest) && is_string($manifest['version'] ?? null) && $manifest['version'] !== '' ? $manifest['version'] : null;
    }

    private static function manifestFile(string $type): string
    {
        return $type === 'plugin' ? 'plugin.json' : 'theme.json';
    }

    private static function guard(string $type, string $slug): void
    {
        if (! in_array($type, self::TYPES, true) || preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) !== 1) {
            throw new RuntimeException(__('plugins.errors.slug_invalid'));
        }
    }
}
