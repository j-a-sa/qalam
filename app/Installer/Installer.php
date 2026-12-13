<?php

declare(strict_types=1);

namespace App\Installer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class Installer
{
    /** Database connections that could not be reached during this request (avoids re-trying a dead server). */
    private static array $unreachable = [];

    /** Seconds after which an installing.json left behind no longer keeps an installed site's installer open. */
    public const PROGRESS_TTL = 86400;

    private const NO_DATABASE = 'none';

    private const UNREACHABLE = 'unreachable';

    private const NO_ADMIN = 'no-admin';

    private const HAS_ADMIN = 'admin';

    public static function isInstalled(): bool
    {
        if (filter_var(config('qalam.force_installed'), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        if (is_file(config('qalam.installed_marker'))) {
            return true;
        }

        // The marker can go missing (a lost storage folder, a bad backup restore). A database that
        // already has an administrator is an installed site: never re-open the installer for it,
        // or anyone could walk through it again. The wizard itself creates the administrator
        // before the last step, so an install that is still in progress is excluded (unless its
        // progress marker is older than a day: an abandoned marker must not re-open the installer).
        $state = self::administratorState();

        if ($state === self::UNREACHABLE) {
            // A database is configured but can't be reached right now: it may well hold a live site,
            // so fail closed rather than hand the installer (and the site) to whoever comes first.
            return true;
        }

        if ($state === self::HAS_ADMIN && ! self::installInProgress()) {
            try {
                self::markInstalled();
            } catch (Throwable $e) {
                report($e);
            }

            return true;
        }

        return false;
    }

    /**
     * True when isInstalled() only answered "installed" because the configured database is unreachable
     * and there is no installed marker: RedirectIfInstalled answers 503 instead of opening the installer.
     */
    public static function failedClosed(): bool
    {
        return ! filter_var(config('qalam.force_installed'), FILTER_VALIDATE_BOOLEAN)
            && ! is_file(config('qalam.installed_marker'))
            && self::administratorState() === self::UNREACHABLE;
    }

    /** An installing.json younger than PROGRESS_TTL seconds. */
    private static function installInProgress(): bool
    {
        $mtime = @filemtime(self::progressMarker());

        return $mtime !== false && $mtime >= time() - self::PROGRESS_TTL;
    }

    /** Switches on the core modules a new site starts with (security, cache, SMTP, SEO); used by the web and command-line installers. */
    public static function createDefaultMenu(string $locale): void
    {
        if (\App\Models\Menu::query()->where('location', 'primary')->where('locale', $locale)->exists()) {
            return;
        }

        $menu = \App\Models\Menu::query()->create([
            'name' => trans('installer.menu.name', [], $locale),
            'location' => 'primary',
            'locale' => $locale,
        ]);

        $menu->items()->create([
            'sort' => 0,
            'type' => 'custom',
            'label' => trans('installer.menu.home', [], $locale),
            'url' => '/',
        ]);
    }

    public static function activateCoreModules(): void
    {
        $plugins = app(\App\Plugins\PluginManager::class);
        $plugins->refresh();

        foreach ((array) config('qalam.core_modules_on_install', []) as $slug) {
            try {
                if ($plugins->manifest((string) $slug) && ! $plugins->isActive((string) $slug)) {
                    $plugins->activate((string) $slug);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public static function markInstalled(): void
    {
        $marker = config('qalam.installed_marker');

        File::ensureDirectoryExists(dirname($marker));

        File::put($marker, json_encode([
            'version' => config('qalam.version'),
            'installed_at' => now('UTC')->toIso8601String(),
        ], JSON_PRETTY_PRINT));

        File::delete(self::progressMarker());
        \App\Core\Media\UploadsFolder::protect();
    }

    /** Called by the wizard just before it creates the administrator; removed by markInstalled(). */
    public static function markInProgress(): string
    {
        $token = Str::random(40);

        File::ensureDirectoryExists(dirname(self::progressMarker()));
        File::put(self::progressMarker(), json_encode([
            'started_at' => now('UTC')->toIso8601String(),
            'owner' => hash('sha256', $token),
        ]));

        return $token;
    }

    public static function allows(?string $token): bool
    {
        if (self::administratorState() !== self::HAS_ADMIN || ! self::installInProgress()) {
            return true;
        }

        $owner = json_decode((string) @file_get_contents(self::progressMarker()), true)['owner'] ?? null;

        return is_string($owner) && is_string($token) && $token !== '' && hash_equals($owner, hash('sha256', $token));
    }

    private static function progressMarker(): string
    {
        return dirname(config('qalam.installed_marker')).'/installing.json';
    }

    /** @return self::NO_DATABASE|self::UNREACHABLE|self::NO_ADMIN|self::HAS_ADMIN */
    private static function administratorState(): string
    {
        $connection = (string) config('database.default');
        $settings = (array) config("database.connections.{$connection}", []);

        // A fresh copy has no database configured yet; don't even try to connect.
        if (blank($settings['database'] ?? null)) {
            return self::NO_DATABASE;
        }

        $key = $connection.'|'.($settings['host'] ?? '').'|'.$settings['database'];

        if (isset(self::$unreachable[$key])) {
            return self::UNREACHABLE;
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            self::$unreachable[$key] = true;

            return self::UNREACHABLE;
        }

        try {
            if (! Schema::hasTable('users') || ! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
                return self::NO_ADMIN;
            }

            return DB::table('users')
                ->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', 'admin')
                ->exists() ? self::HAS_ADMIN : self::NO_ADMIN;
        } catch (Throwable) {
            // Connected, but the admin check itself failed (locked or damaged table, missing
            // privileges, connection lost mid-query). We cannot tell whether the site is
            // installed, so fail closed instead of reopening the anonymous installer.
            return self::UNREACHABLE;
        }
    }
}
