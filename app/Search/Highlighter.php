<?php

declare(strict_types=1);

namespace App\Search;

use App\Core\Arabic\ArabicText;

/**
 * A short passage around the first word that matches the search, with every matching word wrapped
 * in <mark>. Words are compared the way the index compares them (normalized and stemmed), so
 * "الكتب" in the text is marked for a search for "كتب". The result is escaped HTML.
 */
final class Highlighter
{
    public const WORDS = 32;

    private const BEFORE = 8;

    /** @param  list<string>  $terms */
    public static function snippet(string $text, array $terms, int $words = self::WORDS): ?string
    {
        if (trim($text) === '' || $terms === [] || ! preg_match_all('/[\p{L}\p{M}\p{N}]+/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $tokens = $matches[0];
        $marked = [];

        foreach ($tokens as $i => [$word]) {
            if (self::matches($word, $terms)) {
                $marked[$i] = true;
            }
        }

        if ($marked === []) {
            return null;
        }

        $start = max(0, array_key_first($marked) - self::BEFORE);
        $end = min(count($tokens) - 1, $start + $words - 1);
        $html = $start > 0 ? '… ' : '';
        $cursor = $tokens[$start][1];

        for ($i = $start; $i <= $end; $i++) {
            [$word, $offset] = $tokens[$i];
            $html .= e(substr($text, $cursor, $offset - $cursor));
            $html .= isset($marked[$i]) ? '<mark>'.e($word).'</mark>' : e($word);
            $cursor = $offset + strlen($word);
        }

        return $html.($end < count($tokens) - 1 ? ' …' : '');
    }

    /** @param  list<string>  $terms */
    private static function matches(string $word, array $terms): bool
    {
        $normalized = ArabicText::normalize($word);

        if ($normalized === '') {
            return false;
        }

        $stems = [Analyzer::stem($normalized)];

        if (($bare = ArabicStemmer::withoutConjunction($normalized)) !== null) {
            $stems[] = Analyzer::stem($bare);
        }

        foreach ($terms as $term) {
            foreach ($stems as $stem) {
                if ($stem === $term || (mb_strlen($term) >= 3 && str_starts_with($stem, $term))) {
                    return true;
                }
            }
        }

        return false;
    }
}
