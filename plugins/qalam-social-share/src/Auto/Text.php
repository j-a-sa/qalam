<?php

namespace QalamSocialShare\Auto;

use Normalizer;

/**
 * Hashtags and the ways networks measure a message. Arabic letters are single characters everywhere;
 * what differs is how links, emoji and the remaining scripts are counted.
 */
final class Text
{
    public const URL = '~https?://[^\s<>"]+~iu';

    public const X_URL_LENGTH = 23;

    private const X_SINGLE = [[0, 4351], [8192, 8205], [8208, 8223], [8242, 8247]];

    /** A tag name as a hashtag: spaces and dashes become underscores, punctuation goes. Null when nothing usable is left. */
    public static function hashtag(string $name): ?string
    {
        $tag = preg_replace('/[\s\-\x{2010}-\x{2015}]+/u', '_', trim($name)) ?? '';
        $tag = preg_replace('/[^\p{L}\p{M}\p{N}_]+/u', '', $tag) ?? '';
        $tag = trim(preg_replace('/_+/', '_', $tag) ?? '', '_');

        if ($tag === '' || preg_match('/^[\p{N}_]+$/u', $tag) || mb_strlen($tag) > 60) {
            return null;
        }

        return '#'.$tag;
    }

    /**
     * @param  iterable<string>  $names
     * @return list<string>
     */
    public static function hashtags(iterable $names, int $max): array
    {
        $tags = [];

        foreach ($names as $name) {
            $tag = self::hashtag((string) $name);

            if ($tag !== null && ! in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }

            if (count($tags) >= $max) {
                break;
            }
        }

        return $tags;
    }

    public static function characters(string $text): int
    {
        return mb_strlen($text);
    }

    /** X's weighted length: every link is 23, Latin and Arabic letters are 1, emoji and CJK are 2. */
    public static function weighted(string $text): int
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }

        $links = preg_match_all(self::URL, $text);
        $text = preg_replace(self::URL, '', $text) ?? $text;
        $length = (int) $links * self::X_URL_LENGTH;

        foreach (mb_str_split($text) as $char) {
            $code = mb_ord($char);
            $single = false;

            foreach (self::X_SINGLE as [$start, $end]) {
                if ($code >= $start && $code <= $end) {
                    $single = true;

                    break;
                }
            }

            $length += $single ? 1 : 2;
        }

        return $length;
    }

    /** Characters, with every link counted as a fixed length whatever its real one (Mastodon). */
    public static function withFixedLinks(string $text, int $linkLength): int
    {
        $links = preg_match_all(self::URL, $text);

        return mb_strlen(preg_replace(self::URL, '', $text) ?? $text) + (int) $links * $linkLength;
    }

    /** UTF-16 code units, which is how Telegram measures: an emoji outside the basic plane is 2. */
    public static function utf16(string $text): int
    {
        return (int) (strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2);
    }

    /** User-perceived characters (Bluesky): a letter with its diacritics, or a whole emoji, is 1. */
    public static function graphemes(string $text): int
    {
        return function_exists('grapheme_strlen') ? (int) grapheme_strlen($text) : mb_strlen($text);
    }

    /** Shortens to at most $max characters at a word boundary and ends with an ellipsis. */
    public static function cut(string $text, int $max): string
    {
        if ($max <= 0) {
            return '';
        }

        if (mb_strlen($text) <= $max) {
            return $text;
        }

        $cut = mb_substr($text, 0, max(0, $max - 1));
        $space = mb_strrpos($cut, ' ');

        if ($space !== false && $space >= (int) (mb_strlen($cut) * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        $cut = rtrim($cut, " \t\n\r،,.;:؛-");

        return $cut === '' ? '' : $cut.'…';
    }

    /** One line of plain text without control characters, for anything a network sent back. */
    public static function plain(mixed $value, int $max = 200): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string) $value));

        return mb_substr(trim((string) ($text ?? '')), 0, $max);
    }
}
