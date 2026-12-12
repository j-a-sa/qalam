<?php

declare(strict_types=1);

namespace App\Core\System;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * The scheduler writes a timestamp every minute (routes/console.php); the System info page reads it to
 * tell whether the cPanel cron job (`* * * * * php artisan schedule:run`) is running. A file is used rather
 * than the cache, so "Clear application cache" does not make the scheduler look dead.
 */
class SchedulerHeartbeat
{
    /** Minutes without a beat after which the scheduler is reported as not running. */
    public const WARN_AFTER = 5;

    public static function path(): string
    {
        return (string) (config('qalam.scheduler_heartbeat_file') ?: storage_path('app/qalam/scheduler-heartbeat'));
    }

    public static function beat(): void
    {
        try {
            $dir = dirname(self::path());

            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }

            @file_put_contents(self::path(), (string) now()->getTimestamp(), LOCK_EX);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function lastRun(): ?CarbonImmutable
    {
        $value = is_file(self::path()) ? trim((string) @file_get_contents(self::path())) : '';

        return ctype_digit($value) ? CarbonImmutable::createFromTimestamp((int) $value) : null;
    }

    public static function healthy(): bool
    {
        $last = self::lastRun();

        return $last !== null && $last->greaterThanOrEqualTo(now()->subMinutes(self::WARN_AFTER));
    }
}
