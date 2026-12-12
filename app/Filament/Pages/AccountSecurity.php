<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Core\Security\KnownDevices;
use App\Core\Security\Passkeys;
use App\Core\Security\PasswordConfirmation;
use App\Core\Security\UserSessions;
use App\Models\Passkey;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Each person's own sign-in security: passkeys, recovery codes, signed-in sessions and known devices. */
class AccountSecurity extends Page
{
    protected static ?string $slug = 'account-security';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'admin.account-security';

    /** @var list<string> */
    public array $recoveryCodes = [];

    public string $confirmPassword = '';

    public function getTitle(): string
    {
        return __('security.page.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function passkeys(): array
    {
        return Passkeys::enabled() ? Passkey::query()->where('user_id', $this->user()->getKey())->latest()->get()->all() : [];
    }

    public function sessions(): array
    {
        return UserSessions::forUser($this->user());
    }

    public function devices(): array
    {
        return KnownDevices::forUser($this->user());
    }

    public function canManagePasskeys(): bool
    {
        return Passkeys::enabled() && ! $this->user()->isDemoAccount();
    }

    public function passwordConfirmed(): bool
    {
        return PasswordConfirmation::confirmed();
    }

    public function confirmPassword(): void
    {
        abort_unless($this->canManagePasskeys(), 403);

        $ok = PasswordConfirmation::confirm($this->user(), $this->confirmPassword);
        $this->confirmPassword = '';

        if (! $ok) {
            $this->addError('confirmPassword', __('security.confirm.wrong'));
        }
    }

    public function passkeyAdded(array $codes = []): void
    {
        $this->recoveryCodes = array_values(array_filter($codes, 'is_string'));
        Notification::make()->title(__('security.passkeys.added'))->success()->send();
    }

    public function removePasskey(int $id): void
    {
        abort_unless($this->canManagePasskeys(), 403);

        if (Passkeys::remove($this->user(), $id)) {
            Notification::make()->title(__('security.passkeys.removed'))->success()->send();
        }
    }

    public function newRecoveryCodes(): void
    {
        abort_unless($this->canManagePasskeys() && Passkeys::has($this->user()) && PasswordConfirmation::confirmed(), 403);

        $this->recoveryCodes = Passkeys::newRecoveryCodes($this->user());
    }

    public function hideRecoveryCodes(): void
    {
        $this->recoveryCodes = [];
    }

    public function endSession(string $id): void
    {
        if (UserSessions::end($this->user(), $id)) {
            Notification::make()->title(__('security.sessions.ended'))->success()->send();
        }
    }

    public function endOtherSessions(): void
    {
        abort_if($this->user()->isDemoAccount(), 403);

        $count = UserSessions::endOthers($this->user());
        Notification::make()->title(__('security.sessions.ended_others', ['count' => $count]))->success()->send();
    }

    public function forgetDevice(int $id): void
    {
        KnownDevices::forget($this->user(), $id);
    }
}
