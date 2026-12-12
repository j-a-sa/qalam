<?php

declare(strict_types=1);

namespace App\Search;

use App\Core\Arabic\ArabicText;

/**
 * Turns text into the terms every engine indexes and searches: normalized (ArabicText::normalize),
 * then light-stemmed (ArabicStemmer). Bump VERSION whenever the output changes, so existing indexes
 * are rebuilt on their own.
 */
final class Analyzer
{
    public const VERSION = 1;

    public const MAX_QUERY_TERMS = 8;

    public const MAX_WORD = 40;

    /** @return list<string> */
    public static function words(string $text): array
    {
        $text = ArabicText::normalize($text);

        return $text === '' ? [] : array_values(array_filter(explode(' ', $text), fn (string $w) => mb_strlen($w) <= self::MAX_WORD));
    }

    public static function stem(string $word): string
    {
        return ArabicStemmer::stem($word);
    }

    /** @return list<string> */
    public static function queryTerms(string $query): array
    {
        $terms = [];

        foreach (self::words($query) as $word) {
            if (mb_strlen($word) < 2 && ! ctype_digit($word)) {
                continue;
            }

            $terms[self::stem($word)] = true;

            if (count($terms) >= self::MAX_QUERY_TERMS) {
                break;
            }
        }

        return array_map('strval', array_keys($terms));
    }

    /** @return list<string> */
    public static function indexTerms(string $text): array
    {
        $terms = [];

        foreach (self::words($text) as $word) {
            $terms[self::stem($word)] = true;

            if (($bare = ArabicStemmer::withoutConjunction($word)) !== null) {
                $terms[self::stem($bare)] = true;
            }
        }

        return array_map('strval', array_keys($terms));
    }

    /** The stored form: terms padded with spaces, so "% term%" finds a term or a term's beginning in any database. */
    public static function indexString(string $text): string
    {
        $terms = self::indexTerms($text);

        return $terms === [] ? '' : ' '.implode(' ', $terms).' ';
    }

    public static function distance(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }

        $a = mb_str_split($a);
        $b = mb_str_split($b);
        $previous = range(0, count($b));

        foreach ($a as $i => $charA) {
            $current = [$i + 1];

            foreach ($b as $j => $charB) {
                $current[$j + 1] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($charA === $charB ? 0 : 1));
            }

            $previous = $current;
        }

        return (int) end($previous);
    }

    /** How far a word may be from a term and still count as a typo of it. */
    public static function allowedTypos(string $term): int
    {
        $length = mb_strlen($term);

        return $length >= 7 ? 2 : ($length >= 4 ? 1 : 0);
    }
}
