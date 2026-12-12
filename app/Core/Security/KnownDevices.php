<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Remembers the browsers each person signs in from (a random cookie, stored hashed). A sign-in from a
 * browser the account has not used before sends the account an email, once it has at least one known device.
 */
final class KnownDevices
{
    public const COOKIE = 'qalam_device';

    private const LIFETIME_MINUTES = 60 * 24 * 365 * 2;

    public static function login(Login $event): void
    {
        if (! $event->user instanceof User || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        try {
            self::remember($event->user);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function remember(User $user): void
    {
        $request = request();
        $token = (string) $request->cookie(self::COOKIE);
        $hash = $token !== '' ? hash('sha256', $token) : null;
        $values = ['ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null, 'last_seen_at' => now()];

        if ($hash !== null && DB::table('user_devices')->where('user_id', $user->getKey())->where('token_hash', $hash)->update($values) > 0) {
            return;
        }

        $known = DB::table('user_devices')->where('user_id', $user->getKey())->exists();
        $token = Str::random(48);

        DB::table('user_devices')->insert($values + ['user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token), 'created_at' => now()]);
        Cookie::queue(Cookie::make(self::COOKIE, $token, self::LIFETIME_MINUTES, '/', null, $request->isSecure(), true, false, 'lax'));

        if ($known && SecurityConfig::get('new_device_mail') && ! $user->isDemoAccount()) {
            self::mail($user, $values);
        }
    }

    public static function forUser(User $user): array
    {
        return DB::table('user_devices')->where('user_id', $user->getKey())->orderByDesc('last_seen_at')->limit(50)->get()->map(fn ($row) => (array) $row)->all();
    }

    public static function forget(User $user, int $id): bool
    {
        return DB::table('user_devices')->where('user_id', $user->getKey())->where('id', $id)->delete() > 0;
    }

    private static function mail(User $user, array $device): void
    {
        if (! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Mail::raw(__('security.devices.mail', [
                'name' => $user->name,
                'site' => url('/'),
                'time' => qalam_date(now(), true),
                'ip' => (string) $device['ip'],
                'browser' => UserAgent::describe((string) $device['user_agent']),
                'url' => url('/admin/account-security'),
            ]), fn ($message) => $message->to($user->email)->subject(__('security.devices.subject', ['site' => (string) config('app.name')])));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
