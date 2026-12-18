<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Settings\Settings;
use App\Models\Category;
use App\Models\Post;

/** The category a post gets when it is saved without one (Settings, Writing). */
final class DefaultCategory
{
    public const KEY = 'writing.default_category';

    public static function category(): ?Category
    {
        $id = (int) rescue(fn () => app(Settings::class)->get(self::KEY), 0, false);

        return $id > 0 ? Category::query()->find($id) : null;
    }

    public static function apply(Post $post): void
    {
        if ($post->type !== Post::TYPE_POST || $post->categories()->exists()) {
            return;
        }

        $category = self::category();

        if ($category !== null && in_array($category->locale, [null, '', $post->locale], true)) {
            $post->categories()->attach($category->id);
            $post->unsetRelation('categories');
        }
    }
}
