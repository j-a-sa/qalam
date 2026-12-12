<?php

declare(strict_types=1);

namespace App\Core\Content;

use Closure;

/**
 * Marks content that is created in bulk (an import, a ready-made site, the demo content) rather than
 * written and published by an editor. Posts saved inside run() still fire post.published; listeners
 * that announce new posts to the outside world (social networks, newsletters) check active() first.
 */
final class BulkContent
{
    private static int $depth = 0;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function active(): bool
    {
        return self::$depth > 0;
    }
}
