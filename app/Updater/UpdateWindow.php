<?php

declare(strict_types=1);

namespace App\Updater;

use App\Core\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * The hours (in the site's time zone) and days in which Qalam may install updates by itself. A window whose
 * end is before its start runs past midnight (22:00 to 04:00); its day is the day it starts.
 */
class UpdateWindow
{
    public const SETTING = 'updates.window';

    public const DAYS = [0, 1, 2, 3, 4, 5, 6];

    public function __construct(private readonly Settings $settings) {}

    /** @return array{enabled: bool, start: string, end: string, days: list<int>} */
    public function get(): array
    {
        $stored = (array) $this->settings->get(self::SETTING, []);

        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'start' => self::time($stored['start'] ?? null, '02:00'),
            'end' => self::time($stored['end'] ?? null, '05:00'),
            'days' => self::days($stored['days'] ?? self::DAYS),
        ];
    }

    public function save(bool $enabled, string $start, string $end, array $days): void
    {
        $this->settings->set(self::SETTING, [
            'enabled' => $enabled,
            'start' => self::time($start, '02:00'),
            'end' => self::time($end, '05:00'),
            'days' => self::days($days),
        ]);
    }

    public function allows(?CarbonImmutable $now = null): bool
    {
        $window = $this->get();

        if (! $window['enabled']) {
            return true;
        }

        if ($window['days'] === [] || $window['start'] === $window['end']) {
            return false;
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone($this->timezone());
        $minute = $now->hour * 60 + $now->minute;
        $start = self::minutes($window['start']);
        $end = self::minutes($window['end']);

        if ($start < $end) {
            return $minute >= $start && $minute < $end && in_array($now->dayOfWeek, $window['days'], true);
        }

        if ($minute >= $start) {
            return in_array($now->dayOfWeek, $window['days'], true);
        }

        return $minute < $end && in_array($now->subDay()->dayOfWeek, $window['days'], true);
    }

    public function timezone(): string
    {
        $zone = (string) $this->settings->get('datetime.timezone', config('app.timezone', 'UTC'));

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : 'UTC';
    }

    private static function time(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : $default;
    }

    /** @return list<int> */
    private static function days(mixed $days): array
    {
        $days = array_map('intval', array_filter(is_array($days) ? $days : [], 'is_numeric'));

        return array_values(array_intersect(self::DAYS, $days));
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
