<?php

declare(strict_types=1);

namespace App\Providers;

use App\Filament\Support\HookedNavigationManager;
use App\Models\User;
use App\Plugins\Hooks;
use Filament\Navigation\NavigationManager;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/** Plugin hooks for users, sign-ins, scheduled tasks, outgoing mail and notifications. */
class SystemHooksServiceProvider extends ServiceProvider
{
    public const QUIET_USER_COLUMNS = ['updated_at', 'remember_token', 'last_login_at'];

    public function register(): void
    {
        $this->app->scoped(NavigationManager::class, fn () => new HookedNavigationManager);
    }

    public function boot(): void
    {
        config(['permission.events_enabled' => true]);

        $this->registerUserHooks();
        $this->registerRoleHooks();
        $this->registerSessionHooks();
        $this->registerScheduleHooks();
        $this->registerMailHooks();
        $this->registerNotificationHooks();
    }

    private function registerUserHooks(): void
    {
        User::creating(fn (User $user) => Hooks::doAction('user.account.creating', $user));
        User::created(fn (User $user) => Hooks::doAction('user.account.created', $user));
        User::deleting(fn (User $user) => Hooks::doAction('user.account.deleting', $user));
        User::deleted(fn (User $user) => Hooks::doAction('user.account.deleted', $user));

        User::updating(function (User $user) {
            if (self::changedColumns($user->getDirty()) !== []) {
                Hooks::doAction('user.account.updating', $user, self::changedColumns($user->getDirty()));
            }
        });

        User::updated(function (User $user) {
            $changed = self::changedColumns($user->getChanges());

            if ($changed === []) {
                return;
            }

            Hooks::doAction('user.account.updated', $user, $changed);

            if ($user->wasChanged('password')) {
                Hooks::doAction('user.password.changed', $user);
            }

            if ($user->wasChanged('email')) {
                Hooks::doAction('user.email.changed', $user, (string) $user->getOriginal('email'));
            }

            if ($user->wasChanged('app_authentication_secret') && filled($user->app_authentication_secret)) {
                Hooks::doAction('user.two_factor.enabled', $user);
            } elseif ($user->wasChanged('app_authentication_secret')) {
                Hooks::doAction('user.two_factor.disabled', $user);
            }
        });
    }

    private function registerRoleHooks(): void
    {
        Role::created(fn (Role $role) => Hooks::doAction('permission.role.created', $role));
        Role::updated(fn (Role $role) => Hooks::doAction('permission.role.updated', $role));
        Role::deleted(fn (Role $role) => Hooks::doAction('permission.role.deleted', $role));

        Event::listen(RoleAttachedEvent::class, function (RoleAttachedEvent $event) {
            if ($event->model instanceof User && ($names = self::roleNames($event->rolesOrIds)) !== []) {
                Hooks::doAction('user.role.attached', $event->model, $names);
            }
        });

        Event::listen(RoleDetachedEvent::class, function (RoleDetachedEvent $event) {
            if ($event->model instanceof User && ($names = self::roleNames($event->rolesOrIds)) !== []) {
                Hooks::doAction('user.role.detached', $event->model, $names);
            }
        });
    }

    private function registerSessionHooks(): void
    {
        Event::listen(Attempting::class, fn (Attempting $event) => Hooks::doAction('user.session.attempting', self::loginName($event->credentials), (string) $event->guard));
        Event::listen(Login::class, fn (Login $event) => Hooks::doAction('user.session.login', $event->user, (string) $event->guard, (bool) $event->remember));
        Event::listen(Logout::class, fn (Logout $event) => Hooks::doAction('user.session.logout', $event->user, (string) $event->guard));
        Event::listen(Failed::class, fn (Failed $event) => Hooks::doAction('user.session.login_failed', $event->user, self::loginName($event->credentials), (string) $event->guard));
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => Hooks::doAction('user.password.reset', $event->user));
        Event::listen(PasswordResetLinkSent::class, fn (PasswordResetLinkSent $event) => Hooks::doAction('user.password.reset_requested', $event->user));
    }

    private function registerScheduleHooks(): void
    {
        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $event) => Hooks::doAction('schedule.task.starting', self::taskName($event->task), $event->task));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $event) => Hooks::doAction('schedule.task.finished', self::taskName($event->task), $event->runtime, $event->task));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $event) => Hooks::doAction('schedule.task.failed', self::taskName($event->task), $event->exception, $event->task));
        Event::listen(ScheduledTaskSkipped::class, fn (ScheduledTaskSkipped $event) => Hooks::doAction('schedule.task.skipped', self::taskName($event->task), $event->task));
    }

    private function registerMailHooks(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $message = $event->message;

            if (! Hooks::applyTypedFilters('bool', 'mail.message.allowed', true, $message, $event->data)) {
                return false;
            }

            $from = self::addresses(Hooks::applyTypedFilters('array', 'mail.message.from', $message->getFrom(), $message));

            if ($from !== [] && $from !== $message->getFrom()) {
                $message->from(...$from);
            }

            self::filterRecipients($message);

            $subject = (string) $message->getSubject();
            $filtered = Hooks::applyTypedFilters('string', 'mail.message.subject', $subject, $message);

            if ($filtered !== $subject) {
                $message->subject((string) $filtered);
            }

            $html = $message->getHtmlBody();

            if (is_string($html) && ($filtered = Hooks::applyTypedFilters('string', 'mail.message.body', $html, $message)) !== $html) {
                $message->html((string) $filtered);
            }

            $text = $message->getTextBody();

            if (is_string($text) && ($filtered = Hooks::applyTypedFilters('string', 'mail.message.text', $text, $message)) !== $text) {
                $message->text((string) $filtered);
            }

            Hooks::doAction('mail.message.sending', $message, $event->data);

            return null;
        });

        Event::listen(MessageSent::class, fn (MessageSent $event) => Hooks::doAction('mail.message.sent', $event->sent->getOriginalMessage(), $event->sent));
    }

    private function registerNotificationHooks(): void
    {
        Event::listen(NotificationSending::class, function (NotificationSending $event) {
            if (! Hooks::applyTypedFilters('bool', 'notification.channel.allowed', true, (string) $event->channel, $event->notification, $event->notifiable)) {
                return false;
            }

            Hooks::doAction('notification.message.sending', $event->notifiable, $event->notification, (string) $event->channel);

            return null;
        });

        Event::listen(NotificationSent::class, fn (NotificationSent $event) => Hooks::doAction('notification.message.sent', $event->notifiable, $event->notification, (string) $event->channel, $event->response));
        Event::listen(NotificationFailed::class, fn (NotificationFailed $event) => Hooks::doAction('notification.message.failed', $event->notifiable, $event->notification, (string) $event->channel, (array) $event->data));
    }

    private static function filterRecipients(Email $message): void
    {
        $recipients = ['to' => $message->getTo(), 'cc' => $message->getCc(), 'bcc' => $message->getBcc()];
        $filtered = Hooks::applyTypedFilters('array', 'mail.message.recipients', $recipients, $message);
        $clean = array_map(fn (string $kind) => self::addresses($filtered[$kind] ?? []), ['to' => 'to', 'cc' => 'cc', 'bcc' => 'bcc']);

        if ($clean === $recipients || array_merge(...array_values($clean)) === []) {
            return;
        }

        foreach (['to' => 'To', 'cc' => 'Cc', 'bcc' => 'Bcc'] as $kind => $header) {
            $message->getHeaders()->remove($header);

            if ($clean[$kind] !== []) {
                $message->{$kind}(...$clean[$kind]);
            }
        }
    }

    private static function addresses(mixed $addresses): array
    {
        $clean = [];

        foreach (is_array($addresses) ? $addresses : [] as $address) {
            if (is_string($address)) {
                try {
                    $address = Address::create($address);
                } catch (Throwable) {
                    continue;
                }
            }

            if ($address instanceof Address) {
                $clean[] = $address;
            }
        }

        return $clean;
    }

    private static function changedColumns(array $attributes): array
    {
        return array_values(array_diff(array_keys($attributes), self::QUIET_USER_COLUMNS));
    }

    private static function roleNames(mixed $roles): array
    {
        $names = [];
        $ids = [];

        foreach ($roles instanceof Collection ? $roles->all() : (is_array($roles) ? $roles : [$roles]) as $role) {
            if ($role instanceof Role) {
                $names[] = $role->name;
            } elseif (is_int($role) || is_string($role)) {
                $ids[] = $role;
            }
        }

        if ($ids !== []) {
            $names = [...$names, ...Role::query()->whereKey($ids)->pluck('name')->all()];
        }

        return array_values(array_unique($names));
    }

    private static function loginName(array $credentials): ?string
    {
        $login = $credentials['email'] ?? $credentials['username'] ?? null;

        return is_string($login) ? $login : null;
    }

    private static function taskName(ScheduledEvent $task): string
    {
        if (filled($task->description)) {
            return (string) $task->description;
        }

        $command = (string) $task->command;

        if (str_contains($command, 'artisan')) {
            return trim(Str::after($command, 'artisan'), " '\"");
        }

        return $command !== '' ? $command : 'closure';
    }
}
