<?php

declare(strict_types=1);

namespace App\Core\Content;

use App\Models\Post;
use App\Plugins\Hooks;
use Illuminate\Support\Facades\DB;

/**
 * Copies a post or page into a new draft: content, summary, SEO fields, template, parent, featured
 * image, categories, tags and custom code. The copy gets its own slug, is not linked to the
 * original's translations, and belongs to whoever made it. Plugins copy their own data on the
 * "post.duplicated" action.
 */
final class PostDuplicator
{
    public static function duplicate(Post $post, ?int $authorId = null): Post
    {
        Hooks::doAction('content.post.duplicating', $post);

        return DB::transaction(function () use ($post, $authorId) {
            $copy = $post->replicate(['slug', 'status', 'published_at', 'translation_group', 'content_html', 'search_text']);
            $copy->title = mb_substr(__('content.duplicate.title', ['title' => $post->title]), 0, 255);
            $copy->slug = null;
            $copy->status = Post::DRAFT;
            $copy->published_at = null;
            $copy->author_id = $authorId ?? $post->author_id;
            $copy->save();

            $copy->categories()->sync($post->categories()->pluck('categories.id')->all());
            $copy->tags()->sync($post->tags()->pluck('tags.id')->all());

            Hooks::doAction('post.duplicated', $copy, $post);

            return $copy;
        });
    }
}
