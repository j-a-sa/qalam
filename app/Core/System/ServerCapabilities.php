<?php

declare(strict_types=1);

namespace App\Core\System;

/**
 * What the PHP setup allows, for features that depend on functions shared hosts often disable.
 */
class ServerCapabilities
{
    /** Test override for procOpenAvailable(). */
    private static ?bool $procOpen = null;

    /** Whether a function exists and is not listed in disable_functions. */
    public static function functionAvailable(string $function, ?string $disabledFunctions = null): bool
    {
        if (! function_exists($function)) {
            return false;
        }

        $disabled = array_filter(array_map(
            fn (string $name) => strtolower(trim($name)),
            explode(',', $disabledFunctions ?? (string) ini_get('disable_functions')),
        ));

        return ! in_array(strtolower($function), $disabled, true);
    }

    /** The "Server sendmail" mailer starts the sendmail binary through proc_open. */
    public static function procOpenAvailable(): bool
    {
        return self::$procOpen ?? self::functionAvailable('proc_open');
    }

    /** The local search index (TNTSearch) is an SQLite file. */
    public static function sqliteAvailable(): bool
    {
        return extension_loaded('pdo_sqlite') && in_array('sqlite', \PDO::getAvailableDrivers(), true);
    }

    /** Redis needs the phpredis extension and a server address (REDIS_HOST). */
    public static function redisAvailable(): bool
    {
        return extension_loaded('redis') && (bool) config('qalam.object_cache.redis');
    }

    /** APCu is shared by the web server's PHP processes only; the command line has its own, empty copy. */
    public static function apcuAvailable(): bool
    {
        return extension_loaded('apcu') && function_exists('apcu_enabled') && apcu_enabled() && PHP_SAPI !== 'cli';
    }

    public static function brotliAvailable(): bool
    {
        return function_exists('brotli_compress');
    }

    public static function gzipAvailable(): bool
    {
        return function_exists('gzencode');
    }

    /** Lets a request send its answer and keep working, e.g. to refresh a page cache copy after serving it. */
    public static function finishRequestAvailable(): bool
    {
        return self::functionAvailable('fastcgi_finish_request');
    }

    /** For tests: pretend proc_open is (un)available; null restores the real check. */
    public static function fakeProcOpen(?bool $available): void
    {
        self::$procOpen = $available;
    }
}
