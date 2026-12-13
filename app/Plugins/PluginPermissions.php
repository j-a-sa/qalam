<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Core\Audit\Audit;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What a plugin says it needs ("permissions" in plugin.json), what the site owner was shown and accepted
 * at install or update, and what the plugin was seen doing without declaring it. Qalam cannot sandbox PHP,
 * so an undeclared use is not blocked: it is logged in the audit log and flagged on the plugins page.
 */
final class PluginPermissions
{
    public const KNOWN = ['db', 'http-outbound', 'filesystem', 'mail', 'api-routes', 'admin-pages', 'cron'];

    public const GRANTED = 'plugins.permissions';

    public const EXCEEDED = 'plugins.permissions_exceeded';

    private static array $seen = [];

    /** @return list<string> */
    public static function declared(PluginManifest|array $manifest): array
    {
        $data = $manifest instanceof PluginManifest ? $manifest->data : $manifest;
        $list = is_array($data['permissions'] ?? null) ? $data['permissions'] : [];

        return array_values(array_intersect(self::KNOWN, array_map('strval', $list)));
    }

    /** @return list<string> */
    public static function granted(string $slug): array
    {
        $all = app(Settings::class)->get(self::GRANTED, []);

        return is_array($all[$slug] ?? null) ? array_values(array_intersect(self::KNOWN, $all[$slug])) : [];
    }

    /** Records what the owner accepted; returns the permissions that are new since the last grant. */
    public static function grant(string $slug, array $permissions): array
    {
        $permissions = array_values(array_intersect(self::KNOWN, $permissions));
        $settings = app(Settings::class);
        $all = (array) $settings->get(self::GRANTED, []);
        $previous = is_array($all[$slug] ?? null) ? $all[$slug] : null;
        $added = array_values(array_diff($permissions, $previous ?? []));
        $all[$slug] = $permissions;
        $settings->set(self::GRANTED, $all);

        $exceeded = (array) $settings->get(self::EXCEEDED, []);

        if (isset($exceeded[$slug])) {
            $exceeded[$slug] = array_values(array_diff((array) $exceeded[$slug], $permissions));

            if ($exceeded[$slug] === []) {
                unset($exceeded[$slug]);
            }

            $settings->set(self::EXCEEDED, $exceeded);
        }

        if ($previous === null || $added !== [] || array_diff($previous, $permissions) !== []) {
            Audit::record('plugin.permissions_granted', 'plugin:'.$slug, ['permissions' => $permissions, 'added' => $added]);
        }

        return $previous === null ? [] : $added;
    }

    public static function forget(string $slug): void
    {
        $settings = app(Settings::class);

        foreach ([self::GRANTED, self::EXCEEDED] as $key) {
            $all = (array) $settings->get($key, []);

            if (isset($all[$slug])) {
                unset($all[$slug]);
                $settings->set($key, $all);
            }
        }
    }

    /** @return array<string, list<string>> */
    public static function exceeded(): array
    {
        $all = app(Settings::class)->get(self::EXCEEDED, []);
        $plugins = app(PluginManager::class);
        $result = [];

        foreach (is_array($all) ? $all : [] as $slug => $permissions) {
            $manifest = is_array($permissions) ? $plugins->manifest((string) $slug) : null;
            $left = $manifest === null ? [] : array_values(array_diff($permissions, self::declared($manifest)));

            if ($left !== []) {
                $result[$slug] = $left;
            }
        }

        return $result;
    }

    /** Notes that a plugin used something it did not declare. */
    public static function check(string $slug, string $permission, string $detail = ''): void
    {
        if (isset(self::$seen[$slug][$permission]) || PluginManager::isCoreModule($slug)) {
            return;
        }

        self::$seen[$slug][$permission] = true;

        try {
            $manifest = app(PluginManager::class)->manifest($slug);

            if ($manifest === null || in_array($permission, self::declared($manifest), true)) {
                return;
            }

            $settings = app(Settings::class);
            $all = (array) $settings->get(self::EXCEEDED, []);

            if (! in_array($permission, (array) ($all[$slug] ?? []), true)) {
                $all[$slug] = array_values(array_unique([...(array) ($all[$slug] ?? []), $permission]));
                $settings->set(self::EXCEEDED, $all);
            }

            if (Cache::add('qalam.plugin.exceeded.'.$slug.'.'.$permission, true, now()->addDay())) {
                Audit::record('plugin.permission_exceeded', 'plugin:'.$slug, array_filter(['permission' => $permission, 'detail' => mb_substr($detail, 0, 200)]));
                Hooks::doAction('plugin.permission_exceeded', $slug, $permission, $detail);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The plugin whose code is running now, found from the call stack (null for core code). */
    public static function caller(): ?string
    {
        $root = str_replace('\\', '/', base_path('plugins')).'/';

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
            $file = str_replace('\\', '/', (string) ($frame['file'] ?? ''));

            if (str_starts_with($file, $root)) {
                $slug = explode('/', substr($file, strlen($root)), 2)[0];

                return preg_match('/^[a-z0-9][a-z0-9\-]{1,63}$/', $slug) ? $slug : null;
            }
        }

        return null;
    }

    /** @param  list<string>  $permissions */
    public static function names(array $permissions): string
    {
        return implode(__('plugins.permissions.separator'), array_map(fn (string $p) => __('plugins.permissions.names.'.$p), $permissions));
    }

    /** The line shown after an install or update: what the plugin uses, and what an update newly asks for. */
    public static function summary(array $result): ?string
    {
        $permissions = (array) ($result['permissions'] ?? []);
        $added = (array) ($result['new_permissions'] ?? []);

        if ($added !== []) {
            return __('plugins.permissions.new', ['list' => self::names($added)]);
        }

        return $permissions === [] || ! empty($result['upgrade']) ? null : __('plugins.permissions.uses', ['list' => self::names($permissions)]);
    }

    public static function reset(): void
    {
        self::$seen = [];
    }
}
