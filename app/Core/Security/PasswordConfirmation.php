<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\User;
use Closure;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asks for the account password again before sensitive changes (passkeys, recovery codes, API tokens),
 * so a borrowed or stolen session cannot add a lasting way in. One confirmation lasts a few minutes.
 */
final class PasswordConfirmation
{
    public const SESSION_KEY = 'auth.password_confirmed_at';

    public const TIMEOUT = 900;

    private const ATTEMPTS = 5;

    public static function confirmed(): bool
    {
        if (! app()->bound('session')) {
            return false;
        }

        $at = (int) session(self::SESSION_KEY, 0);

        return $at > 0 && now()->getTimestamp() - $at < self::TIMEOUT;
    }

    public static function confirm(?User $user, string $password): bool
    {
        if (! $user instanceof User || $password === '') {
            return false;
        }

        $key = 'password-confirm:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            return false;
        }

        if (! Hash::check($password, (string) $user->getAuthPassword())) {
            RateLimiter::hit($key, 60);

            return false;
        }

        RateLimiter::clear($key);
        session()->put(self::SESSION_KEY, now()->getTimestamp());

        return true;
    }

    /** A password field for Filament forms, shown only when the password was not confirmed recently. */
    public static function field(string $name = 'current_password'): TextInput
    {
        return TextInput::make($name)
            ->label(__('security.confirm.label'))
            ->helperText(__('security.confirm.help'))
            ->password()
            ->revealable()
            ->required()
            ->dehydrated(false)
            ->visible(fn () => ! self::confirmed())
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                $user = auth()->user();

                if (! self::confirm($user instanceof User ? $user : null, (string) $value)) {
                    $fail(__('security.confirm.wrong'));
                }
            });
    }
}
