<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Site search, whatever engine is active (the built-in index or one a plugin adds).
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(Searcher::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface Searcher
{
    /**
     * @param  array{type?: ?string, category?: ?string, locale?: ?string, from?: ?string, to?: ?string}  $filters
     * @return array{paginator: \Illuminate\Pagination\LengthAwarePaginator, terms: list<string>, suggestion: ?string}
     */
    public function search(string $query, array $filters, int $perPage, int $page = 1): array;

    /** "Did you mean": a corrected query that finds something, or null. */
    public function suggest(string $query, array $filters = []): ?string;
}
