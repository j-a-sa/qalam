<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * The full-page cache of the public site.
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(PageCacheStore::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface PageCacheStore
{
    /** Drops the cached copy of one path, e.g. "/blog/hello". */
    public function forget(string $uri): void;

    /** Drops the cached copy of one absolute address of this site; false when it is not one. */
    public function forgetUrl(string $url): bool;

    /** Drops every cached page. */
    public function flush(): void;
}
