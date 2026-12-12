<?php

declare(strict_types=1);

namespace App\Core\System;

final class Container
{
    private static ?bool $fake = null;

    private static ?array $fakeMounts = null;

    private static ?bool $fakePreload = null;

    public static function detected(): bool
    {
        return self::$fake ?? (is_file('/.dockerenv') || (getenv('QALAM_VERSION') !== false && is_dir('/usr/src/qalam')));
    }

    /** OPcache preloading is on in this container, so updated core files only take full effect after a restart. */
    public static function preloading(): bool
    {
        if (self::$fakePreload !== null) {
            return self::$fakePreload;
        }

        return self::detected()
            && (string) ini_get('opcache.preload') !== ''
            && in_array(strtolower((string) getenv('QALAM_OPCACHE_PRELOAD')), ['1', 'on', 'true', 'yes'], true);
    }

    public static function fakePreload(?bool $preloading): void
    {
        self::$fakePreload = $preloading;
    }

    public static function isMounted(string $path): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');

        foreach (self::mounts() as $mount) {
            if ($mount === $path || ($mount !== '/' && str_starts_with($path.'/', rtrim($mount, '/').'/'))) {
                return true;
            }
        }

        return false;
    }

    public static function fake(?bool $detected, ?array $mounts = null): void
    {
        self::$fake = $detected;
        self::$fakeMounts = $mounts;
    }

    private static function mounts(): array
    {
        if (self::$fakeMounts !== null) {
            return self::$fakeMounts;
        }

        $raw = @file_get_contents('/proc/self/mountinfo');

        if ($raw === false) {
            return [];
        }

        $mounts = [];

        foreach (explode("\n", $raw) as $line) {
            $parts = explode(' ', $line);

            if (isset($parts[4]) && $parts[4] !== '/') {
                $mounts[] = str_replace('\040', ' ', $parts[4]);
            }
        }

        return $mounts;
    }
}
