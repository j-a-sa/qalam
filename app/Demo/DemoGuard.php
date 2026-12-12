<?php

declare(strict_types=1);

namespace App\Demo;

use App\Filament\Pages\ManageThemes;
use App\Filament\Pages\Plugins\ManagePlugins;
use App\Filament\Pages\Plugins\MarketConnection;
use App\Filament\Pages\Updates;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

use function Livewire\on;

/**
 * Limits for the public demo administrator.
 *
 * The demo admin may do almost everything; the nightly reset (DemoSnapshot) undoes it all.
 * Blocked are changing the site address, connecting the site to Qalam Market, core updates (they
 * change core files the snapshot does not cover), uploading plugin ZIPs (arbitrary PHP on the server) and uploading theme ZIPs (their
 * assets are published under public/themes, so an HTML or SVG file would be stored XSS on the
 * site's domain). Marketplace installs, which are reviewed and signed, stay allowed.
 * Administrators and the shared demo accounts cannot be edited or deleted, and the demo admin
 * can neither grant nor take away the admin role (otherwise a visitor could create an
 * unrestricted administrator and log in as it), so nobody can lock the owner or other
 * visitors out or escape these limits.
 */
class DemoGuard
{
    public const DENIED_ABILITIES = ['updates.manage'];

    public const PROTECTED_USER_ABILITIES = ['update', 'delete', 'forceDelete', 'restore'];

    /**
     * Components (class names or namespace prefixes) on which the demo admin may not run any action.
     * BackupPage and QalamBackup\: backups upload, fetch and restore archives that replay SQL and extract
     * plugin/theme files, i.e. arbitrary code and a way around every other limit here.
     */
    // QalamAds: "HTML ad" code runs as script on every page of the site's own domain, the same
    // stored-XSS risk as a theme ZIP. QalamSecurity\Filament\SecurityPage: switching off the activity
    // log, or sending an HSTS header that browsers keep long after the nightly reset.
    public const BLOCKED_COMPONENTS = ['App\\Filament\\Resources\\Roles\\', MarketConnection::class, Updates::class, \App\Filament\Pages\BackupPage::class, 'QalamBackup\\', 'QalamAds\\', 'QalamSecurity\\Filament\\SecurityPage', 'QalamSecurity\\Filament\\Resources\\'];

    /** Admin pages the demo admin may not even open (on top of BLOCKED_COMPONENTS), as classes or prefixes. */
    public const BLOCKED_PAGES = ['App\\Filament\\Resources\\Roles\\', MarketConnection::class, \App\Filament\Pages\BackupPage::class, 'QalamBackup\\', 'QalamAds\\', 'QalamSecurity\\Filament\\SecurityPage', 'QalamSecurity\\Filament\\Resources\\'];

    /** Columns of a demo account or administrator the demo admin can never change, whatever the code path. */
    public const PROTECTED_USER_COLUMNS = ['name', 'email', 'password', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    /** Single actions blocked on otherwise usable screens. */
    public const BLOCKED_METHODS = [
        ManagePlugins::class => ['installPackage', 'installUnsigned', '_startUpload', '_finishUpload', 'updateFromMarket', 'rollback'],
        ManageThemes::class => ['installPackage', 'installUnsigned', '_startUpload', '_finishUpload', 'rollback'],
    ];

    /** The role the demo admin may not hand out or take away. */
    public const PROTECTED_ROLE = 'admin';

    /** Plugins the demo admin may not deactivate or uninstall: switching them off removes protections (activity log, login lockout, MFA rule). */
    public const PROTECTED_PLUGINS = ['qalam-security'];

    /** Plugins whose settings the demo admin may not change: they load third-party script or send revenue/telemetry elsewhere. */
    public const LOCKED_SETTINGS = ['qalam-analytics'];

    public static function protectsPlugin(?User $user, string $slug): bool
    {
        return $user?->isDemoAdmin() === true && in_array($slug, self::PROTECTED_PLUGINS, true);
    }

    public static function locksSettings(?User $user, string $slug): bool
    {
        return $user?->isDemoAdmin() === true && in_array($slug, self::LOCKED_SETTINGS, true);
    }

    public static function allowsDomainChange(?User $user): bool
    {
        return $user !== null && ! $user->isDemoAdmin() && ! config('qalam.demo.enabled');
    }

    public static function register(): void
    {
        if (config('qalam.demo.enabled')) {
            // Visitors are administrators here and can install the newsletter or notification
            // plugins, or point the contact form at any address. Mail may only go to the site's
            // own domain, so the demo cannot be used to send mail to the outside world.
            Event::listen(MessageSending::class, function (MessageSending $event) {
                if (self::allowsMail($event->message)) {
                    return null;
                }

                Log::info('Demo: outgoing mail blocked', ['to' => array_map(fn (Address $a) => $a->getAddress(), self::recipients($event->message))]);

                return false;
            });
        }

        on('call', function ($component, string $method, array $params, $context, callable $returnEarly) {
            if (self::allows(auth()->user(), $component, $method)) {
                return;
            }

            Notification::make()->title(__('admin.demo.blocked'))->warning()->send();
            $returnEarly();
        });

        // Model-level backstop behind the user policy and the profile page: whatever screen or plugin
        // saves it, the demo admin cannot change the login of a demo account (its own included) or an admin.
        User::updating(fn (User $user) => self::allowsUserUpdate(auth()->user(), $user) ? null : false);
    }

    /** False when $actor is the demo admin and $user is a demo account or an admin whose login columns changed. */
    public static function allowsUserUpdate(?User $actor, User $user): bool
    {
        $demoEmails = [strtolower((string) config('qalam.demo.email')), strtolower((string) config('qalam.demo.admin_email'))];

        // Both judged on the stored email (the actor may be the very model being changed), so editing the
        // email first can't take anyone out of protection.
        $actorIsDemoAdmin = $actor !== null && config('qalam.demo.enabled')
            && strtolower((string) ($actor->getOriginal('email') ?? $actor->email)) === $demoEmails[1];

        if (! $actorIsDemoAdmin || ! $user->isDirty(self::PROTECTED_USER_COLUMNS)) {
            return true;
        }

        $isDemoAccount = in_array(strtolower((string) $user->getOriginal('email')), $demoEmails, true);

        if (! $isDemoAccount && ! ($user->exists && $user->hasRole(self::PROTECTED_ROLE))) {
            return true;
        }

        Log::warning('Demo: blocked a change to a protected user', ['user' => $user->getKey(), 'columns' => array_keys($user->getDirty())]);

        return false;
    }

    /**
     * Whether the demo admin may open the admin page $class at all (BlockDemoPages middleware). Only
     * BLOCKED_PAGES.
     */
    public static function allowsPage(?User $user, ?string $class): bool
    {
        if (! $user?->isDemoAdmin() || $class === null || $class === '') {
            return true;
        }

        foreach (self::BLOCKED_PAGES as $prefix) {
            if (str_starts_with(ltrim($class, '\\'), $prefix)) {
                return false;
            }
        }

        return true;
    }

    public static function allows(?User $user, object|string $component, ?string $method = null): bool
    {
        if (! $user?->isDemoAdmin()) {
            return true;
        }

        $class = is_object($component) ? $component::class : $component;

        foreach (self::BLOCKED_COMPONENTS as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return false;
            }
        }

        return $method === null || ! in_array($method, self::BLOCKED_METHODS[$class] ?? [], true);
    }

    /** True when every recipient (to, cc, bcc) is an address on the demo's own mail domain. */
    public static function allowsMail(Email $message): bool
    {
        $domain = strtolower((string) config('qalam.demo.mail_domain', 'qalamcms.com'));
        $recipients = self::recipients($message);

        if ($domain === '' || $recipients === []) {
            return false;
        }

        foreach ($recipients as $address) {
            if (! str_ends_with(strtolower($address->getAddress()), '@'.$domain)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<Address> */
    private static function recipients(Email $message): array
    {
        return [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()];
    }

    /** Whether $actor may give or take the admin role: only a real admin, and never the demo admin. */
    public static function mayGrantAdmin(?User $actor): bool
    {
        return $actor !== null && ! $actor->isDemoAdmin() && $actor->hasRole(self::PROTECTED_ROLE);
    }

    /** Hides the admin role, and any role with permissions the actor lacks, from anyone who may not grant the admin role. */
    public static function scopeAssignableRoles(Builder $query, ?User $actor): Builder
    {
        if (! $actor || self::mayGrantAdmin($actor)) {
            return $query;
        }

        return $query->where('name', '!=', self::PROTECTED_ROLE)->whereKeyNot(self::strongerRoles($actor));
    }

    /**
     * Roles carrying a permission the actor does not hold: a user manager may not hand those out or take them away.
     *
     * @return list<int|string>
     */
    private static function strongerRoles(User $actor): array
    {
        $own = $actor->getAllPermissions()->pluck('name')->all();

        return Role::query()->with('permissions')->get()
            ->filter(fn (Role $role) => $role->permissions->pluck('name')->diff($own)->isNotEmpty())
            ->modelKeys();
    }

    /**
     * Server-side filter for the role ids about to be saved on $record: someone who may not grant the
     * admin role can neither add it nor remove it, whatever the submitted payload says, and the last
     * admin keeps the role, so the site always has one.
     *
     * @param  array<int|string>  $roleIds
     * @return list<int|string>
     */
    public static function guardRoles(?User $actor, ?User $record, array $roleIds): array
    {
        $admin = $actor ? Role::query()->where('name', self::PROTECTED_ROLE)->value('id') : null;

        if ($admin === null) {
            return array_values($roleIds);
        }

        $hadAdmin = $record?->exists && $record->roles()->whereKey($admin)->exists();
        $keepsAdmin = in_array((string) $admin, array_map('strval', $roleIds), true);

        if (self::mayGrantAdmin($actor)) {
            $lastAdmin = $hadAdmin && ! User::role(self::PROTECTED_ROLE)->whereKeyNot($record->getKey())->exists();

            return array_values($lastAdmin && ! $keepsAdmin ? [...$roleIds, $admin] : $roleIds);
        }

        $locked = array_map('strval', [...self::strongerRoles($actor), $admin]);
        $roleIds = array_values(array_filter($roleIds, fn ($id) => ! in_array((string) $id, $locked, true)));

        if ($record?->exists) {
            foreach ($record->roles()->pluck('id')->all() as $held) {
                if (in_array((string) $held, $locked, true)) {
                    $roleIds[] = $held;
                }
            }
        }

        return array_values(array_unique($roleIds));
    }

    /** Gate rule for the demo admin; null means "no opinion". */
    public static function gate(User $user, string $ability, mixed $target): ?bool
    {
        if (! $user->isDemoAdmin()) {
            return null;
        }

        if (in_array($ability, self::DENIED_ABILITIES, true)) {
            return false;
        }

        if ($target instanceof User && in_array($ability, self::PROTECTED_USER_ABILITIES, true)
            && ($target->isDemoAccount() || $target->hasRole('admin'))) {
            return false;
        }

        return null;
    }
}
