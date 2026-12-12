<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Core\Cache\PageCache;
use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class Translations
{
    /** @return Collection<string, Post> the post and its linked versions, by language */
    public static function of(Post $post, bool $publishedOnly = true): Collection
    {
        if (! $post->translation_group) {
            return collect([$post->locale => $post]);
        }

        return Post::query()
            ->where('translation_group', $post->translation_group)
            ->where('type', $post->type)
            ->when($publishedOnly, fn ($q) => $q->published())
            ->get()
            ->keyBy('locale')
            ->put($post->locale, $post);
    }

    /**
     * Makes the two posts versions of each other, merging the groups they were in. A group holds one
     * post per language: members in the language of either post, and members of the second group in a
     * language the first already has, leave it. False when the posts cannot be versions of each other.
     */
    public static function link(Post $post, Post $translation): bool
    {
        if ($post->is($translation) || $post->type !== $translation->type || $post->locale === $translation->locale) {
            return false;
        }

        $group = $post->translation_group ?: $translation->translation_group ?: (string) Str::ulid();
        $groups = array_values(array_unique(array_filter([$post->translation_group, $translation->translation_group])));
        $taken = [$post->locale, $translation->locale];
        $keep = [$post->id, $translation->id];
        $drop = [];

        $members = $groups === [] ? collect() : Post::query()
            ->whereIn('translation_group', $groups)
            ->whereKeyNot($keep)
            ->get(['id', 'locale', 'translation_group'])
            ->sortBy(fn (Post $member) => $member->translation_group === $group ? 0 : 1);

        foreach ($members as $member) {
            if (in_array($member->locale, $taken, true)) {
                $drop[] = $member->id;

                continue;
            }

            $taken[] = $member->locale;
            $keep[] = $member->id;
        }

        if ($drop !== []) {
            Post::query()->whereKey($drop)->update(['translation_group' => null]);
        }

        Post::query()->whereKey($keep)->update(['translation_group' => $group]);
        $post->translation_group = $group;
        $translation->translation_group = $group;
        app(PageCache::class)->flush();
        Hooks::doAction('content.post.translation_linked', $post, $translation);

        return true;
    }

    public static function unlink(Post $post): void
    {
        $group = $post->translation_group;
        Post::query()->whereKey($post->id)->update(['translation_group' => null]);
        $post->translation_group = null;

        if ($group && Post::query()->where('translation_group', $group)->count() < 2) {
            Post::query()->where('translation_group', $group)->update(['translation_group' => null]);
        }

        app(PageCache::class)->flush();
        Hooks::doAction('content.post.translation_unlinked', $post);
    }

    public static function duplicate(Post $post, string $locale, ?int $authorId): Post
    {
        Hooks::doAction('content.post.translating', $post, $locale);

        $copy = Post::query()->create([
            'type' => $post->type,
            'locale' => $locale,
            'title' => $post->title,
            'slug' => $post->slug.'-'.$locale,
            'excerpt' => $post->excerpt,
            'content' => $post->content,
            'status' => Post::DRAFT,
            'author_id' => $authorId ?? $post->author_id,
            'parent_id' => $post->parent_id,
            'template' => $post->template,
            'featured_media_id' => $post->featured_media_id,
            'og_image_id' => $post->og_image_id,
        ]);

        if ($post->type === Post::TYPE_POST) {
            $copy->categories()->sync($post->categories()->pluck('categories.id'));
            $copy->tags()->sync($post->tags()->pluck('tags.id'));
        }

        self::link($post, $copy);
        Hooks::doAction('content.post.translated', $copy, $post, $locale);

        return $copy;
    }
}
