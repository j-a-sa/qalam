<?php

declare(strict_types=1);

namespace App\Core\Settings;

use App\Models\User;
use Throwable;

/**
 * The site's administration email (Settings, General). Every notice the site sends to its staff goes to
 * the address a feature sets for itself, then to this one, then to every administrator.
 */
final class AdminEmail
{
    public const KEY = 'general.admin_email';

    public static function get(): ?string
    {
        $email = trim((string) rescue(fn () => app(Settings::class)->get(self::KEY), '', false));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * @param  string  $custom  a feature's own address list, comma separated
     * @return list<string>
     */
    public static function recipients(string $custom = ''): array
    {
        $emails = array_values(array_unique(array_filter(array_map('trim', explode(',', $custom)), fn (string $e) => (bool) filter_var($e, FILTER_VALIDATE_EMAIL))));

        if ($emails !== []) {
            return $emails;
        }

        if (($admin = self::get()) !== null) {
            return [$admin];
        }

        try {
            return User::role('admin')->pluck('email')->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
        } catch (Throwable) {
            return [];
        }
    }
}
