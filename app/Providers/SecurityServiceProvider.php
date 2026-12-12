<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Audit\Audit;
use App\Core\Security\KnownDevices;
use App\Core\Security\LoginThrottle;
use App\Core\Security\PasswordPolicy;
use App\Core\Security\SecurityConfig;
use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginPermissions;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Psr\Http\Message\RequestInterface;

/** Sign-in protection, the password policy, two-factor rules by role and the audit log. */
class SecurityServiceProvider extends ServiceProvider
{
    /** Models whose changes are bookkeeping, not actions someone took. */
    public const QUIET_MODELS = [
        \App\Models\ActivityLog::class,
        \App\Models\PostAutosave::class,
        \App\Models\PostRevision::class,
        \App\Models\Setting::class,
        \App\Models\ToolRun::class,
        \App\Models\WebhookDelivery::class,
        \App\Content\Models\FieldValue::class,
        \App\Plugins\PluginRecord::class,
        \App\Updater\UpdateHistory::class,
    ];

    /** Console commands that run all the time and say nothing about who changed what. */
    public const QUIET_COMMANDS = ['list', 'help', 'about', 'completion', 'package:discover', 'inspire', 'env', 'test', 'pest'];

    public function boot(): void
    {
        Password::defaults(fn () => PasswordPolicy::rule());

        Hooks::filter('admin.mfa_required', fn (bool $required, mixed $user = null) => $required || self::roleRequiresMfa($user), 1);

        Event::listen(Attempting::class, [LoginThrottle::class, 'attempting']);
        Event::listen(Failed::class, [LoginThrottle::class, 'failed']);
        Event::listen(Login::class, [LoginThrottle::class, 'login']);
        Event::listen(Login::class, [KnownDevices::class, 'login']);

        $this->auditAuthentication();
        $this->auditModels();
        $this->auditLifecycle();
        $this->watchPlugins();

        Event::listen(CommandFinished::class, function (CommandFinished $event) {
            $name = (string) $event->command;

            if ($name === '' || in_array($name, self::QUIET_COMMANDS, true) || str_starts_with($name, 'schedule:') || str_starts_with($name, 'queue:')) {
                return;
            }

            Audit::command($name, $event->input->getArguments(), $event->input->getOptions(), (int) $event->exitCode);
        });
    }

    /** Notes outgoing HTTP requests and emails from plugins that did not declare them. */
    private function watchPlugins(): void
    {
        Http::globalRequestMiddleware(function (RequestInterface $request) {
            if (($slug = PluginPermissions::caller()) !== null) {
                PluginPermissions::check($slug, 'http-outbound', $request->getUri()->getHost());
            }

            return $request;
        });

        Event::listen(MessageSending::class, function () {
            if (($slug = PluginPermissions::caller()) !== null) {
                PluginPermissions::check($slug, 'mail');
            }
        });
    }

    public static function roleRequiresMfa(mixed $user): bool
    {
        if (! $user instanceof User || $user->isDemoAccount()) {
            return false;
        }

        $roles = SecurityConfig::get('mfa_roles');

        return $roles !== [] && $user->hasAnyRole($roles);
    }

    private function auditAuthentication(): void
    {
        Event::listen(Login::class, fn (Login $event) => Audit::record('auth.login', null, ['guard' => (string) $event->guard, 'remember' => (bool) $event->remember], user: $event->user));
        Event::listen(Logout::class, fn (Logout $event) => $event->user ? Audit::record('auth.logout', null, ['guard' => (string) $event->guard], user: $event->user) : null);
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => Audit::record('auth.password_reset', null, [], user: $event->user));
        Hooks::action('user.password.changed', fn ($user) => $user instanceof Model && method_exists($user, 'tokens') ? $user->tokens()->delete() : null);

        Hooks::action('user.two_factor.enabled', fn ($user) => Audit::record('auth.two_factor_enabled', $user instanceof Model ? $user : null));
        Hooks::action('user.two_factor.disabled', fn ($user) => Audit::record('auth.two_factor_disabled', $user instanceof Model ? $user : null));
        Hooks::action('user.two_factor.reset', fn ($user) => Audit::record('auth.two_factor_reset', $user instanceof Model ? $user : null));
        Hooks::action('user.role.attached', fn ($user, $roles = []) => Audit::record('user.role_attached', $user instanceof Model ? $user : null, ['roles' => array_values((array) $roles)]));
        Hooks::action('user.role.detached', fn ($user, $roles = []) => Audit::record('user.role_detached', $user instanceof Model ? $user : null, ['roles' => array_values((array) $roles)]));
    }

    private function auditModels(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen('eloquent.'.$event.': *', function (string $name, array $payload) use ($event) {
                $model = $payload[0] ?? null;

                if ($model instanceof Model && self::auditable($model)) {
                    Audit::model($event, $model);
                }
            });
        }
    }

    private static function auditable(Model $model): bool
    {
        if (in_array(Audit::source(), ['cli', 'system'], true)) {
            return false;
        }

        foreach ((array) Hooks::applyTypedFilters('array', 'audit.quiet_models', self::QUIET_MODELS) as $class) {
            if (is_string($class) && $model instanceof $class) {
                return false;
            }
        }

        if ($model instanceof \Laravel\Sanctum\PersonalAccessToken && $model->wasChanged() && array_diff(array_keys($model->getChanges()), ['last_used_at', 'updated_at']) === []) {
            return false;
        }

        return Audit::actor() !== null;
    }

    private function auditLifecycle(): void
    {
        foreach (['activated', 'deactivated', 'package.installed', 'package.updated', 'package.uninstalled', 'package.rolled_back'] as $event) {
            Hooks::action('plugin.'.$event, fn ($slug = null, $version = null) => Audit::record('plugin.'.str_replace('package.', '', $event), (string) $slug, array_filter(['version' => is_scalar($version) ? (string) $version : null])));
        }

        Hooks::action('appearance.theme.activated', fn ($theme = null) => Audit::record('theme.activated', is_object($theme) ? (string) ($theme->slug ?? '') : (string) $theme));
        Hooks::action('system.update.starting', fn ($from = null, $to = null) => Audit::record('system.update_started', (string) $to, ['from' => (string) $from]));
        Hooks::action('system.update.finished', fn ($history = null) => Audit::record('system.update_finished', is_object($history) ? (string) ($history->to_version ?? '') : null));
        Hooks::action('system.update.failed', fn ($history = null) => Audit::record('system.update_failed', is_object($history) ? (string) ($history->to_version ?? '') : null));
    }
}
