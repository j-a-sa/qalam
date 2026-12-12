<?php

declare(strict_types=1);

namespace App\Search;

use TeamTNT\TNTSearch\Stemmer\StemmerInterface;

/**
 * Light stemming: strips one common prefix (the article, alone or after و ب ك ف ل) and one common
 * suffix, but only while at least three letters remain, so short words and names keep their shape.
 */
final class ArabicStemmer implements StemmerInterface
{
    public const MIN_STEM = 3;

    private const PREFIXES = ['وال', 'بال', 'كال', 'فال', 'لل', 'ال'];

    private const SUFFIXES = ['ات', 'ون', 'ين', 'ها', 'هم'];

    public static function stem($word): string
    {
        $word = (string) $word;

        if (! preg_match('/\p{Arabic}/u', $word)) {
            return $word;
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= self::MIN_STEM) {
                $word = mb_substr($word, mb_strlen($prefix));

                break;
            }
        }

        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($word, $suffix) && mb_strlen($word) - mb_strlen($suffix) >= self::MIN_STEM) {
                $word = mb_substr($word, 0, -mb_strlen($suffix));

                break;
            }
        }

        return $word;
    }

    /** The word without a leading conjunction و, for indexing only: "وكتاب" is also found as "كتاب". */
    public static function withoutConjunction(string $word): ?string
    {
        return str_starts_with($word, 'و') && mb_strlen($word) - 1 >= self::MIN_STEM ? mb_substr($word, 1) : null;
    }
}
