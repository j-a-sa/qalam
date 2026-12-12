<?php

declare(strict_types=1);

namespace App\Core\Dates;

use App\Core\Settings\Settings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use Throwable;

class QalamDate
{
    public function __construct(private readonly Settings $settings) {}

    public function settings(): DateSettings
    {
        return DateSettings::fromArray($this->settings->group('datetime'));
    }

    public function format(
        DateTimeInterface|string|int|null $date,
        bool $withTime = false,
        ?string $locale = null,
        ?DateSettings $settings = null,
        ?string $pattern = null,
    ): string {
        if ($date === null || $date === '') {
            return '';
        }

        $settings ??= $this->settings();
        $locale ??= app()->getLocale();

        try {
            $moment = is_int($date) ? CarbonImmutable::createFromTimestamp($date) : CarbonImmutable::parse($date);
        } catch (Throwable) {
            return '';
        }

        $moment = $moment->setTimezone($settings->timezone);
        $datePattern = $pattern ?? $settings->datePattern();
        $timePattern = $withTime ? ' '.$settings->timePattern() : '';

        $gregorian = $this->render($moment, $locale, 'gregorian', $datePattern.$timePattern, $settings);
        $hijri = $this->render($moment, $locale, 'islamic-umalqura', $this->hijriPattern($datePattern).$timePattern, $settings);

        return match ($settings->calendar) {
            'hijri' => $hijri,
            'both' => $this->render($moment, $locale, 'islamic-umalqura', $this->hijriPattern($datePattern), $settings)
                .' — '
                .$this->render($moment, $locale, 'gregorian', $datePattern.$timePattern, $settings),
            default => $gregorian,
        };
    }

    public function time(DateTimeInterface|string|null $date, ?string $locale = null): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $settings = $this->settings();

        return $this->render(
            CarbonImmutable::parse($date)->setTimezone($settings->timezone),
            $locale ?? app()->getLocale(),
            'gregorian',
            $settings->timePattern(),
            $settings,
        );
    }

    private function hijriPattern(string $pattern): string
    {
        return str_contains($pattern, 'G') || ! str_contains($pattern, 'y') ? $pattern : $pattern.' G';
    }

    private function render(CarbonImmutable $moment, string $locale, string $calendar, string $pattern, DateSettings $settings): string
    {
        $base = $locale === 'ar' ? 'ar_SA' : 'en_GB';
        $numbers = $settings->numerals === 'arabic' ? 'arab' : 'latn';
        $icuLocale = $base.'@calendar='.$calendar.';numbers='.$numbers;

        $formatter = new IntlDateFormatter(
            $icuLocale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $settings->timezone,
            $calendar === 'gregorian' ? IntlDateFormatter::GREGORIAN : IntlDateFormatter::TRADITIONAL,
            $pattern,
        );

        $result = $formatter->format($moment->toDateTimeImmutable());

        return $result === false ? $moment->toDateTimeString() : $this->clean($result);
    }

    private function clean(string $value): string
    {
        return trim(str_replace(["\u{200F}", "\u{200E}", "\u{061C}"], '', $value));
    }
}
