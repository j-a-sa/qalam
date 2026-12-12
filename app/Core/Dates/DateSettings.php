<?php

declare(strict_types=1);

namespace App\Core\Dates;

final class DateSettings
{
    public const CALENDARS = ['gregorian', 'hijri', 'both'];

    public const PRESETS = [
        'numeric' => 'dd/MM/y',
        'long' => 'd MMMM y',
        'full' => 'EEEE d MMMM y',
        'iso' => 'y-MM-dd',
        'custom' => null,
    ];

    public function __construct(
        public readonly string $calendar = 'gregorian',
        public readonly string $preset = 'long',
        public readonly ?string $customFormat = null,
        public readonly string $timeFormat = '12',
        public readonly string $numerals = 'western',
        public readonly string $timezone = 'Asia/Riyadh',
        public readonly string $firstDayOfWeek = 'sunday',
    ) {}

    public static function fromArray(array $values): self
    {
        $calendar = in_array($values['calendar'] ?? null, self::CALENDARS, true) ? $values['calendar'] : 'gregorian';
        $preset = array_key_exists($values['preset'] ?? '', self::PRESETS) ? $values['preset'] : 'long';
        $timezone = in_array($values['timezone'] ?? null, timezone_identifiers_list(), true) ? $values['timezone'] : 'Asia/Riyadh';

        return new self(
            calendar: $calendar,
            preset: $preset,
            customFormat: filled($values['custom_format'] ?? null) ? (string) $values['custom_format'] : null,
            timeFormat: ($values['time_format'] ?? '12') === '24' ? '24' : '12',
            numerals: ($values['numerals'] ?? 'western') === 'arabic' ? 'arabic' : 'western',
            timezone: $timezone,
            firstDayOfWeek: in_array($values['first_day_of_week'] ?? null, ['saturday', 'sunday', 'monday'], true) ? $values['first_day_of_week'] : 'sunday',
        );
    }

    public function datePattern(): string
    {
        if ($this->preset === 'custom' && $this->customFormat) {
            return $this->customFormat;
        }

        return self::PRESETS[$this->preset] ?? self::PRESETS['long'];
    }

    public function timePattern(): string
    {
        return $this->timeFormat === '24' ? 'HH:mm' : 'h:mm a';
    }

    public function firstDayIndex(): int
    {
        return match ($this->firstDayOfWeek) {
            'saturday' => 6,
            'monday' => 1,
            default => 0,
        };
    }
}
