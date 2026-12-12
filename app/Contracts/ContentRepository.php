<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Post;
use Illuminate\Support\Collection;

/**
 * Posts, pages and custom content types as the public site sees them.
 *
 * Stable public API: its methods and their meaning change only in a major release of Qalam (SemVer).
 * Plugins type-hint this interface and resolve it from the container (app(ContentRepository::class)); a plugin may
 * bind its own implementation in its register step.
 */
interface ContentRepository
{
    public function find(int $id): ?Post;

    /** A published item by its slug, in the given language (any language when null). */
    public function findBySlug(string $slug, string $type = Post::TYPE_POST, ?string $locale = null): ?Post;

    /** @return Collection<int, Post> published items, newest first */
    public function published(string $type = Post::TYPE_POST, ?string $locale = null, int $limit = 10): Collection;

    /** The public address of the item, with its language prefix. */
    public function url(Post $post): string;

    /** @return Collection<string, Post> the item and its published translations, by language */
    public function translations(Post $post): Collection;
}
