<?php

declare(strict_types=1);

namespace App\Plugins;

final class Hooks
{
    public static function action(string $hook, callable $callback, int $priority = 10): void
    {
        self::registry()->addAction($hook, $callback, $priority);
    }

    public static function doAction(string $hook, mixed ...$args): void
    {
        self::registry()->doAction($hook, ...$args);
    }

    public static function filter(string $hook, callable $callback, int $priority = 10): void
    {
        self::registry()->addFilter($hook, $callback, $priority);
    }

    public static function applyFilters(string $hook, mixed $value, mixed ...$args): mixed
    {
        return self::registry()->applyFilters($hook, $value, ...$args);
    }

    /** applyFilters() that ignores (and puts into safe mode) a plugin returning something other than $type. */
    public static function applyTypedFilters(string $type, string $hook, mixed $value, mixed ...$args): mixed
    {
        return self::registry()->applyTypedFilters($type, $hook, $value, ...$args);
    }

    public static function hasAction(string $hook): bool
    {
        return self::registry()->hasAction($hook);
    }

    public static function hasFilter(string $hook): bool
    {
        return self::registry()->hasFilter($hook);
    }

    public static function registry(): HookRegistry
    {
        return app(HookRegistry::class);
    }
}
