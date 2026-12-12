<?php

declare(strict_types=1);

namespace App\Updater;

use App\Releases\ReleaseVerifier;
use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Applies a signed release in two steps, so the new code never runs next to the old code in one PHP process:
 *
 *   stage()   verifies and extracts the package, backs up files and database, swaps the files in, then
 *             resets OPcache. A state file in the work directory records every step.
 *   finish()  runs the database migrations. It is meant for the NEXT request, which loads the new code.
 *
 * If a request dies half-way (timeout, out of memory, fatal error), the state file stays behind and the
 * next finish() call completes or rolls back the update (see UpdateService::finish()).
 * apply() runs both steps in one go (tests, CLI).
 */
class Updater
{
    public const MANIFEST = '.qalam-manifest.json';

    /** The release key's signature over the manifest's SHA-256, written next to it when the release is signed. */
    public const MANIFEST_SIGNATURE = '.qalam-manifest.sig';

    public const STATE = 'update-state.json';

    public const STATE_FORMAT = 1;

    /** Files are being replaced; a leftover state in this phase means the site has a mix of versions. */
    public const PHASE_SWAPPING = 'swapping';

    /** All new files are in place; the migrations still have to run. */
    public const PHASE_SWAPPED = 'swapped';

    /** Migrations are running; a leftover state in this phase means they were interrupted. */
    public const PHASE_MIGRATING = 'migrating';

    /** An interrupted migration older than this keeps its database: restoring would undo everything done since. */
    public const RESTORE_WINDOW = 1800;

    public const PRESERVE = [
        '.env',
        '.htaccess.custom',
        'storage/',
        'bootstrap/cache/',
        'public/uploads/',
        'public/themes/',
        'database/database.sqlite',
    ];

    public const MAX_ENTRIES = 40000;

    private array $log = [];

    private ?Closure $progress = null;

    /** Called with a step key (verify, backup, extract, migrate) as the update reaches it. */
    public function onProgress(?Closure $progress): static
    {
        $this->progress = $progress;

        return $this;
    }

    public function __construct(
        private readonly string $root,
        private readonly string $workDir,
        private readonly ReleaseVerifier $verifier,
        private readonly Closure $migrate,
        private readonly ?DatabaseBackup $database = null,
        private readonly ?Closure $verify = null,
    ) {}

    /** Stage and finish in the same process. */
    public function apply(string $zipPath, string $sha256, string $signature, string $version): array
    {
        $this->stage($zipPath, $sha256, $signature, $version);
        $result = $this->finish();

        return ['backup' => $result['backup'], 'log' => $result['log']];
    }

    /**
     * Verifies the package and swaps the files in. Returns once the new files are in place; the update
     * is not complete until finish() ran. $context is stored with the state and handed back by finish().
     */
    public function stage(string $zipPath, string $sha256, string $signature, string $version, array $context = []): array
    {
        $this->log = [];

        if ($this->pending() !== null) {
            throw new RuntimeException('update_pending');
        }

        $this->reached('verify');

        if (! $this->verifier->verify($zipPath, $sha256, $signature)) {
            throw new RuntimeException('signature_invalid');
        }

        $this->note('signature verified');

        $id = date('Ymd-His').'-'.Str::random(6);
        $staging = $this->workDir.'/staging-'.$id;
        $backupFile = $this->workDir.'/backup-'.$id.'.zip';
        $dbBackup = $this->workDir.'/backup-'.$id.'.sql';

        File::ensureDirectoryExists($this->workDir);
        self::protectDirectory($this->workDir);

        try {
            $source = $this->extract($zipPath, $staging);
            $newManifest = $this->readManifest($source);

            if (($newManifest['version'] ?? null) !== $version) {
                throw new RuntimeException('version_mismatch');
            }

            $newFiles = array_keys($newManifest['files']);

            $oldManifest = $this->readManifest($this->root, false);
            $oldFiles = array_keys($oldManifest['files'] ?? []);
            $touched = array_values(array_unique([...$newFiles, ...$oldFiles]));

            $this->reached('backup');
            $this->backupFiles($touched, $backupFile);
            $this->note('code backup created');

            $hasDatabaseBackup = false;

            if ($this->database) {
                if ($this->database->backup($dbBackup)) {
                    $hasDatabaseBackup = true;
                    $this->note('database backup created');
                } elseif ($this->database->supported()) {
                    // Without a backup a failed migration could not be undone: stop before changing anything.
                    File::delete([$dbBackup, $backupFile]);
                    throw new RuntimeException('backup_failed');
                }
            }

            $state = [
                'format' => self::STATE_FORMAT,
                'phase' => self::PHASE_SWAPPING,
                'version' => $version,
                'backup' => $backupFile,
                'database' => $hasDatabaseBackup ? $dbBackup : null,
                'new_files' => $newFiles,
                'old_files' => $oldFiles,
                'started_at' => time(),
                'context' => $context,
            ];

            $this->writeState($state);
            $this->reached('extract');

            try {
                $this->swap($source, $newFiles, $oldFiles);

                if (! @copy($source.'/'.self::MANIFEST, $this->root.'/'.self::MANIFEST)) {
                    throw new RuntimeException('write_failed: '.self::MANIFEST);
                }

                is_file($source.'/'.self::MANIFEST_SIGNATURE)
                    ? @copy($source.'/'.self::MANIFEST_SIGNATURE, $this->root.'/'.self::MANIFEST_SIGNATURE)
                    : File::delete($this->root.'/'.self::MANIFEST_SIGNATURE);

                $this->note('files replaced');
            } catch (Throwable $e) {
                $this->note('failed: '.$e->getMessage());
                $this->rollback($state, false);

                throw new RuntimeException('rolled_back: '.$e->getMessage(), 0, $e);
            }

            $this->afterFilesChanged();
            $state['phase'] = self::PHASE_SWAPPED;
            $this->writeState($state);

            return ['backup' => $backupFile, 'log' => $this->log];
        } finally {
            File::deleteDirectory($staging);
        }
    }

    /**
     * Completes a staged update: runs the migrations and removes the state. When the state shows a request
     * died while swapping files or migrating, the update is rolled back instead ("rolled_back: interrupted").
     * Must not run while another process still works on the update (UpdateService holds a lock for that).
     */
    public function finish(): array
    {
        $state = $this->pending() ?? throw new RuntimeException('no_pending_update');
        $this->log = array_values(array_filter((array) ($state['log'] ?? []), 'is_string'));

        if (($state['phase'] ?? null) !== self::PHASE_SWAPPED) {
            $this->note('interrupted while '.($state['phase'] ?? 'unknown'));
            $migrating = ($state['phase'] ?? null) === self::PHASE_MIGRATING;
            $fresh = time() - (int) ($state['migrating_at'] ?? 0) <= self::RESTORE_WINDOW;

            if ($migrating && ! $fresh) {
                $this->note('database not restored: the snapshot is older than '.intdiv(self::RESTORE_WINDOW, 60).' minutes and would undo later changes; it is kept at '.($state['database'] ?? ''));
            }

            $this->rollback($state, $migrating && $fresh, keepDatabaseBackup: $migrating && ! $fresh);

            throw new RuntimeException('rolled_back: interrupted');
        }

        $this->reached('migrate');

        // finish() can run long after stage() (a closed tab, a failed redirect), and the site keeps
        // working in between. Take the database backup again right before migrating, so a rollback
        // only undoes the migrations, not role changes, password resets or orders made meanwhile.
        if ($this->database && ! empty($state['database'])) {
            $dbBackup = (string) $state['database'];
            $fresh = $dbBackup.'.tmp';

            if (! $this->database->backup($fresh) || ! @rename($fresh, $dbBackup)) {
                File::delete($fresh);
                $this->note('failed: database backup before migrating');
                // Nothing was migrated yet, so only the files go back; the database stays as it is.
                $this->rollback($state, false);

                throw new RuntimeException('rolled_back: backup_failed');
            }

            $this->note('database backup refreshed');
        }

        $state['phase'] = self::PHASE_MIGRATING;
        $state['migrating_at'] = time();
        $this->writeState($state);

        try {
            ($this->migrate)();
            $this->note('database migrated');
        } catch (Throwable $e) {
            $this->note('failed: '.$e->getMessage());
            $this->rollback($state, true);

            throw new RuntimeException('rolled_back: '.$e->getMessage(), 0, $e);
        }

        if ($this->verify !== null) {
            $this->reached('health');
            self::resetOpcache();
            $failures = array_values(array_filter((array) ($this->verify)(), 'is_string'));

            if ($failures !== []) {
                $this->note('failed: health check ('.implode('; ', $failures).')');
                $this->rollback($state, true);
                self::resetOpcache();

                throw new RuntimeException('rolled_back: health_check');
            }

            $this->note('health check passed');
        }

        if (! empty($state['database'])) {
            File::delete((string) $state['database']);
        }

        $this->deleteState();

        return [
            'backup' => (string) $state['backup'],
            'log' => $this->log,
            'version' => (string) ($state['version'] ?? ''),
            'context' => (array) ($state['context'] ?? []),
        ];
    }

    /** The state of an update that was staged but not finished (or died half-way), else null. */
    public function pending(): ?array
    {
        $file = $this->statePath();

        if (! is_file($file)) {
            return null;
        }

        $state = json_decode((string) @file_get_contents($file), true);

        if (! is_array($state) || ! isset($state['phase'], $state['backup']) || ! is_array($state['new_files'] ?? null) || ! is_array($state['old_files'] ?? null)) {
            // Unreadable: nothing can be resumed from it; keep it aside for support and move on.
            @rename($file, $file.'.invalid-'.time());

            return null;
        }

        return $state;
    }

    public function statePath(): string
    {
        return $this->workDir.'/'.self::STATE;
    }

    public function log(): array
    {
        return $this->log;
    }

    public static function isPreserved(string $path): bool
    {
        foreach (self::PRESERVE as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Drops compiled PHP so the next request loads the files now on disk (also with validate_timestamps=0). */
    public static function resetOpcache(): void
    {
        clearstatcache(true);

        if (function_exists('opcache_reset')) {
            try {
                @opcache_reset();
            } catch (Throwable) {
                // opcache.restrict_api can forbid it; nothing more can be done from PHP.
            }
        }
    }

    /** Puts the old files (and, after migrations started, the old database) back and removes the state. */
    private function rollback(array $state, bool $restoreDatabase, bool $keepDatabaseBackup = false): void
    {
        $failure = null;

        try {
            $this->restore((string) $state['backup'], (array) $state['new_files'], (array) $state['old_files']);
        } catch (Throwable $e) {
            $failure = $e;
            $this->note('file restore failed: '.$e->getMessage());
        }

        $dbBackup = (string) ($state['database'] ?? '');

        if ($restoreDatabase && $dbBackup !== '' && is_file($dbBackup)) {
            try {
                $this->database?->restore($dbBackup);
                $this->note('database restored');
            } catch (Throwable $e) {
                $failure ??= $e;
                $this->note('database restore failed: '.$e->getMessage());
            }
        }

        $this->afterFilesChanged();

        if ($failure) {
            // Keep the backups for a manual restore, but drop the state so the site is not stuck on it.
            $this->deleteState();

            throw new RuntimeException('rollback_failed: '.$failure->getMessage(), 0, $failure);
        }

        if ($dbBackup !== '' && ! $keepDatabaseBackup) {
            File::delete($dbBackup);
        }

        $this->deleteState();
    }

    private function reached(string $step): void
    {
        if ($this->progress) {
            try {
                ($this->progress)($step);
            } catch (Throwable) {
            }
        }
    }

    private function afterFilesChanged(): void
    {
        // Cached config/routes/providers from the old version would be loaded by the next request.
        foreach (File::glob($this->root.'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }

        self::resetOpcache();
    }

    private function writeState(array $state): void
    {
        $state['log'] = $this->log;
        $state['updated_at'] = time();
        $file = $this->statePath();
        $tmp = $file.'.tmp';
        $json = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) !== strlen($json) || ! @rename($tmp, $file)) {
            @unlink($tmp);

            throw new RuntimeException('state_write_failed');
        }
    }

    private function deleteState(): void
    {
        @unlink($this->statePath());
    }

    private function extract(string $zipPath, string $staging): string
    {
        $zip = new \ZipArchive;

        if ($zip->open($zipPath, \ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('zip_invalid');
        }

        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('zip_invalid');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if ($name === '' || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || preg_match('/^[a-zA-Z]:/', $name)) {
                    throw new RuntimeException('zip_unsafe');
                }
            }

            File::ensureDirectoryExists($staging);

            if (! $zip->extractTo($staging)) {
                throw new RuntimeException('zip_invalid');
            }
        } finally {
            $zip->close();
        }

        $dirs = File::directories($staging);
        $root = is_file($staging.'/'.self::MANIFEST) ? $staging : (count($dirs) === 1 && is_file($dirs[0].'/'.self::MANIFEST) ? $dirs[0] : null);

        if ($root === null) {
            throw new RuntimeException('manifest_missing');
        }

        if (is_file($root.'/plugin.json') || is_file($root.'/theme.json')) {
            throw new RuntimeException('zip_unsafe');
        }

        return $root;
    }

    private function readManifest(string $dir, bool $required = true): array
    {
        $file = $dir.'/'.self::MANIFEST;

        if (! is_file($file)) {
            if ($required) {
                throw new RuntimeException('manifest_missing');
            }

            return [];
        }

        $data = json_decode((string) file_get_contents($file), true);

        if (! is_array($data) || ! is_array($data['files'] ?? null)) {
            throw new RuntimeException('manifest_invalid');
        }

        foreach (array_keys($data['files']) as $path) {
            if (! is_string($path) || str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, '\\')) {
                throw new RuntimeException('manifest_invalid');
            }
        }

        return $data;
    }

    private function backupFiles(array $paths, string $backupFile): void
    {
        $zip = new \ZipArchive;

        if ($zip->open($backupFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('backup_failed');
        }

        $zip->addFromString('.qalam-backup', date('c'));

        foreach ($paths as $path) {
            $full = $this->root.'/'.$path;

            if (! self::isPreserved($path) && is_file($full)) {
                $zip->addFile($full, $path);
            }
        }

        if (is_file($this->root.'/'.self::MANIFEST_SIGNATURE)) {
            $zip->addFile($this->root.'/'.self::MANIFEST_SIGNATURE, self::MANIFEST_SIGNATURE);
        }

        if (is_file($this->root.'/'.self::MANIFEST)) {
            $zip->addFile($this->root.'/'.self::MANIFEST, self::MANIFEST);
        }

        if (! $zip->close()) {
            throw new RuntimeException('backup_failed');
        }

        @chmod($backupFile, 0600);
    }

    /**
     * Backups hold the site's code and database: only the site's own user may read them, and the web
     * server refuses them even when the document root is the Qalam folder itself.
     */
    public static function protectDirectory(string $directory): void
    {
        @chmod($directory, 0700);

        if (! is_file($directory.'/.htaccess')) {
            @file_put_contents($directory.'/.htaccess', "Require all denied\nDeny from all\n");
        }
    }

    /**
     * The order the new files go in, so a request that runs while the files are swapped sees as little
     * mixed code as possible: files the old version does not have first (no old code refers to them),
     * then Composer's autoloader (from then on every new class can be found), then the changed files.
     */
    public static function swapOrder(array $newFiles, array $oldFiles): array
    {
        $old = array_flip($oldFiles);
        $added = $autoload = $changed = [];

        foreach ($newFiles as $path) {
            if (! isset($old[$path])) {
                $added[] = $path;
            } elseif (str_starts_with($path, 'vendor/composer/')) {
                $autoload[] = $path;
            } else {
                $changed[] = $path;
            }
        }

        return [...$added, ...$autoload, ...$changed];
    }

    private function swap(string $source, array $newFiles, array $oldFiles): void
    {
        foreach (self::swapOrder($newFiles, $oldFiles) as $path) {
            if (self::isPreserved($path)) {
                continue;
            }

            $target = $this->root.'/'.$path;
            $partial = $target.'.qalam-new';
            File::ensureDirectoryExists(dirname($target));

            if (! @copy($source.'/'.$path, $partial) || ! @rename($partial, $target)) {
                @unlink($partial);

                throw new RuntimeException('write_failed: '.$path);
            }
        }

        foreach (array_diff($oldFiles, $newFiles) as $path) {
            if (! self::isPreserved($path)) {
                File::delete($this->root.'/'.$path);
                $this->removeEmptyParents($path);
            }
        }
    }

    /** A folder whose last file the new version no longer ships (e.g. a sample plugin) goes too. */
    private function removeEmptyParents(string $path): void
    {
        $dir = dirname($path);

        while (str_contains($dir, '/') && ! self::isPreserved($dir.'/') && is_dir($this->root.'/'.$dir) && (scandir($this->root.'/'.$dir) ?: []) === ['.', '..']) {
            @rmdir($this->root.'/'.$dir);
            $dir = dirname($dir);
        }
    }

    private function restore(string $backupFile, array $newFiles, array $oldFiles): void
    {
        foreach (array_diff($newFiles, $oldFiles) as $path) {
            if (! self::isPreserved($path)) {
                File::delete($this->root.'/'.$path);
            }
        }

        $zip = new \ZipArchive;

        if ($zip->open($backupFile) !== true) {
            throw new RuntimeException('backup_unreadable');
        }

        $names = [];
        $failed = [];

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $names[] = $name;

                if ($name === '.qalam-backup' || str_contains($name, '..')) {
                    continue;
                }

                $target = $this->root.'/'.$name;
                File::ensureDirectoryExists(dirname($target));
                $contents = $zip->getFromIndex($i);

                if ($contents === false || @file_put_contents($target, $contents) !== strlen($contents)) {
                    $failed[] = $name;
                }
            }
        } finally {
            $zip->close();
        }

        if (! in_array(self::MANIFEST, $names, true)) {
            File::delete($this->root.'/'.self::MANIFEST);
        }

        if (! in_array(self::MANIFEST_SIGNATURE, $names, true)) {
            File::delete($this->root.'/'.self::MANIFEST_SIGNATURE);
        }

        if ($failed !== []) {
            throw new RuntimeException('write_failed: '.implode(', ', array_slice($failed, 0, 5)));
        }

        $this->note('files restored');
    }

    private function note(string $message): void
    {
        $this->log[] = '['.date('H:i:s').'] '.$message;
    }
}
