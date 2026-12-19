<?php

declare(strict_types=1);

namespace App\Core\Users;

use App\Core\Settings\Settings;
use Spatie\Permission\Models\Role;

/**
 * Public sign-up (Settings > Sign-up): when it is on, anyone can create an account from the admin sign-in
 * page and gets the chosen role once their email is verified. A role that can run the site is never offered.
 */
final class Registration
{
    public const DEFAULT_ROLE = 'contributor';

    /** Permissions that make a role unsafe to hand out to strangers. */
    private const CONTROL = ['users.manage', 'settings.manage', 'plugins.manage', 'themes.manage', 'updates.manage'];

    public static function enabled(): bool
    {
        return (bool) rescue(fn () => app(Settings::class)->get('users.registration', false), false, false);
    }

    /** @return array<string, string> role name => label, for the roles a new account may get */
    public static function roles(): array
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->where('name', '!=', 'admin')
            ->whereHas('permissions', fn ($q) => $q->where('name', 'access admin'))
            ->whereDoesntHave('permissions', fn ($q) => $q->whereIn('name', self::CONTROL))
            ->orderBy('id')
            ->pluck('name')
            ->mapWithKeys(fn (string $name) => [$name => Roles::label($name)])
            ->all();
    }

    public static function defaultRole(): ?string
    {
        $roles = self::roles();
        $chosen = (string) app(Settings::class)->get('users.default_role', self::DEFAULT_ROLE);

        return isset($roles[$chosen]) ? $chosen : (isset($roles[self::DEFAULT_ROLE]) ? self::DEFAULT_ROLE : null);
    }
}
