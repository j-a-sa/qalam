<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Models\ContentType;
use App\Content\Models\FieldGroup;
use App\Content\Models\Taxonomy;
use App\Content\Models\Term;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Models\Tag;
use App\Plugins\Hooks;

final class ContentEvents
{
    public static function register(): void
    {
        self::posts();
        self::terms();

        Menu::saved(fn (Menu $menu) => Hooks::doAction('content.menu.saved', $menu));
        Menu::deleted(fn (Menu $menu) => Hooks::doAction('content.menu.deleted', $menu));
        MenuItem::saved(fn (MenuItem $item) => Hooks::doAction('content.menu_item.saved', $item));
        MenuItem::deleted(fn (MenuItem $item) => Hooks::doAction('content.menu_item.deleted', $item));

        Taxonomy::saved(fn (Taxonomy $taxonomy) => Hooks::doAction('content.taxonomy.saved', $taxonomy));
        Taxonomy::deleted(fn (Taxonomy $taxonomy) => Hooks::doAction('content.taxonomy.deleted', $taxonomy));
        Term::created(fn (Term $term) => Hooks::doAction('content.term.created', $term));
        Term::updated(fn (Term $term) => Hooks::doAction('content.term.updated', $term));
        Term::deleted(fn (Term $term) => Hooks::doAction('content.term.deleted', $term));
        ContentType::saved(fn (ContentType $type) => Hooks::doAction('content.type.saved', $type));
        ContentType::deleted(fn (ContentType $type) => Hooks::doAction('content.type.deleted', $type));
        FieldGroup::saved(fn (FieldGroup $group) => Hooks::doAction('content.field_group.saved', $group));
        FieldGroup::deleted(fn (FieldGroup $group) => Hooks::doAction('content.field_group.deleted', $group));
    }

    private static function posts(): void
    {
        Post::creating(fn (Post $post) => Hooks::doAction('content.post.creating', $post, (string) $post->type));
        Post::created(fn (Post $post) => Hooks::doAction('content.post.created', $post, (string) $post->type));
        Post::updating(fn (Post $post) => Hooks::doAction('content.post.updating', $post, (string) $post->type));
        Post::deleting(fn (Post $post) => Hooks::doAction('content.post.deleting', $post, (string) $post->type));
        Post::softDeleted(fn (Post $post) => Hooks::doAction('content.post.trashed', $post, (string) $post->type));
        Post::restoring(fn (Post $post) => Hooks::doAction('content.post.restoring', $post, (string) $post->type));
        Post::restored(fn (Post $post) => Hooks::doAction('content.post.restored', $post, (string) $post->type));
        Post::forceDeleted(fn (Post $post) => Hooks::doAction('content.post.force_deleted', $post, (string) $post->type));

        Post::saving(function (Post $post) {
            if ($post->status === Post::PUBLISHED && $post->getOriginal('status') !== Post::PUBLISHED) {
                Hooks::doAction('content.post.publishing', $post, (string) $post->type);
            }
        });

        Post::saved(function (Post $post) {
            if ($post->status === Post::SCHEDULED && ($post->wasRecentlyCreated || $post->wasChanged(['status', 'published_at']))) {
                Hooks::doAction('content.post.scheduled', $post, (string) $post->type);
            }

            if (! $post->wasRecentlyCreated && $post->wasChanged('status') && $post->getOriginal('status') === Post::PUBLISHED) {
                Hooks::doAction('content.post.unpublished', $post, (string) $post->type);
            }
        });
    }

    private static function terms(): void
    {
        Category::creating(fn (Category $category) => Hooks::doAction('content.category.creating', $category));
        Category::created(fn (Category $category) => Hooks::doAction('content.category.created', $category));
        Category::updating(fn (Category $category) => Hooks::doAction('content.category.updating', $category));
        Category::updated(fn (Category $category) => Hooks::doAction('content.category.updated', $category));
        Category::deleting(fn (Category $category) => Hooks::doAction('content.category.deleting', $category));
        Category::deleted(fn (Category $category) => Hooks::doAction('content.category.deleted', $category));

        Tag::creating(fn (Tag $tag) => Hooks::doAction('content.tag.creating', $tag));
        Tag::created(fn (Tag $tag) => Hooks::doAction('content.tag.created', $tag));
        Tag::updating(fn (Tag $tag) => Hooks::doAction('content.tag.updating', $tag));
        Tag::updated(fn (Tag $tag) => Hooks::doAction('content.tag.updated', $tag));
        Tag::deleting(fn (Tag $tag) => Hooks::doAction('content.tag.deleting', $tag));
        Tag::deleted(fn (Tag $tag) => Hooks::doAction('content.tag.deleted', $tag));
    }
}
