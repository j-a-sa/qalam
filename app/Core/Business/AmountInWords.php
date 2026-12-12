<?php

declare(strict_types=1);

namespace App\Core\Business;

/** Amounts written out in Arabic and English for invoices and quotations (tafqeet), in the business currency (Saudi riyals and halalas by default). */
final class AmountInWords
{
    private const AR_ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة',
        'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];

    private const AR_TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];

    private const AR_HUNDREDS = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];

    private const AR_SCALES = [
        1 => ['ألف', 'ألفان', 'آلاف', 'ألفاً'],
        2 => ['مليون', 'مليونان', 'ملايين', 'مليوناً'],
        3 => ['مليار', 'ملياران', 'مليارات', 'ملياراً'],
    ];

    private const EN_ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
        'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const EN_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    private const EN_SCALES = ['', 'thousand', 'million', 'billion'];

    /** Up to this many whole units are written in words; larger amounts (never on a real invoice) keep their digits. */
    private const MAX_WORDS = 999_999_999_999;

    public static function arabic(int $halalas, ?string $currency = null): string
    {
        $names = Currency::names($currency);
        $riyals = intdiv(abs($halalas), 100);
        $rest = abs($halalas) % 100;
        $number = $riyals > self::MAX_WORDS ? number_format($riyals) : ($riyals > 0 ? self::arNumber($riyals) : 'صفر');
        $text = 'فقط '.($halalas < 0 ? 'سالب ' : '').$number.' '.$names['ar_major'];

        if ($rest > 0) {
            $text .= ' و'.self::arNumber($rest).' '.$names['ar_minor'];
        }

        return $text.' لا غير';
    }

    public static function english(int $halalas, ?string $currency = null): string
    {
        $names = Currency::names($currency);
        $riyals = intdiv(abs($halalas), 100);
        $rest = abs($halalas) % 100;
        $number = $riyals > self::MAX_WORDS ? number_format($riyals) : ($riyals > 0 ? self::enNumber($riyals) : 'zero');
        $text = ($halalas < 0 ? 'Minus '.$number : ucfirst($number)).' '.($riyals === 1 ? $names['en_major'] : $names['en_majors']);

        if ($rest > 0) {
            $text .= ' and '.self::enNumber($rest).' '.($rest === 1 ? $names['en_minor'] : $names['en_minors']);
        }

        return $text.' only';
    }

    public static function arNumber(int $n): string
    {
        if ($n === 0) {
            return 'صفر';
        }

        $groups = [];
        $scale = 0;

        while ($n > 0 && $scale <= 3) {
            $groups[$scale] = $n % 1000;
            $n = intdiv($n, 1000);
            $scale++;
        }

        $parts = [];

        foreach (array_reverse($groups, true) as $scale => $group) {
            if ($group === 0) {
                continue;
            }

            if ($scale === 0) {
                $parts[] = self::arHundreds($group);

                continue;
            }

            [$one, $two, $plural, $accusative] = self::AR_SCALES[$scale];
            $tail = $group % 100;

            $parts[] = match (true) {
                $group === 1 => $one,
                $group === 2 => $two,
                $group > 100 && $tail === 0 && intdiv($group, 100) === 2 => 'مائتا '.$one,
                $group > 100 && $tail === 0 => self::arHundreds($group).' '.$one,
                $group > 100 && $tail <= 2 => self::arHundreds($group - $tail).' '.$one.' و'.($tail === 1 ? $one : $two),
                $group <= 10 => self::arHundreds($group).' '.$plural,
                $tail >= 3 && $tail <= 10 => self::arHundreds($group).' '.$plural,
                $tail >= 11 => self::arHundreds($group).' '.$accusative,
                default => self::arHundreds($group).' '.$one,
            };
        }

        return implode(' و', $parts);
    }

    private static function arHundreds(int $n): string
    {
        $parts = [];

        if ($n >= 100) {
            $parts[] = self::AR_HUNDREDS[intdiv($n, 100)];
            $n %= 100;
        }

        if ($n > 0 && $n < 20) {
            $parts[] = self::AR_ONES[$n];
        } elseif ($n >= 20) {
            $ones = $n % 10;
            $parts[] = $ones > 0 ? self::AR_ONES[$ones].' و'.self::AR_TENS[intdiv($n, 10)] : self::AR_TENS[intdiv($n, 10)];
        }

        return implode(' و', $parts);
    }

    public static function enNumber(int $n): string
    {
        if ($n === 0) {
            return 'zero';
        }

        $parts = [];
        $scale = 0;

        while ($n > 0 && $scale <= 3) {
            $group = $n % 1000;

            if ($group > 0) {
                array_unshift($parts, trim(self::enHundreds($group).' '.self::EN_SCALES[$scale]));
            }

            $n = intdiv($n, 1000);
            $scale++;
        }

        return implode(' ', $parts);
    }

    private static function enHundreds(int $n): string
    {
        $parts = [];

        if ($n >= 100) {
            $parts[] = self::EN_ONES[intdiv($n, 100)].' hundred';
            $n %= 100;
        }

        if ($n > 0 && $n < 20) {
            $parts[] = self::EN_ONES[$n];
        } elseif ($n >= 20) {
            $parts[] = self::EN_TENS[intdiv($n, 10)].($n % 10 ? '-'.self::EN_ONES[$n % 10] : '');
        }

        return implode(' ', $parts);
    }
}
