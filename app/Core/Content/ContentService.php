<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Contracts\ContentRepository;
use App\Models\Post;
use App\Themes\ViewData;
use Illuminate\Support\Collection;

final class ContentService implements ContentRepository
{
    public function find(int $id): ?Post
    {
        return Post::query()->find($id);
    }

    public function findBySlug(string $slug, string $type = Post::TYPE_POST, ?string $locale = null): ?Post
    {
        return Post::query()->published()->where('type', $type)->where('slug', $slug)
            ->when($locale !== null, fn ($query) => $query->where('locale', $locale))
            ->first();
    }

    public function published(string $type = Post::TYPE_POST, ?string $locale = null, int $limit = 10): Collection
    {
        return Post::query()->published()->where('type', $type)
            ->when($locale !== null, fn ($query) => $query->where('locale', $locale))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit(max(1, min(100, $limit)))
            ->get();
    }

    public function url(Post $post): string
    {
        return ViewData::postUrl($post);
    }

    public function translations(Post $post): Collection
    {
        return Translations::of($post);
    }
}
