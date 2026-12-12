<?php

use App\Core\Dates\DateSettings;
use App\Core\Dates\QalamDate;

beforeEach(function () {
    $this->date = '2026-11-24 12:00:00';
    $this->dates = app(QalamDate::class);
});

function fmt(array $settings, string $locale, bool $withTime = false): string
{
    return test()->dates->format(test()->date, $withTime, $locale, DateSettings::fromArray($settings));
}

it('formats gregorian dates in Arabic and English', function () {
    expect(fmt(['preset' => 'long'], 'ar'))->toBe('24 نوفمبر 2026')
        ->and(fmt(['preset' => 'long'], 'en'))->toBe('24 November 2026')
        ->and(fmt(['preset' => 'numeric'], 'en'))->toBe('24/11/2026');
});

it('formats Umm al-Qura hijri dates', function () {
    expect(fmt(['calendar' => 'hijri', 'preset' => 'long'], 'ar'))->toBe('14 جمادى الآخرة 1448 هـ')
        ->and(fmt(['calendar' => 'hijri', 'preset' => 'long'], 'en'))->toBe('14 Jumada II 1448 AH');
});

it('formats both calendars together', function () {
    expect(fmt(['calendar' => 'both', 'preset' => 'long'], 'ar'))->toBe('14 جمادى الآخرة 1448 هـ — 24 نوفمبر 2026');
});

it('uses Arabic-Indic numerals when chosen', function () {
    expect(fmt(['preset' => 'long', 'numerals' => 'arabic'], 'ar'))->toBe('٢٤ نوفمبر ٢٠٢٦');
});

it('applies the timezone and time format', function () {
    expect(fmt(['preset' => 'iso', 'time_format' => '24', 'timezone' => 'Asia/Riyadh'], 'en', true))->toBe('2026-11-24 15:00')
        ->and(fmt(['preset' => 'iso', 'time_format' => '24', 'timezone' => 'UTC'], 'en', true))->toBe('2026-11-24 12:00')
        ->and(fmt(['preset' => 'iso', 'time_format' => '12'], 'en', true))->toContain('3:00');
});

it('supports a custom ICU pattern', function () {
    expect(fmt(['preset' => 'custom', 'custom_format' => 'EEEE dd/MM/y'], 'en'))->toBe('Tuesday 24/11/2026');
});

it('falls back to safe defaults for invalid settings', function () {
    $settings = DateSettings::fromArray(['calendar' => 'nope', 'timezone' => 'Mars/Base', 'preset' => 'x']);

    expect($settings->calendar)->toBe('gregorian')
        ->and($settings->timezone)->toBe('Asia/Riyadh')
        ->and($settings->preset)->toBe('long');
});

it('returns an empty string for empty dates', function () {
    expect(qalam_date(null))->toBe('')->and(qalam_date(''))->toBe('');
});
