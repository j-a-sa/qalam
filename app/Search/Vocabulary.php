<?php

declare(strict_types=1);

namespace App\Search;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Every normalized word of published content, for "did you mean" suggestions. A suggestion is only
 * shown when searching for it finds something the visitor may see, so words from hidden posts never
 * surface on their own.
 */
final class Vocabulary
{
    public const TABLE = 'search_words';

    private const MIN = 3;

    public static function remember(string $normalizedText): void
    {
        $words = [];

        foreach (array_unique(explode(' ', $normalizedText)) as $word) {
            $length = mb_strlen($word);

            if ($length >= self::MIN && $length <= Analyzer::MAX_WORD && ! ctype_digit($word)) {
                $words[] = ['word' => $word, 'length' => $length];
            }
        }

        try {
            foreach (array_chunk($words, 200) as $chunk) {
                DB::table(self::TABLE)->insertOrIgnore($chunk);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function forget(): void
    {
        DB::table(self::TABLE)->delete();
    }

    public static function knows(string $word): bool
    {
        return DB::table(self::TABLE)->where('word', $word)->exists();
    }

    /** The closest known word within the allowed number of typos, or null. */
    public static function closest(string $word): ?string
    {
        $typos = Analyzer::allowedTypos($word);

        if ($typos === 0 || self::knows($word)) {
            return null;
        }

        $length = mb_strlen($word);
        $candidates = DB::table(self::TABLE)
            ->whereBetween('length', [$length - $typos, $length + $typos])
            ->where(fn ($q) => $q->where('word', 'like', mb_substr($word, 0, 1).'%')->orWhere('word', 'like', '_'.mb_substr($word, 1, 1).'%'))
            ->limit(2000)
            ->pluck('word');

        $best = null;
        $bestKey = null;

        foreach ($candidates as $candidate) {
            $distance = Analyzer::distance($word, (string) $candidate);

            if ($distance > $typos) {
                continue;
            }

            $key = [$distance, abs(mb_strlen((string) $candidate) - $length), (string) $candidate];

            if ($bestKey === null || $key < $bestKey) {
                $best = (string) $candidate;
                $bestKey = $key;
            }
        }

        return $best;
    }
}
