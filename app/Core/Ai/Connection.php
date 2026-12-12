<?php

declare(strict_types=1);

namespace App\Core\Ai;

use App\Core\Security\Secrets;
use App\Core\Settings\Settings;
use App\Plugins\Hooks;

/** The site's one Anthropic API key (Settings > AI), shared by Qalam AI Assistant, Qalam Chat and any other plugin. */
final class Connection
{
    public const KEY = 'ai.api_key';

    public static function key(): string
    {
        return trim((string) Secrets::decrypt(app(Settings::class)->get(self::KEY)));
    }

    public static function configured(): bool
    {
        return self::key() !== '';
    }

    public static function save(?string $key): void
    {
        $key = trim((string) $key);

        if ($key !== '') {
            app(Settings::class)->set(self::KEY, Secrets::encrypt($key));
        }
    }

    public static function inUse(): bool
    {
        return (bool) Hooks::applyTypedFilters('bool', 'ai.in_use', false);
    }

    public static function forget(): void
    {
        app(Settings::class)->set(self::KEY, null);
    }
}
