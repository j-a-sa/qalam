<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Settings\Settings;
use App\Models\User;

/** The site's security options, kept in one setting and read with defaults filled in. */
final class SecurityConfig
{
    public const KEY = 'security.options';

    public const CSP_MODES = ['off', 'report', 'enforce'];

    public const FRAME = ['SAMEORIGIN', 'DENY'];

    public static function defaults(): array
    {
        return [
            'max_attempts' => 5,
            'window_minutes' => 15,
            'lockout_minutes' => 15,
            'notify_lockout' => true,
            'notify_email' => '',
            'new_device_mail' => true,
            'mfa_roles' => [],
            'passkeys' => true,
            'password_min' => 10,
            'password_pwned' => false,
            'force_https' => false,
            'hsts' => true,
            'hsts_max_age' => 31536000,
            'hsts_subdomains' => false,
            'hsts_preload' => false,
            'frame' => 'SAMEORIGIN',
            'csp' => 'report',
            'csp_extra' => '',
            'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'audit_days' => 180,
            'integrity' => true,
        ];
    }

    public static function get(?string $option = null): mixed
    {
        $stored = app(Settings::class)->get(self::KEY, []);
        $config = self::normalize(array_replace(self::defaults(), is_array($stored) ? array_intersect_key($stored, self::defaults()) : []));

        return $option === null ? $config : ($config[$option] ?? null);
    }

    public static function save(array $values): void
    {
        app(Settings::class)->set(self::KEY, self::normalize(array_replace(self::get(), array_intersect_key($values, self::defaults()))));
    }

    /** Who gets security emails: the address set on the security page, or every administrator. */
    public static function recipients(): array
    {
        $email = (string) self::get('notify_email');

        if ($email !== '') {
            return [$email];
        }

        return User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->all();
    }

    private static function normalize(array $config): array
    {
        $config['max_attempts'] = min(50, max(2, (int) $config['max_attempts']));
        $config['window_minutes'] = min(1440, max(1, (int) $config['window_minutes']));
        $config['lockout_minutes'] = min(1440, max(1, (int) $config['lockout_minutes']));
        $config['password_min'] = min(64, max(8, (int) $config['password_min']));
        $config['hsts_max_age'] = min(63072000, max(300, (int) $config['hsts_max_age']));
        $config['audit_days'] = (int) $config['audit_days'] <= 0 ? 0 : min(3650, max(7, (int) $config['audit_days']));
        $config['mfa_roles'] = array_values(array_intersect((array) $config['mfa_roles'], (array) config('qalam.roles', [])));
        $config['csp'] = in_array($config['csp'], self::CSP_MODES, true) ? $config['csp'] : 'report';
        $config['frame'] = in_array($config['frame'], self::FRAME, true) ? $config['frame'] : 'SAMEORIGIN';
        $config['notify_email'] = filter_var(trim((string) $config['notify_email']), FILTER_VALIDATE_EMAIL) ? trim((string) $config['notify_email']) : '';
        $config['csp_extra'] = mb_substr(trim((string) preg_replace('/[\r\n]+/', ' ', (string) $config['csp_extra'])), 0, 2000);
        $config['permissions_policy'] = mb_substr(trim((string) preg_replace('/[\r\n]+/', ' ', (string) $config['permissions_policy'])), 0, 1000);

        foreach (['notify_lockout', 'new_device_mail', 'passkeys', 'password_pwned', 'force_https', 'hsts', 'hsts_subdomains', 'hsts_preload', 'integrity'] as $flag) {
            $config[$flag] = (bool) $config[$flag];
        }

        return $config;
    }
}
