<?php

declare(strict_types=1);

namespace App\Demo;

use App\Core\Cache\PageCache;
use App\Updater\DatabaseBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * A full picture of the demo site: the database plus the folders visitors can change
 * (installed plugins and themes, published theme assets, uploads, and the private local
 * disk where plugins such as downloads keep their files). The nightly reset restores it,
 * undoing settings, theme, plugin, user, content and file changes alike.
 */
class DemoSnapshot
{
    public const FOLDERS = ['plugins', 'themes', 'public/themes', 'public/uploads', 'storage/app/private'];

    public function __construct(
        private readonly DatabaseBackup $database,
        private readonly ?string $root = null,
        private readonly ?string $directory = null,
    ) {}

    public function directory(): string
    {
        return $this->directory ?? storage_path('app/qalam/demo-snapshot');
    }

    private function path(string $relative): string
    {
        return ($this->root ?? base_path()).'/'.$relative;
    }

    public function exists(): bool
    {
        return is_file($this->directory().'/database.sql') && is_file($this->directory().'/files.zip');
    }

    public function take(): void
    {
        File::ensureDirectoryExists($this->directory());
        $sql = $this->directory().'/database.sql.tmp';
        $zipFile = $this->directory().'/files.zip.tmp';

        if (! $this->database->backup($sql)) {
            File::delete($sql);
            throw new RuntimeException('The database could not be saved for the demo snapshot.');
        }

        $zip = new ZipArchive;
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('.demo-snapshot', date('c'));

        foreach (self::FOLDERS as $folder) {
            $root = $this->path($folder);

            if (! is_dir($root)) {
                continue;
            }

            foreach (File::allFiles($root, true) as $file) {
                $zip->addFile($file->getPathname(), $folder.'/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('The demo snapshot files could not be written.');
        }

        rename($sql, $this->directory().'/database.sql');
        rename($zipFile, $this->directory().'/files.zip');
    }

    /** The nightly reset and a visitor's site switch never restore at the same time: the second waits for the first. */
    public function restore(): void
    {
        Cache::lock('qalam.demo-restore', 1800)->block(900, fn () => $this->restoreNow());
    }

    private function restoreNow(): void
    {
        if (! $this->exists()) {
            throw new RuntimeException('There is no demo snapshot. Run: php artisan qalam:demo --snapshot');
        }

        // Finish any swap an earlier, interrupted run left half-done, so no folder stays missing.
        $this->recoverInterruptedSwap();

        // Slow part first, away from the live folders: if this is cut off, nothing visible has changed.
        try {
            $staging = $this->stageFolders($this->directory().'/files.zip');
        } catch (\Throwable $e) {
            File::deleteDirectory($this->workPath(''));

            throw $e;
        }

        $this->restoreDatabase($this->directory().'/database.sql');
        $this->swapFolders($staging);

        if ($this->root === null) {
            File::delete(storage_path('app/qalam/plugin-failures.json'));
            File::deleteDirectory(storage_path('framework/twig'));
            File::deleteDirectory(storage_path('app/qalam/previous'));
        }

        Cache::flush();
        app(PageCache::class)->flush();

        try {
            Artisan::call('view:clear');
        } catch (\Throwable) {
        }
    }

    private function restoreDatabase(string $file): void
    {
        $connection = DB::connection();

        // Tables created after the snapshot (by a plugin a visitor installed) would block that
        // plugin's migrations next time, so they are dropped before the dump is replayed.
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            preg_match_all('/^DROP TABLE IF EXISTS `([^`]+)`;--q$/m', (string) file_get_contents($file), $m);
            $keep = array_flip($m[1]);
            $pdo = $connection->getPdo();
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

            foreach ($pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM) as [$table]) {
                if (! isset($keep[$table])) {
                    $pdo->exec('DROP TABLE `'.str_replace('`', '', $table).'`');
                }
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }

        $this->database->restore($file);
    }

    /** Staging and retired copies live next to the site so swaps are same-filesystem renames. */
    private function workPath(string $kind): string
    {
        return $this->path('.demo-restore/'.$kind);
    }

    /** Unpacks the snapshot into a fresh staging folder and checks every file arrived. */
    private function stageFolders(string $file): string
    {
        $staging = $this->workPath('staging');
        File::deleteDirectory($staging);
        File::ensureDirectoryExists($staging);

        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The demo snapshot files could not be read.');
        }

        $expected = 0;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if ($name === '.demo-snapshot' || str_contains($name, '..') || str_ends_with($name, '/')) {
                    continue;
                }

                $target = $staging.'/'.$name;
                File::ensureDirectoryExists(dirname($target));

                if (! $this->linkUnchanged($zip, $i, $name, $target) && file_put_contents($target, $zip->getFromIndex($i)) === false) {
                    throw new RuntimeException('Could not unpack '.$name.' from the demo snapshot.');
                }

                $expected++;
            }
        } finally {
            $zip->close();
        }

        $written = count(File::allFiles($staging, true));

        if ($written !== $expected) {
            throw new RuntimeException("The demo snapshot unpacked {$written} of {$expected} files.");
        }

        foreach (self::FOLDERS as $folder) {
            File::ensureDirectoryExists($staging.'/'.$folder);
        }

        return $staging;
    }

    /**
     * A file visitors left untouched is hard-linked from the live folder instead of written again: most
     * of a restore is then links, not writes, and a host that refuses to write some file (a malware
     * scanner's false alarm) no longer stops the restore as long as that file is unchanged.
     */
    private function linkUnchanged(ZipArchive $zip, int $index, string $name, string $target): bool
    {
        $live = $this->path($name);
        $stat = $zip->statIndex($index);

        if ($stat === false || ! is_file($live) || is_link($live) || filesize($live) !== $stat['size']) {
            return false;
        }

        if (hash_file('crc32b', $live) !== sprintf('%08x', $stat['crc'] & 0xFFFFFFFF)) {
            return false;
        }

        return @link($live, $target);
    }

    /** Swaps each live folder for its staged copy with renames, then removes the old copies. */
    private function swapFolders(string $staging): void
    {
        $retired = $this->workPath('retired');
        File::deleteDirectory($retired);

        foreach (self::FOLDERS as $folder) {
            $live = $this->path($folder);
            $old = $retired.'/'.$folder;
            File::ensureDirectoryExists(dirname($old));
            File::ensureDirectoryExists(dirname($live));

            if (is_dir($live) && ! rename($live, $old)) {
                throw new RuntimeException("Could not move {$folder} aside.");
            }

            if (! rename($staging.'/'.$folder, $live)) {
                if (is_dir($old)) {
                    rename($old, $live);
                }

                throw new RuntimeException("Could not put the snapshot's {$folder} in place.");
            }
        }

        File::deleteDirectory($this->workPath(''));
    }

    /** After an interrupted swap a folder may sit only in the retired area: move it back. */
    private function recoverInterruptedSwap(): void
    {
        foreach (self::FOLDERS as $folder) {
            $old = $this->workPath('retired').'/'.$folder;

            if (! is_dir($this->path($folder)) && is_dir($old)) {
                File::ensureDirectoryExists(dirname($this->path($folder)));
                rename($old, $this->path($folder));
            }
        }

        File::deleteDirectory($this->workPath(''));
    }
}
