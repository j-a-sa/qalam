<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Settings\Settings;

/** How many posts the RSS feed lists and whether each carries a summary or the full text (Settings, Reading). */
final class Feed
{
    public const DEFAULT_ITEMS = 20;

    public const MAX_ITEMS = 50;

    public const EXCERPT = 'excerpt';

    public const FULL = 'full';

    public static function items(): int
    {
        return min(self::MAX_ITEMS, max(1, (int) app(Settings::class)->get('reading.feed_items', self::DEFAULT_ITEMS)));
    }

    public static function fullText(): bool
    {
        return app(Settings::class)->get('reading.feed_content', self::EXCERPT) === self::FULL;
    }
}
