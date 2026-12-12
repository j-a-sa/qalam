<?php

declare(strict_types=1);

namespace App\Themes;

use App\Core\Settings\Settings;
use App\Models\Post;
use Throwable;

final class Reading
{
    public const POSTS = 'posts';

    public const PAGE = 'page';

    public static function mode(): string
    {
        return self::setting('front_page') === self::PAGE && self::frontPageId() ? self::PAGE : self::POSTS;
    }

    public static function frontPageId(): ?int
    {
        return self::setting('front_page') === self::PAGE ? ((int) self::setting('front_page_id') ?: null) : null;
    }

    public static function postsPageId(): ?int
    {
        return self::mode() === self::PAGE ? ((int) self::setting('posts_page_id') ?: null) : null;
    }

    public static function frontPage(?string $locale = null): ?Post
    {
        return self::resolve(self::frontPageId(), $locale);
    }

    public static function isFrontPage(Post $post): bool
    {
        return self::matches($post, self::frontPageId());
    }

    public static function isPostsPage(Post $post): bool
    {
        return self::matches($post, self::postsPageId());
    }

    private static function matches(Post $post, ?int $id): bool
    {
        if (! $id || $post->type !== Post::TYPE_PAGE) {
            return false;
        }

        if ((int) $post->getKey() === $id) {
            return true;
        }

        $group = self::group($id);

        return $group !== null && $post->translation_group === $group;
    }

    private static function resolve(?int $id, ?string $locale): ?Post
    {
        if (! $id) {
            return null;
        }

        $query = fn () => Post::query()->published()->ofType(Post::TYPE_PAGE)->with(['featuredMedia', 'ogImage', 'children' => fn ($q) => $q->published()->orderBy('menu_order')->with(['author', 'featuredMedia'])]);
        $group = self::group($id);

        if ($locale && $group) {
            $translated = $query()->where('translation_group', $group)->where('locale', $locale)->first();

            if ($translated) {
                return $translated;
            }
        }

        return $query()->whereKey($id)->first();
    }

    private static function group(int $id): ?string
    {
        $key = 'qalam.reading.group.'.$id;
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, Post::query()->whereKey($id)->value('translation_group'));
        }

        return $attributes->get($key) ?: null;
    }

    private static function setting(string $key): mixed
    {
        try {
            return app(Settings::class)->get('reading.'.$key);
        } catch (Throwable) {
            return null;
        }
    }
}
