<?php

declare(strict_types=1);

namespace App\Core\Documents;

use DateTimeInterface;
use IntlDateFormatter;

final class Dates
{
    public static function gregorian(?DateTimeInterface $date): string
    {
        return $date ? $date->format('Y/m/d') : '';
    }

    public static function hijri(?DateTimeInterface $date, string $locale): string
    {
        if (! $date || ! class_exists(IntlDateFormatter::class)) {
            return '';
        }

        $formatter = new IntlDateFormatter(
            $locale === 'ar' ? 'ar-SA@calendar=islamic-umalqura;numbers=latn' : 'en@calendar=islamic-umalqura',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            'UTC',
            IntlDateFormatter::TRADITIONAL,
            'd MMMM y',
        );

        $text = (string) $formatter->format(new \DateTimeImmutable($date->format('Y-m-d').' 12:00:00', new \DateTimeZone('UTC')));

        return $text === '' ? '' : $text.($locale === 'ar' ? ' هـ' : ' AH');
    }
}
