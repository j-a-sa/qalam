<?php

declare(strict_types=1);

namespace App\Core\Business;

use App\Plugins\Hooks;

/**
 * The currency a business trades in, for prices, documents and amounts in words. Qalam Business sets it
 * (Saudi businesses always use SAR) through the "business.currency" filter. Only currencies with two
 * decimals are offered, because amounts are kept in whole hundredths (halalas, fils, cents).
 */
final class Currency
{
    public const DEFAULT = 'SAR';

    public const LIST = [
        'SAR' => ['ar' => 'ر.س', 'ar_major' => 'ريال سعودي', 'ar_minor' => 'هللة', 'en_major' => 'Saudi Riyal', 'en_majors' => 'Saudi Riyals', 'en_minor' => 'Halala', 'en_minors' => 'Halalas'],
        'AED' => ['ar' => 'د.إ', 'ar_major' => 'درهم إماراتي', 'ar_minor' => 'فلس', 'en_major' => 'UAE Dirham', 'en_majors' => 'UAE Dirhams', 'en_minor' => 'Fils', 'en_minors' => 'Fils'],
        'QAR' => ['ar' => 'ر.ق', 'ar_major' => 'ريال قطري', 'ar_minor' => 'درهم', 'en_major' => 'Qatari Riyal', 'en_majors' => 'Qatari Riyals', 'en_minor' => 'Dirham', 'en_minors' => 'Dirhams'],
        'EGP' => ['ar' => 'ج.م', 'ar_major' => 'جنيه مصري', 'ar_minor' => 'قرش', 'en_major' => 'Egyptian Pound', 'en_majors' => 'Egyptian Pounds', 'en_minor' => 'Piastre', 'en_minors' => 'Piastres'],
        'MAD' => ['ar' => 'د.م', 'ar_major' => 'درهم مغربي', 'ar_minor' => 'سنتيم', 'en_major' => 'Moroccan Dirham', 'en_majors' => 'Moroccan Dirhams', 'en_minor' => 'Centime', 'en_minors' => 'Centimes'],
        'USD' => ['ar' => '$', 'ar_major' => 'دولار أمريكي', 'ar_minor' => 'سنت', 'en_major' => 'US Dollar', 'en_majors' => 'US Dollars', 'en_minor' => 'Cent', 'en_minors' => 'Cents'],
        'EUR' => ['ar' => '€', 'ar_major' => 'يورو', 'ar_minor' => 'سنت', 'en_major' => 'Euro', 'en_majors' => 'Euros', 'en_minor' => 'Cent', 'en_minors' => 'Cents'],
        'GBP' => ['ar' => '£', 'ar_major' => 'جنيه إسترليني', 'ar_minor' => 'بنس', 'en_major' => 'Pound Sterling', 'en_majors' => 'Pounds Sterling', 'en_minor' => 'Penny', 'en_minors' => 'Pence'],
    ];

    public static function code(): string
    {
        $code = strtoupper((string) Hooks::applyFilters('business.currency', self::DEFAULT));

        return isset(self::LIST[$code]) ? $code : self::DEFAULT;
    }

    /** The short sign shown next to amounts: ر.س in Arabic, the ISO code (SAR) in other languages. */
    public static function symbol(?string $locale = null, ?string $code = null): string
    {
        $code = self::valid($code);

        return ($locale ?? app()->getLocale()) === 'ar' ? self::LIST[$code]['ar'] : $code;
    }

    /** 125050 -> "1,250.50 ر.س" (Arabic) or "SAR 1,250.50"; with $trim whole amounts drop the decimals. */
    public static function format(int $minor, ?string $locale = null, ?string $code = null, bool $trim = false): string
    {
        $locale ??= app()->getLocale();
        $amount = number_format($minor / 100, $trim && $minor % 100 === 0 ? 0 : 2, '.', ',');

        return $locale === 'ar' ? $amount.' '.self::symbol('ar', $code) : self::symbol('en', $code).' '.$amount;
    }

    /** Labels for a currency picker, e.g. "ريال سعودي (SAR)". */
    public static function options(?string $locale = null): array
    {
        $ar = ($locale ?? app()->getLocale()) === 'ar';

        return collect(self::LIST)->mapWithKeys(fn (array $c, string $code) => [$code => ($ar ? $c['ar_major'] : $c['en_major']).' ('.$code.')'])->all();
    }

    public static function names(?string $code = null): array
    {
        return self::LIST[self::valid($code)];
    }

    private static function valid(?string $code): string
    {
        $code = strtoupper((string) ($code ?? self::code()));

        return isset(self::LIST[$code]) ? $code : self::DEFAULT;
    }
}
