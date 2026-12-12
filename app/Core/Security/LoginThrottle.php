<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Audit\Audit;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Failed sign-ins are counted per account and address, per address, and per account from any address.
 * Each limit locks for a while; a lock that comes back within a day lasts twice as long, up to a day.
 */
final class LoginThrottle
{
    private const PREFIX = 'qalam.login:';

    private const IP_FACTOR = 4;

    private const ACCOUNT_FACTOR = 10;

    private const MAX_LOCK = 86400;

    public static function attempting(Attempting $event): void
    {
        $until = self::lockedUntil((string) ($event->credentials['email'] ?? ''), request()->ip());

        if ($until !== null) {
            $message = __('security.login.locked', ['minutes' => max(1, (int) ceil(($until - now()->getTimestamp()) / 60))]);

            throw ValidationException::withMessages(['data.email' => $message, 'email' => $message]);
        }
    }

    public static function failed(Failed $event): void
    {
        $config = SecurityConfig::get();
        $email = self::email((string) ($event->credentials['email'] ?? ''));
        $ip = (string) request()->ip();
        $window = $config['window_minutes'] * 60;
        $max = $config['max_attempts'];

        Audit::record('auth.login_failed', null, ['email' => mb_substr($email, 0, 190), 'guard' => (string) $event->guard]);

        $limits = [
            self::key('pair', $email.'|'.$ip) => $max,
            self::key('ip', $ip) => $max * self::IP_FACTOR,
        ];

        if ($email !== '') {
            $limits[self::key('account', $email)] = $max * self::ACCOUNT_FACTOR;
        }

        foreach ($limits as $key => $limit) {
            if (self::bump($key, $window) >= $limit) {
                self::lock($key, $config['lockout_minutes'] * 60);
                Cache::forget($key);
                Audit::record('auth.lockout', null, ['email' => mb_substr($email, 0, 190), 'scope' => explode(':', $key)[1]]);
                self::notify($email, $ip);

                break;
            }
        }
    }

    public static function login(Login $event): void
    {
        $email = self::email((string) ($event->user->email ?? ''));

        Cache::forget(self::key('pair', $email.'|'.request()->ip()));
    }

    public static function lockedUntil(string $email, ?string $ip): ?int
    {
        $email = self::email($email);
        $keys = [self::key('pair', $email.'|'.$ip), self::key('ip', (string) $ip)];

        if ($email !== '') {
            $keys[] = self::key('account', $email);
        }

        $until = max(array_map(fn (string $key) => (int) Cache::get($key.':locked', 0), $keys));

        return $until > now()->getTimestamp() ? $until : null;
    }

    public static function unlock(string $email): void
    {
        $email = self::email($email);
        Cache::forget(self::key('account', $email).':locked');
        Cache::forget(self::key('account', $email));
    }

    private static function lock(string $key, int $base): void
    {
        $strikes = (int) Cache::get($key.':strikes', 0) + 1;
        $seconds = min(self::MAX_LOCK, $base * (2 ** min(10, $strikes - 1)));

        Cache::put($key.':strikes', $strikes, self::MAX_LOCK);
        Cache::put($key.':locked', now()->getTimestamp() + $seconds, $seconds);
    }

    private static function bump(string $key, int $window): int
    {
        Cache::add($key, 0, $window);

        return (int) Cache::increment($key);
    }

    private static function key(string $scope, string $value): string
    {
        return self::PREFIX.$scope.':'.hash('sha256', $value);
    }

    private static function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private static function notify(string $email, string $ip): void
    {
        $config = SecurityConfig::get();

        if (! $config['notify_lockout']) {
            return;
        }

        $to = SecurityConfig::recipients();

        if ($to === []) {
            return;
        }

        try {
            Mail::raw(__('security.login.lockout_mail', ['email' => $email ?: '—', 'ip' => $ip, 'site' => url('/')]), function ($message) use ($to) {
                $message->to($to)->subject(__('security.login.lockout_subject'));
            });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
