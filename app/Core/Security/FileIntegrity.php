<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Audit\Audit;
use App\Releases\PublicKey;
use App\Releases\ReleaseVerifier;
use App\Updater\Updater;
use FilesystemIterator;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Compares Qalam's own files with the checksums shipped in the release (.qalam-manifest.json, signed by the
 * release key when .qalam-manifest.sig is present) and reports changed, missing and unknown files, plus any
 * PHP file in the upload folders. Plugins and themes are left out: they update on their own.
 */
final class FileIntegrity
{
    public const LIST_LIMIT = 200;

    private const DIRECTORIES = ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor'];

    private const SKIP = ['bootstrap/cache/', 'database/database.sqlite', 'public/uploads/', 'public/themes/', 'public/storage', 'public/hot', 'public/build/'];

    private const UPLOADS = ['public/uploads', 'storage/app'];

    private const RUNNABLE = '/\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh)$/i';

    public static function path(): string
    {
        return storage_path('app/qalam/integrity.json');
    }

    /** @return array{checked_at: string, status: string, version: ?string, signature: string, changed: list<string>, missing: list<string>, unknown: list<string>, suspicious: list<string>, counts: array<string, int>} */
    public static function check(?string $root = null, bool $save = true): array
    {
        $root = rtrim(str_replace('\\', '/', $root ?? base_path()), '/');
        $result = ['checked_at' => now()->toIso8601String(), 'status' => 'ok', 'version' => null, 'signature' => 'unsigned', 'changed' => [], 'missing' => [], 'unknown' => [], 'suspicious' => []];
        $manifestFile = $root.'/'.Updater::MANIFEST;
        $manifest = is_file($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;

        $result['suspicious'] = self::suspicious($root);

        if (! is_array($manifest) || ! is_array($manifest['files'] ?? null)) {
            $result['status'] = 'no_manifest';

            return self::finish($result, $save);
        }

        $result['version'] = is_string($manifest['version'] ?? null) ? $manifest['version'] : null;
        $result['signature'] = self::signature($root, $manifestFile);

        $expected = [];

        foreach ($manifest['files'] as $path => $hash) {
            if (is_string($path) && is_string($hash) && self::core($path)) {
                $expected[$path] = $hash;
            }
        }

        foreach ($expected as $path => $hash) {
            $file = $root.'/'.$path;

            if (! is_file($file)) {
                $result['missing'][] = $path;
            } elseif (! hash_equals($hash, (string) hash_file('sha256', $file))) {
                $result['changed'][] = $path;
            }
        }

        foreach (self::files($root) as $path) {
            if (! isset($expected[$path])) {
                $result['unknown'][] = $path;
            }
        }

        return self::finish($result, $save);
    }

    public static function last(): array
    {
        $data = json_decode((string) @file_get_contents(self::path()), true);

        return is_array($data) ? $data : [];
    }

    public static function problems(array $result): int
    {
        return array_sum(array_map(fn (string $kind) => (int) ($result['counts'][$kind] ?? count((array) ($result[$kind] ?? []))), ['changed', 'missing', 'unknown', 'suspicious']))
            + (($result['signature'] ?? null) === 'invalid' ? 1 : 0);
    }

    private static function finish(array $result, bool $save): array
    {
        foreach (['changed', 'missing', 'unknown', 'suspicious'] as $kind) {
            sort($result[$kind]);
            $result['counts'][$kind] = count($result[$kind]);
            $result[$kind] = array_slice($result[$kind], 0, self::LIST_LIMIT);
        }

        if ($result['status'] === 'ok' && (self::problems($result) > 0)) {
            $result['status'] = 'problems';
        }

        if ($save) {
            try {
                File::ensureDirectoryExists(dirname(self::path()));
                File::put(self::path(), (string) json_encode($result, JSON_UNESCAPED_SLASHES), true);
            } catch (Throwable $e) {
                report($e);
            }

            if ($result['status'] === 'problems') {
                Audit::record('security.integrity_problems', null, $result['counts'] + ['signature' => $result['signature']]);
            }
        }

        return $result;
    }

    private static function signature(string $root, string $manifestFile): string
    {
        $signatureFile = $root.'/'.Updater::MANIFEST_SIGNATURE;

        if (! is_file($signatureFile)) {
            return 'unsigned';
        }

        $verifier = app()->bound(ReleaseVerifier::class) ? app(ReleaseVerifier::class) : new ReleaseVerifier(PublicKey::BASE64);

        return $verifier->verify($manifestFile, (string) hash_file('sha256', $manifestFile), trim((string) file_get_contents($signatureFile))) ? 'valid' : 'invalid';
    }

    private static function core(string $path): bool
    {
        $top = explode('/', $path, 2)[0];

        if (! in_array($top, self::DIRECTORIES, true) && str_contains($path, '/')) {
            return false;
        }

        foreach (self::SKIP as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return false;
            }
        }

        return ! Updater::isPreserved($path) && $path !== Updater::MANIFEST && $path !== Updater::MANIFEST_SIGNATURE;
    }

    /** @return iterable<string> */
    private static function files(string $root): iterable
    {
        foreach (self::DIRECTORIES as $directory) {
            if (! is_dir($root.'/'.$directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                if ($file->isFile() && self::core($path)) {
                    yield $path;
                }
            }
        }

        foreach (new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS) as $file) {
            $name = $file->getFilename();

            if ($file->isFile() && str_ends_with($name, '.php') && self::core($name)) {
                yield $name;
            }
        }
    }

    /** @return list<string> scripts and server rules in folders that only hold uploads and data */
    private static function suspicious(string $root): array
    {
        $found = [];

        foreach (self::UPLOADS as $directory) {
            if (! is_dir($root.'/'.$directory)) {
                continue;
            }

            try {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

                foreach ($iterator as $file) {
                    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                    if ($file->isFile() && self::runnable($file->getFilename()) && ! self::ownStorage($path) && ! self::protective($file->getPathname())) {
                        $found[] = $path;
                    }

                    if (count($found) >= 500) {
                        break 2;
                    }
                }
            } catch (Throwable) {
            }
        }

        return $found;
    }

    private static function runnable(string $name): bool
    {
        $name = strtolower($name);

        return (bool) preg_match(self::RUNNABLE, $name) || in_array($name, ['.htaccess', '.user.ini'], true);
    }

    /** Qalam's own working folders: earlier plugin and theme versions kept for rolling back, and packages being installed. */
    private static function ownStorage(string $path): bool
    {
        foreach (['storage/app/qalam/previous/', 'storage/app/qalam/tmp/', 'storage/app/qalam-security/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** An .htaccess that only locks a folder down, like the ones Qalam writes: every line must be a known restriction. */
    public static function protective(string $file): bool
    {
        if (strtolower(basename($file)) !== '.htaccess' || ! is_file($file) || filesize($file) > 4096) {
            return false;
        }

        $allowed = '~^(Options( -[A-Za-z]+)+|</?IfModule( [\w.]+)?>|php_flag engine off|Remove(Handler|Type)( \.[a-z0-9]+)+|<FilesMatch "[^"]*">|</FilesMatch>|Require all denied|Deny from all|Order (deny,allow|allow,deny)|Header set X-Content-Type-Options "nosniff"|Header set Content-Security-Policy "[^"]*")$~';

        foreach (preg_split('/\R/', (string) @file_get_contents($file)) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '' && ! str_starts_with($line, '#') && ! preg_match($allowed, $line)) {
                return false;
            }
        }

        return true;
    }
}
