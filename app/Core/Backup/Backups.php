<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Core\Backup\Remote\Ftp;
use App\Core\Backup\Remote\Remote;
use App\Core\Backup\Remote\S3;
use App\Core\Backup\Remote\Sftp;
use App\Core\Cache\PageCache;
use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

final class Backups
{
    public static function directory(): string
    {
        $dir = storage_path('app/qalam-backups');
        File::ensureDirectoryExists($dir);
        @chmod($dir, 0700);

        if (! is_file($dir.'/.htaccess')) {
            File::put($dir.'/.htaccess', "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    /** The scheduled run: a failure is reported, mailed to administrators and shown on the Backups page. */
    public static function scheduled(): void
    {
        try {
            self::create('auto');
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function all(): array
    {
        return collect(File::files(self::directory()))
            ->filter(fn ($f) => self::validName($f->getFilename()))
            ->sortByDesc(fn ($f) => $f->getFilename())
            ->map(fn ($f) => ['name' => $f->getFilename(), 'size' => $f->getSize(), 'time' => $f->getMTime()])
            ->values()
            ->all();
    }

    public static function validName(string $name): bool
    {
        return (bool) preg_match('/^qalam-backup-\d{8}-\d{6}(-[a-z]+)?\.zip$/', $name);
    }

    public static function path(string $name): string
    {
        if (! self::validName($name) || ! is_file(self::directory().'/'.$name)) {
            throw new RuntimeException(__('backups.not_found'));
        }

        return self::directory().'/'.$name;
    }

    public const BUILT_IN = ['ftp', 'sftp', 's3'];

    /**
     * The remote storage the settings point to. FTP, SFTP and S3 are built in; plugins add others with the
     * `backups.remotes` filter (see remotes()). A remote whose plugin is off is an error, so the backup
     * status says so instead of silently keeping the copy on this server only.
     */
    public static function remote(?array $config = null): ?Remote
    {
        $config ??= BackupConfig::get();
        $key = (string) $config['remote'];

        if ($key === 'none' || $key === '') {
            return null;
        }

        $remote = match ($key) {
            'ftp' => new Ftp($config),
            'sftp' => new Sftp($config),
            's3' => new S3($config),
            default => isset(self::remotes()[$key]) ? (self::remotes()[$key]['make'])($config) : null,
        };

        if (! $remote instanceof Remote) {
            throw new RuntimeException(__('backups.remote_unavailable', ['remote' => $key]));
        }

        return $remote;
    }

    /**
     * Remote storage added by plugins: `key => ['label' => string, 'make' => Closure(array $config): Remote,
     * 'settings' => ?string url]`, from the `backups.remotes` filter. Keys are lower-case slugs and cannot
     * replace a built-in remote.
     *
     * @return array<string, array{label: string, make: Closure, settings: ?string}>
     */
    public static function remotes(): array
    {
        $remotes = [];

        try {
            $added = Hooks::applyFilters('backups.remotes', []);
        } catch (Throwable $e) {
            report($e);
            $added = [];
        }

        foreach (is_array($added) ? $added : [] as $key => $remote) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9-]{1,30}$/', $key) !== 1 || in_array($key, [...self::BUILT_IN, 'none'], true)
                || ! is_array($remote) || ! is_string($remote['label'] ?? null) || ! ($remote['make'] ?? null) instanceof Closure) {
                continue;
            }

            $remotes[$key] = ['label' => $remote['label'], 'make' => $remote['make'], 'settings' => is_string($remote['settings'] ?? null) ? $remote['settings'] : null];
        }

        return $remotes;
    }

    /**
     * A migration package always carries uploads, plugins and themes, so it can rebuild the site
     * on another installation with "Restore".
     */
    public static function create(string $label = '', ?string $protect = null, bool $migration = false): string
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $config = BackupConfig::get();

        if ($migration) {
            $config = array_replace($config, ['include_uploads' => true, 'include_extensions' => true]);
            $label = $label !== '' ? $label : 'migration';
        }
        $name = 'qalam-backup-'.now()->format('Ymd-His').($label !== '' ? '-'.preg_replace('/[^a-z]/', '', $label) : '').'.zip';
        $target = self::directory().'/'.$name;
        $work = storage_path('app/qalam-backups-work/'.uniqid());
        File::ensureDirectoryExists($work);
        @chmod($work, 0700);

        try {
            $rows = DatabaseDump::write($work.'/database.sql');
            $zip = new ZipArchive;

            if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException(__('backups.zip_failed'));
            }

            $zip->addFile($work.'/database.sql', 'database.sql');
            $files = 0;

            if ($config['include_uploads']) {
                $files += self::addDirectory($zip, Storage::disk('uploads')->path(''), 'uploads');
            }

            if ($config['include_extensions']) {
                $files += self::addDirectory($zip, base_path('plugins'), 'plugins');
                $files += self::addDirectory($zip, base_path('themes'), 'themes');
            }

            $zip->addFromString('manifest.json', json_encode([
                'format' => 1,
                'kind' => $migration ? 'migration' : 'backup',
                'qalam' => config('qalam.version'),
                'site' => url('/'),
                'install' => SiteIdentity::fingerprint(),
                'created_at' => now()->toIso8601String(),
                'driver' => \Illuminate\Support\Facades\DB::connection()->getDriverName(),
                'rows' => $rows,
                'files' => $files,
                'uploads' => (bool) $config['include_uploads'],
                'extensions' => (bool) $config['include_extensions'],
                'plugins' => $config['include_extensions'] ? self::slugs(base_path('plugins')) : [],
                'themes' => $config['include_extensions'] ? self::slugs(base_path('themes')) : [],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            if (! $zip->close()) {
                throw new RuntimeException(__('backups.zip_failed'));
            }

            @chmod($target, 0600);
            self::sign($target);
            self::prune((int) $config['keep_local'], $protect === null ? null : basename($protect));
            $message = __('backups.created_detail', ['rows' => $rows, 'files' => $files]);

            if ($remote = self::remote($config)) {
                try {
                    $remote->put($target, $name);
                    $old = array_slice(array_reverse($remote->list()), max(1, (int) $config['keep_remote']));

                    foreach ($old as $file) {
                        $remote->delete($file);
                    }

                    $message .= ' '.__('backups.sent_remote');
                } finally {
                    $remote->close();
                }
            }

            BackupConfig::save(['last_run' => now()->toIso8601String(), 'last_status' => 'ok', 'last_message' => $message]);

            return $name;
        } catch (Throwable $e) {
            BackupConfig::save(['last_run' => now()->toIso8601String(), 'last_status' => 'failed', 'last_message' => mb_substr($e->getMessage(), 0, 255)]);
            self::notifyFailure($e->getMessage());

            throw $e;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Restores an archive. Backups this site made carry a signature keyed from APP_KEY; anything
     * else (an archive edited on remote storage, from another site or made with another app key) is
     * refused unless the administrator explicitly marks it as trusted, because a restore replays
     * SQL and can write plugin code.
     */
    public static function restore(string $file, bool $trusted = false): array
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $zip = new ZipArchive;

        if ($zip->open($file) !== true || $zip->locateName('manifest.json') === false || $zip->locateName('database.sql') === false) {
            throw new RuntimeException(__('backups.invalid_backup'));
        }

        $signed = self::verified($zip);

        if (! $trusted && ! $signed) {
            $zip->close();

            throw new RuntimeException(__('backups.untrusted_backup'));
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true) ?: [];

        if (($manifest['driver'] ?? null) !== \Illuminate\Support\Facades\DB::connection()->getDriverName()) {
            $zip->close();

            throw new RuntimeException(__('backups.driver_mismatch'));
        }

        $work = storage_path('app/qalam-backups-work/'.uniqid());
        File::ensureDirectoryExists($work);

        try {
            if (! copy('zip://'.$file.'#database.sql', $work.'/database.sql')) {
                throw new RuntimeException(__('backups.invalid_backup'));
            }

            $site = url('/');
            $from = is_string($manifest['site'] ?? null) ? $manifest['site'] : '';
            $moved = $from !== '' && ! SiteMove::same($from, $site);
            $install = SiteIdentity::fingerprint();
            $identity = $moved || ! $signed || (is_string($manifest['install'] ?? null) && $install !== null && ! hash_equals($install, $manifest['install']))
                ? SiteIdentity::capture()
                : null;

            $status = array_intersect_key(BackupConfig::get(), array_flip(['last_run', 'last_status', 'last_message']));
            $statements = DatabaseDump::restore($work.'/database.sql');

            if ($identity !== null) {
                SiteIdentity::restore($identity);
            }

            BackupConfig::save($status);
            $files = 0;

            if (! empty($manifest['uploads'])) {
                $files += self::extract($zip, 'uploads', Storage::disk('uploads')->path(''));
            }

            // Code is only written back when the manifest says the backup includes
            // extensions, and only for the plugin/theme folders it lists.
            if (! empty($manifest['extensions'])) {
                foreach (['plugins' => base_path('plugins'), 'themes' => base_path('themes')] as $prefix => $destination) {
                    $files += self::extract($zip, $prefix, $destination, self::allowedSlugs($zip, $manifest, $prefix));
                }
            }

            $rewritten = $moved ? SiteMove::rewrite($from, $site) : ['posts' => 0, 'links' => 0, 'settings' => 0];
            self::clearCaches();

            return ['statements' => $statements, 'files' => $files, 'moved' => $moved, 'from' => $from, 'to' => $site, 'preserved' => $identity !== null] + $rewritten;
        } finally {
            $zip->close();
            File::deleteDirectory($work);
        }
    }

    /** Cached data, cached pages and compiled config, routes and views all describe the replaced site. */
    private static function clearCaches(): void
    {
        Cache::flush();
        app(PageCache::class)->flush();
        app(Settings::class)->flush();

        foreach (['config:clear', 'route:clear', 'view:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public const SIGNATURE = 'signature.json';

    /** True when the archive carries this site's signature over all of its other entries. */
    public static function verified(ZipArchive $zip): bool
    {
        $signature = json_decode((string) $zip->getFromName(self::SIGNATURE), true);

        return is_array($signature) && is_string($signature['hmac'] ?? null) && hash_equals(self::digest($zip), $signature['hmac']);
    }

    private static function sign(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('backups.zip_failed'));
        }

        $zip->addFromString(self::SIGNATURE, json_encode(['format' => 1, 'hmac' => self::digest($zip)]));

        if (! $zip->close()) {
            throw new RuntimeException(__('backups.zip_failed'));
        }
    }

    /** HMAC (key derived from APP_KEY) over every entry's name and contents, in name order. */
    private static function digest(ZipArchive $zip): string
    {
        $names = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);

            if ($name !== self::SIGNATURE && ! str_ends_with($name, '/')) {
                $names[] = $name;
            }
        }

        sort($names, SORT_STRING);
        $context = hash_init('sha256', HASH_HMAC, hash('sha256', 'qalam-backup-signature|'.config('app.key'), true));

        foreach ($names as $name) {
            hash_update($context, $name."\0");
            $stream = $zip->getStream($name);

            if ($stream) {
                hash_update_stream($context, $stream);
                fclose($stream);
            }

            hash_update($context, "\0");
        }

        return hash_final($context);
    }

    public static function delete(string $name): void
    {
        @unlink(self::path($name));
    }

    private static function addDirectory(ZipArchive $zip, string $source, string $prefix): int
    {
        $source = rtrim($source, '/\\');

        if (! is_dir($source)) {
            return 0;
        }

        $count = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $item) {
            if (! $item->isFile() || $item->isLink() || str_ends_with($item->getFilename(), '.qio-tmp')) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($source) + 1));
            $zip->addFile($item->getPathname(), $prefix.'/'.$relative);
            $count++;
        }

        return $count;
    }

    /** Top-level folder names of a directory that look like plugin/theme slugs. */
    private static function slugs(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        return collect(File::directories($directory))
            ->map(fn ($dir) => basename($dir))
            ->filter(fn ($slug) => self::validSlug($slug))
            ->sort()
            ->values()
            ->all();
    }

    private static function validSlug(mixed $slug): bool
    {
        return is_string($slug) && (bool) preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/i', $slug);
    }

    /** The slugs whose files may be extracted for "plugins" or "themes", as listed in the backup's manifest. */
    private static function allowedSlugs(ZipArchive $zip, array $manifest, string $prefix): array
    {
        return is_array($manifest[$prefix] ?? null) ? array_values(array_filter($manifest[$prefix], fn ($s) => self::validSlug($s))) : [];
    }

    private static function extract(ZipArchive $zip, string $prefix, string $destination, ?array $slugs = null): int
    {
        $count = 0;
        $destination = rtrim($destination, '/\\');

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if (! str_starts_with($entry, $prefix.'/') || str_ends_with($entry, '/')) {
                continue;
            }

            $relative = substr($entry, strlen($prefix) + 1);

            if ($relative === '' || str_contains($relative, '..') || str_contains($relative, '\\') || str_starts_with($relative, '/') || preg_match('~(^|/)\.(env|htaccess|htpasswd|user\.ini)$~i', $relative)) {
                continue;
            }

            // The uploads folder is public: a tampered backup (for example one fetched from a
            // compromised FTP server) must not be able to plant scripts there.
            if ($prefix === 'uploads' && preg_match('~\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|shtml)(\.|$)~i', $relative)) {
                continue;
            }

            // Plugins and themes: only files inside an allowed slug folder, never loose files.
            if ($slugs !== null && (! str_contains($relative, '/') || ! in_array(strstr($relative, '/', true), $slugs, true))) {
                continue;
            }

            $target = $destination.'/'.$relative;
            File::ensureDirectoryExists(dirname($target));
            $stream = $zip->getStream($entry);

            if ($stream) {
                $out = fopen($target, 'wb');
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);
                $count++;
            }
        }

        return $count;
    }

    private static function prune(int $keep, ?string $protect = null): void
    {
        foreach (array_slice(self::all(), max(1, $keep)) as $old) {
            if ($old['name'] === $protect) {
                continue;
            }

            @unlink(self::directory().'/'.$old['name']);
        }
    }

    private static function notifyFailure(string $error): void
    {
        if (! BackupConfig::get()['notify_failure']) {
            return;
        }

        $to = User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();

        if ($to === []) {
            return;
        }

        try {
            Mail::raw(__('backups.failure_mail', ['site' => url('/'), 'error' => $error]), fn ($m) => $m->to($to)->subject(__('backups.failure_subject')));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
