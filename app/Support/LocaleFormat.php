<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Dates\QalamDate;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use NumberFormatter;
use Throwable;

/**
 * Numbers, money, percentages and dates written the way the page language writes them (intl), with the
 * digits the site chose in the date settings (Western or Arabic-Indic). Themes use the `number`,
 * `currency`, `percent` and `local_date` Twig filters.
 */
final class LocaleFormat
{
    public static function number(mixed $value, ?int $decimals = null, ?string $locale = null): string
    {
        if (! is_numeric($value)) {
            return '';
        }

        $formatter = self::formatter(NumberFormatter::DECIMAL, $locale);

        if ($formatter === null) {
            return number_format((float) $value, $decimals ?? 0);
        }

        if ($decimals !== null) {
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, max(0, min(10, $decimals)));
        }

        return self::clean((string) $formatter->format($value + 0));
    }

    public static function currency(mixed $value, string $currency, ?string $locale = null): string
    {
        $currency = strtoupper(trim($currency));

        if (! is_numeric($value) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return '';
        }

        $formatter = self::formatter(NumberFormatter::CURRENCY, $locale);
        $formatted = $formatter?->formatCurrency((float) $value, $currency);

        return is_string($formatted) && $formatted !== '' ? self::clean($formatted) : number_format((float) $value, 2).' '.$currency;
    }

    /** 0.25 is 25%. */
    public static function percent(mixed $value, int $decimals = 0, ?string $locale = null): string
    {
        if (! is_numeric($value)) {
            return '';
        }

        $formatter = self::formatter(NumberFormatter::PERCENT, $locale);

        if ($formatter === null) {
            return round((float) $value * 100, $decimals).'%';
        }

        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, max(0, min(6, $decimals)));

        return self::clean((string) $formatter->format((float) $value));
    }

    /** A date in an ICU pattern (such as "d MMMM y" or "EEEE") in the site time zone, on the Gregorian calendar. */
    public static function date(DateTimeInterface|string|int|null $date, string $pattern = 'd MMMM y', ?string $locale = null): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        try {
            $settings = app(QalamDate::class)->settings();
            $moment = (is_int($date) ? CarbonImmutable::createFromTimestamp($date) : CarbonImmutable::parse($date))->setTimezone($settings->timezone);
            $formatter = new IntlDateFormatter(self::locale($locale), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $settings->timezone, IntlDateFormatter::GREGORIAN, $pattern);
            $formatted = $formatter->format($moment);

            return is_string($formatted) ? self::clean($formatted) : '';
        } catch (Throwable) {
            return '';
        }
    }

    /** The page language with the numbering system of the date settings, e.g. "ar@numbers=latn". */
    public static function locale(?string $locale = null): string
    {
        $locale = str_replace('-', '_', $locale ?? app()->getLocale());

        try {
            $numerals = app(QalamDate::class)->settings()->numerals;
        } catch (Throwable) {
            $numerals = 'western';
        }

        return $locale.'@numbers='.($numerals === 'arabic' ? 'arab' : 'latn');
    }

    private static function formatter(int $style, ?string $locale): ?NumberFormatter
    {
        if (! class_exists(NumberFormatter::class)) {
            return null;
        }

        try {
            return new NumberFormatter(self::locale($locale), $style);
        } catch (Throwable) {
            return null;
        }
    }

    /** Drops the invisible direction marks intl adds around numbers, which break copying and searching. */
    private static function clean(string $value): string
    {
        return str_replace(["\u{200E}", "\u{200F}", "\u{061C}"], '', $value);
    }
}
