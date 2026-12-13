<?php

declare(strict_types=1);

namespace App\Core\Arabic;

use Illuminate\Support\Str;

final class ArabicText
{
    private const TASHKEEL = '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{08D3}-\x{08FF}\x{0640}]/u';

    private const INVISIBLE = '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u';

    private const MAP = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ٲ' => 'ا', 'ٳ' => 'ا', 'ٵ' => 'ا',
        'ة' => 'ه', 'ۀ' => 'ه', 'ە' => 'ه',
        'ى' => 'ي', 'ی' => 'ي', 'ې' => 'ي',
        'ؤ' => 'و', 'ٶ' => 'و',
        'ئ' => 'ي', 'ٸ' => 'ي',
        'ک' => 'ك', 'ڪ' => 'ك',
    ];

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function stripTashkeel(string $text): string
    {
        return (string) preg_replace(self::TASHKEEL, '', $text);
    }

    public static function normalize(string $text): string
    {
        $text = (string) preg_replace(self::INVISIBLE, '', $text);
        $text = self::stripTashkeel($text);
        $text = strtr($text, self::MAP + self::DIGITS);
        $text = mb_strtolower($text);
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function slug(string $text, int $maxLength = 120): string
    {
        $text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $text);
        $text = self::stripTashkeel(strip_tags($text));
        $text = strtr($text, self::DIGITS);

        if (! preg_match('/\p{Arabic}/u', $text)) {
            return Str::limit(Str::slug($text), $maxLength, '');
        }

        $text = mb_strtolower($text);
        $text = (string) preg_replace('/[^\p{Arabic}\p{L}\p{N}\s\-_]+/u', '', $text);
        $text = (string) preg_replace('/[\s_\-]+/u', '-', $text);
        $text = trim($text, '-');

        return trim(mb_substr($text, 0, $maxLength), '-');
    }

    public static function toLatinDigits(string $text): string
    {
        return strtr($text, self::DIGITS);
    }

    public static function toArabicDigits(string $text): string
    {
        return strtr($text, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    }
}
