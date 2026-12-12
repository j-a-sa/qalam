<?php

declare(strict_types=1);

namespace App\Marketplace;

/**
 * Picks the admin's language out of a marketplace changelog.
 *
 * The market stores changelogs as {"ar": "...", "en": "..."} (array or JSON string) or, for most
 * existing versions, as one string "Arabic text. English text.". The combined form is split at the
 * first sentence break after the last Arabic letter; when that is not clean the text is returned as-is.
 */
class Changelog
{
    private const ARABIC = '\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}';

    public static function forLocale(mixed $value, ?string $locale = null): string
    {
        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';

        if (is_string($value) && str_starts_with(ltrim($value), '{')) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : $value;
        }

        if (is_array($value)) {
            foreach ([$locale, $locale === 'en' ? 'ar' : 'en'] as $candidate) {
                if (is_string($value[$candidate] ?? null) && trim($value[$candidate]) !== '') {
                    return trim($value[$candidate]);
                }
            }

            return '';
        }

        if (! is_string($value)) {
            return '';
        }

        $text = trim($value);
        $parts = self::split($text);

        return $parts === null ? $text : $parts[$locale];
    }

    /** @return array{ar: string, en: string}|null */
    public static function split(string $text): ?array
    {
        if (! preg_match('/['.self::ARABIC.']/u', $text) || ! preg_match('/[A-Za-z]/', $text)) {
            return null;
        }

        // Offset (in bytes) right after the last Arabic letter.
        if (! preg_match_all('/['.self::ARABIC.']/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $last = end($m[0]);
        $after = $last[1] + strlen($last[0]);

        // The English half starts after the first sentence break (.!?؟ followed by space) past that point.
        if (! preg_match('/[.!?\x{061F}\x{06D4}]["\'»)\]]*\s+(?=[A-Za-z0-9"\'(\[])/u', $text, $b, PREG_OFFSET_CAPTURE, $after)) {
            return null;
        }

        $cut = $b[0][1] + strlen($b[0][0]);
        $ar = trim(substr($text, 0, $cut));
        $en = trim(substr($text, $cut));

        if ($ar === '' || $en === '' || preg_match('/['.self::ARABIC.']/u', $en) || ! preg_match('/[A-Za-z]{2}/', $en)) {
            return null;
        }

        return ['ar' => $ar, 'en' => $en];
    }
}
