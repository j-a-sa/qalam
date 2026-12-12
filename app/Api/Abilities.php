<?php

declare(strict_types=1);

namespace App\Api;

use App\Plugins\Hooks;

final class Abilities
{
    public const CONTENT_READ = 'content:read';

    public const CONTENT_WRITE = 'content:write';

    public const MEDIA_WRITE = 'media:write';

    public const SETTINGS_WRITE = 'settings:write';

    public const USERS_READ = 'users:read';

    public const USERS_WRITE = 'users:write';

    public const CORE = [
        self::CONTENT_READ, self::CONTENT_WRITE, self::MEDIA_WRITE, self::SETTINGS_WRITE, self::USERS_READ, self::USERS_WRITE,
    ];

    /** @return array<string, string> ability => label */
    public static function all(): array
    {
        $abilities = [];

        foreach (self::CORE as $ability) {
            $abilities[$ability] = __('api.abilities.'.str_replace(':', '_', $ability));
        }

        foreach ((array) Hooks::applyTypedFilters('array', 'api.abilities', []) as $ability => $label) {
            if (is_string($ability) && preg_match('/^[a-z0-9_-]+:[a-z0-9_.-]+$/', $ability) === 1) {
                $abilities[$ability] ??= (string) $label;
            }
        }

        return $abilities;
    }
}
