<?php

namespace QalamSocialShare\Auto;

use QalamSocialShare\Auto\Channels\Bluesky;
use QalamSocialShare\Auto\Channels\Channel;
use QalamSocialShare\Auto\Channels\Mastodon;
use QalamSocialShare\Auto\Channels\Telegram;
use QalamSocialShare\Auto\Channels\Webhook;
use QalamSocialShare\Auto\Channels\X;

final class Channels
{
    /** @return array<string, Channel> */
    public static function all(): array
    {
        static $channels = null;

        return $channels ??= [
            'telegram' => new Telegram,
            'x' => new X,
            'bluesky' => new Bluesky,
            'mastodon' => new Mastodon,
            'webhook' => new Webhook,
        ];
    }

    public static function get(?string $key): ?Channel
    {
        return self::all()[(string) $key] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }
}
