<?php

declare(strict_types=1);

namespace App\Core\Users;

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\Hooks;

/** Names shown for roles: the built-in ones from the language files, custom ones as the admin typed them. */
final class Roles
{
    public const BUILT_IN = ['admin', 'editor', 'author', 'contributor'];

    public const KEY = 'roles.labels';

    public static function label(string $name, ?string $locale = null): string
    {
        if (in_array($name, self::BUILT_IN, true)) {
            return __('admin.roles.'.$name, [], $locale);
        }

        $labels = (array) (app(Settings::class)->get(self::KEY, [])[$name] ?? []);
        $locale ??= app()->getLocale();

        return (string) (($labels[$locale] ?? '') ?: ($labels['ar'] ?? '') ?: ($labels['en'] ?? '') ?: $name);
    }

    public static function labels(string $name): array
    {
        return (array) (app(Settings::class)->get(self::KEY, [])[$name] ?? []);
    }

    public static function saveLabels(string $name, array $labels): void
    {
        $all = (array) app(Settings::class)->get(self::KEY, []);
        $all[$name] = ['ar' => trim((string) ($labels['ar'] ?? '')), 'en' => trim((string) ($labels['en'] ?? ''))];
        app(Settings::class)->set(self::KEY, $all);
    }

    public static function announceChange(User $user, array $before): void
    {
        $after = $user->roles()->pluck('name')->all();
        $removed = array_values(array_diff($before, $after));
        $added = array_values(array_diff($after, $before));

        if ($removed !== []) {
            Hooks::doAction('user.role.detached', $user, $removed);
        }

        if ($added !== []) {
            Hooks::doAction('user.role.attached', $user, $added);
        }
    }

    public static function forget(string $name): void
    {
        $all = (array) app(Settings::class)->get(self::KEY, []);
        unset($all[$name]);
        app(Settings::class)->set(self::KEY, $all);
    }

    /** Permissions by area for the editor: the first part of the name ("posts.create" -> posts). */
    public static function permissionGroups(): array
    {
        $groups = [];

        foreach (\Spatie\Permission\Models\Permission::query()->where('guard_name', 'web')->orderBy('id')->pluck('name') as $permission) {
            $area = str_contains($permission, '.') ? explode('.', $permission)[0] : 'general';
            $groups[$area][$permission] = self::permissionLabel($permission);
        }

        return isset($groups['general']) ? ['general' => $groups['general']] + $groups : $groups;
    }

    public static function permissionLabel(string $permission): string
    {
        $key = 'permissions.'.str_replace(['.', ' '], '_', $permission);

        return trans()->has($key) ? __($key) : $permission;
    }

    public static function areaLabel(string $area): string
    {
        return trans()->has('permissions.areas.'.$area) ? __('permissions.areas.'.$area) : $area;
    }
}
