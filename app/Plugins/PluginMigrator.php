<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Maintenance\MaintenanceMode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

final class PluginMigrator
{
    public function migrate(PluginManifest $manifest): void
    {
        $path = $manifest->path.'/database/migrations';

        if (is_dir($path) && $this->hasPending($path)) {
            app(MaintenanceMode::class)->during('plugin-migrations', fn () => $this->run($path));
        }
    }

    /**
     * Rolls a plugin's migrations back. Migrations are recorded by file name only, so a file another
     * installed plugin also ships (a table that moved to a successor plugin) is left out: rolling it back
     * would delete the record the other plugin relies on, and that plugin would then create its table again.
     *
     * \param  list<string>  $keep  migration file names other installed plugins ship
     */
    public function rollback(PluginManifest $manifest, array $keep = []): void
    {
        $path = $manifest->path.'/database/migrations';

        if (! is_dir($path)) {
            return;
        }

        $own = array_values(array_filter(File::files($path), fn ($file) => ! in_array($file->getFilename(), $keep, true)));

        if ($own === []) {
            return;
        }

        $dir = storage_path('app/qalam/tmp/rollback-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($dir);

        try {
            foreach ($own as $file) {
                File::copy($file->getPathname(), $dir.'/'.$file->getFilename());
            }

            $this->ensureSucceeded(Artisan::call('migrate:reset', ['--path' => $dir, '--realpath' => true, '--force' => true]), $manifest);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * The migrator directly, not Artisan::call('migrate'): an upgrade finished while a console command
     * boots would otherwise build the console application before Laravel collected the discovered
     * commands, and qalam:demo and the other core commands would be missing from that run.
     */
    private function run(string $path): void
    {
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            $migrator->getRepository()->createRepository();
        }

        $migrator->run([$path]);
    }

    /** Artisan reports some failures (a held migration lock, a missing connection) only through its exit code. */
    private function ensureSucceeded(int $code, PluginManifest $manifest): void
    {
        if ($code !== 0) {
            throw new RuntimeException(trim(Artisan::output()) ?: "Migrations for plugin [{$manifest->slug}] failed (exit code {$code}).");
        }
    }

    private function hasPending(string $path): bool
    {
        try {
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return true;
            }

            return array_diff(array_keys($migrator->getMigrationFiles([$path])), $migrator->getRepository()->getRan()) !== [];
        } catch (Throwable) {
            return true;
        }
    }
}
